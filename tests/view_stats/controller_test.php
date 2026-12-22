<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * PHPUnit tests for the view_stats controller.
 *
 * @package    local_resourcestats
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_resourcestats\view_stats;

use advanced_testcase;
use local_resourcestats\view_stats\controller;

/**
 * Test cases for local_resourcestats\view_stats\controller.
 *
 * @package    local_resourcestats
 * @covers     \local_resourcestats\view_stats\controller
 * @covers     \local_resourcestats\local\group_visibility
 * @covers     \local_resourcestats\local\students
 */
final class controller_test extends advanced_testcase {
    /** @var \stdClass Test course. */
    private \stdClass $course;

    /** @var \cm_info Course module info object for the test resource. */
    private \cm_info $cm;

    /** @var \context_module Module context. */
    private \context_module $context;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();

        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $this->course->id]);
        $cmrecord = get_coursemodule_from_instance(
            'page',
            $page->id,
            $this->course->id,
            false,
            MUST_EXIST
        );
        $modinfo = get_fast_modinfo($this->course);
        $this->cm = $modinfo->get_cm($cmrecord->id);
        $this->context = \context_module::instance($cmrecord->id);
    }

    /**
     * Inserts a row directly into local_resourcestats_user_views for testing.
     *
     * @param int      $userid     User ID.
     * @param int      $viewcount  Number of accesses.
     * @param int|null $firsttime  Timestamp of first access.
     * @param int|null $lasttime   Timestamp of last access.
     */
    private function insert_user_view(
        int $userid,
        int $viewcount = 1,
        ?int $firsttime = null,
        ?int $lasttime = null
    ): void {
        global $DB;
        $now = time();
        $DB->insert_record('local_resourcestats_user_views', (object) [
            'cmid'          => $this->cm->id,
            'courseid'        => $this->cm->course,
            'userid'        => $userid,
            'viewcount'     => $viewcount,
            'firstviewtime' => $firsttime ?? $now,
            'lastviewtime'  => $lasttime ?? $now,
        ]);
    }

    /**
     * Inserts a row directly into local_resourcestats_views for testing.
     *
     * @param int      $totalviews   Total accesses.
     * @param int      $uniqueviews  Unique student count.
     * @param int|null $lastuserid   ID of the last user.
     * @param int      $deletedviews Views from GDPR-erased students.
     * @param int      $deletedcount Number of GDPR-erased students.
     */
    private function insert_aggregate(
        int $totalviews = 0,
        int $uniqueviews = 0,
        ?int $lastuserid = null,
        int $deletedviews = 0,
        int $deletedcount = 0
    ): void {
        global $DB;
        $DB->insert_record('local_resourcestats_views', (object) [
            'cmid'         => $this->cm->id,
            'courseid'       => $this->cm->course,
            'totalviews'   => $totalviews,
            'uniqueviews'  => $uniqueviews,
            'lastuserid'   => $lastuserid,
            'lastviewtime' => time(),
            'deletedviews' => $deletedviews,
            'deletedcount' => $deletedcount,
        ]);
    }

    /**
     * Returns the template context from a fresh controller instance.
     *
     * @return array
     */
    private function get_context(): array {
        return (new controller($this->cm, $this->context))->get_template_context();
    }

    /**
     * With no access records the template context must represent an empty state.
     */
    public function test_no_views_returns_empty_state(): void {
        $ctx = $this->get_context();
        $this->assertFalse($ctx['hasviews']);
        $this->assertEmpty($ctx['students']);
        $this->assertEquals(0, $ctx['totalviews']);
        $this->assertEquals(0, $ctx['uniqueviews']);
        $this->assertFalse($ctx['hasdeletedrow']);
    }

    /**
     * Students must be ordered by viewcount descending.
     */
    public function test_students_ordered_by_viewcount_desc(): void {
        $generator = $this->getDataGenerator();
        $s1 = $generator->create_user();
        $s2 = $generator->create_user();
        $generator->enrol_user($s1->id, $this->course->id, 'student');
        $generator->enrol_user($s2->id, $this->course->id, 'student');

        $this->insert_user_view($s1->id, 2, time() - 100, time() - 50);
        $this->insert_user_view($s2->id, 5, time() - 200, time() - 10);

        $ctx = $this->get_context();
        $this->assertEquals(5, $ctx['students'][0]['viewcount']);
        $this->assertEquals(2, $ctx['students'][1]['viewcount']);
    }

    /**
     * totalviews must equal the sum of individual viewcounts; uniqueviews must
     * equal the number of distinct student rows.
     */
    public function test_totals_sum_correctly(): void {
        $generator = $this->getDataGenerator();
        $s1 = $generator->create_user();
        $s2 = $generator->create_user();
        $generator->enrol_user($s1->id, $this->course->id, 'student');
        $generator->enrol_user($s2->id, $this->course->id, 'student');

        $this->insert_user_view($s1->id, 3);
        $this->insert_user_view($s2->id, 7);

        $ctx = $this->get_context();
        $this->assertEquals(10, $ctx['totalviews']);
        $this->assertEquals(2, $ctx['uniqueviews']);
    }

    /**
     * Views from GDPR-erased students are stored in the aggregate columns
     * deletedviews/deletedcount and must appear in the deletedrow.
     */
    public function test_gdpr_erased_views_shown_as_deleted_row(): void {
        // Simulate the aggregate state after one student (4 views) was GDPR-erased:
        // no row in user_views, but deletedviews=4 and deletedcount=1 in aggregate.
        $this->insert_aggregate(4, 1, null, 4, 1);

        $ctx = $this->get_context();
        $this->assertEmpty($ctx['students']);
        $this->assertTrue($ctx['hasdeletedrow']);
        $this->assertEquals(4, $ctx['deletedrow']['viewcount']);
        $this->assertEquals(1, $ctx['uniqueviews']);
        $this->assertEquals(4, $ctx['totalviews']);
    }

    /**
     * A student whose Moodle account has been soft-deleted (deleted = 1) must be
     * detected via the LEFT JOIN and appear only in the deletedrow.
     */
    public function test_moodle_deleted_user_treated_as_deleted(): void {
        global $DB;
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $this->course->id, 'student');
        $this->insert_user_view($student->id, 3);

        // Soft-delete the Moodle account.
        $DB->set_field('user', 'deleted', 1, ['id' => $student->id]);

        $ctx = $this->get_context();
        $this->assertEmpty($ctx['students']);
        $this->assertTrue($ctx['hasdeletedrow']);
        $this->assertEquals(3, $ctx['deletedrow']['viewcount']);
    }

    /**
     * Admin-deleted and GDPR-erased students must be combined into a single
     * deletedrow showing the sum of their viewcounts.
     */
    public function test_admin_deleted_and_gdpr_erased_combined_in_deleted_row(): void {
        global $DB;
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $this->course->id, 'student');
        $this->insert_user_view($student->id, 3);

        // Soft-delete the admin-deleted student.
        $DB->set_field('user', 'deleted', 1, ['id' => $student->id]);

        // Aggregate reflects one prior GDPR erasure (5 views) plus the admin-deleted student.
        $this->insert_aggregate(8, 2, null, 5, 1);

        $ctx = $this->get_context();
        $this->assertEmpty($ctx['students']);
        $this->assertTrue($ctx['hasdeletedrow']);
        // Combined: 3 (admin-deleted) + 5 (GDPR) = 8 views, count = 1 + 1 = 2.
        $this->assertEquals(8, $ctx['deletedrow']['viewcount']);
        $this->assertEquals(2, $ctx['uniqueviews']);
        $this->assertEquals(8, $ctx['totalviews']);
    }

    /**
     * Sorting by fullname ascending must place the alphabetically earlier name first.
     */
    public function test_sort_by_fullname_asc(): void {
        $generator = $this->getDataGenerator();
        $alice = $generator->create_user(['firstname' => 'Alice', 'lastname' => 'AAA']);
        $zara = $generator->create_user(['firstname' => 'Zara', 'lastname' => 'ZZZ']);
        $generator->enrol_user($alice->id, $this->course->id, 'student');
        $generator->enrol_user($zara->id, $this->course->id, 'student');

        $this->insert_user_view($alice->id, 1);
        $this->insert_user_view($zara->id, 1);

        $ctx = (new controller($this->cm, $this->context, 'fullname', 'asc'))->get_template_context();
        $this->assertStringContainsString('Alice', $ctx['students'][0]['fullname']);
        $this->assertStringContainsString('Zara', $ctx['students'][1]['fullname']);
    }

    /**
     * Names sort in language order, so an accented or lowercase first name sits with its letter
     * instead of after "Z".
     */
    public function test_sort_by_fullname_follows_language_order(): void {
        $generator = $this->getDataGenerator();
        $names = [['Zé', 'Silva'], ['Álvaro', 'Souza'], ['bruno', 'Lima']];
        foreach ($names as [$firstname, $lastname]) {
            $user = $generator->create_user(['firstname' => $firstname, 'lastname' => $lastname]);
            $generator->enrol_user($user->id, $this->course->id, 'student');
        }

        $ctx = (new controller($this->cm, $this->context, 'fullname', 'asc'))->get_template_context();

        $this->assertSame(['Álvaro Souza', 'bruno Lima', 'Zé Silva'], array_column($ctx['students'], 'fullname'));
    }

    /**
     * Sorting by fullname descending must place the alphabetically later name first.
     */
    public function test_sort_by_fullname_desc(): void {
        $generator = $this->getDataGenerator();
        $alice = $generator->create_user(['firstname' => 'Alice', 'lastname' => 'AAA']);
        $zara = $generator->create_user(['firstname' => 'Zara', 'lastname' => 'ZZZ']);
        $generator->enrol_user($alice->id, $this->course->id, 'student');
        $generator->enrol_user($zara->id, $this->course->id, 'student');

        $this->insert_user_view($alice->id, 1);
        $this->insert_user_view($zara->id, 1);

        $ctx = (new controller($this->cm, $this->context, 'fullname', 'desc'))->get_template_context();
        $this->assertStringContainsString('Zara', $ctx['students'][0]['fullname']);
        $this->assertStringContainsString('Alice', $ctx['students'][1]['fullname']);
    }

    /**
     * Sorting by lastviewtime descending must place the most recently-accessed student first.
     */
    public function test_sort_by_lastviewtime_desc(): void {
        $generator = $this->getDataGenerator();
        $early = $generator->create_user();
        $recent = $generator->create_user();
        $generator->enrol_user($early->id, $this->course->id, 'student');
        $generator->enrol_user($recent->id, $this->course->id, 'student');

        $now = time();
        $this->insert_user_view($early->id, 1, $now - 200, $now - 100);
        $this->insert_user_view($recent->id, 1, $now - 50, $now - 10);

        $ctx = (new controller($this->cm, $this->context, 'lastviewtime', 'desc'))->get_template_context();
        $this->assertEquals(fullname($recent), $ctx['students'][0]['fullname']);
        $this->assertEquals(fullname($early), $ctx['students'][1]['fullname']);
    }

    /**
     * An invalid sort parameter must be silently rejected and fall back to the default
     * (viewcount descending), so the student with the higher count appears first.
     */
    public function test_invalid_sort_param_falls_back_to_viewcount_desc(): void {
        $generator = $this->getDataGenerator();
        $low = $generator->create_user();
        $high = $generator->create_user();
        $generator->enrol_user($low->id, $this->course->id, 'student');
        $generator->enrol_user($high->id, $this->course->id, 'student');

        $this->insert_user_view($low->id, 2);
        $this->insert_user_view($high->id, 9);

        $ctx = (new controller($this->cm, $this->context, 'notacolumn', 'desc'))->get_template_context();
        $this->assertEquals(9, $ctx['students'][0]['viewcount']);
        $this->assertEquals(2, $ctx['students'][1]['viewcount']);
    }

    /**
     * Building the template context must not add roughly one query per extra enrolled
     * user.
     *
     * Regression guard for the N+1: a has_capability() call per enrolled user inside a
     * loop would make the query count grow with enrolment size; the batched
     * get_enrolled_users(..., students::CAPABILITY) approach adds only a
     * small constant number of queries regardless of how many students are enrolled.
     */
    public function test_build_student_rows_does_not_scale_with_enrolment_count(): void {
        global $DB;

        $generator = $this->getDataGenerator();
        $generator->enrol_user($generator->create_user()->id, $this->course->id, 'student');

        $before = $DB->perf_get_queries();
        $this->get_context();
        $querieswithfew = $DB->perf_get_queries() - $before;

        for ($i = 0; $i < 20; $i++) {
            $generator->enrol_user($generator->create_user()->id, $this->course->id, 'student');
        }

        $before = $DB->perf_get_queries();
        $this->get_context();
        $querieswithmany = $DB->perf_get_queries() - $before;

        // 20 extra enrolled users must not add anywhere near 20 extra queries.
        $this->assertLessThan(10, $querieswithmany - $querieswithfew);
    }

    /**
     * More than one page's worth of enrolled students (PERPAGE = 50) must render a paging
     * bar; every other test in this file stays well under that threshold.
     */
    public function test_pagination_renders_when_students_exceed_one_page(): void {
        $generator = $this->getDataGenerator();
        for ($i = 0; $i < 51; $i++) {
            $generator->enrol_user($generator->create_user()->id, $this->course->id, 'student');
        }

        $ctx = $this->get_context();

        $this->assertCount(50, $ctx['students']);
        $this->assertNotSame('', $ctx['paginationhtml']);
    }

    /**
     * The single-activity export must carry each student's real access data (view count
     * and formatted first/last access timestamps), not just their name.
     */
    public function test_export_includes_actual_view_data(): void {
        $generator = $this->getDataGenerator();

        // Explicit distinct names: two independently-generated random users can
        // occasionally share the same fake name from the generator's fixed pool, which
        // would make the fullname()-keyed lookup below collide between the two rows.
        $viewed = $generator->create_user(['firstname' => 'Viewed', 'lastname' => 'Student']);
        $unviewed = $generator->create_user(['firstname' => 'Unviewed', 'lastname' => 'Student']);
        $generator->enrol_user($viewed->id, $this->course->id, 'student');
        $generator->enrol_user($unviewed->id, $this->course->id, 'student');

        $firstviewtime = time() - 3600;
        $lastviewtime = time();
        $this->insert_user_view($viewed->id, 3, $firstviewtime, $lastviewtime);

        [$filename, , $rows] = (new controller($this->cm, $this->context))->get_rows_for_export();

        $this->assertStringStartsWith('resourcestats_', $filename);

        $rowsbyname = [];
        foreach ($rows as $row) {
            $rowsbyname[$row[0]] = $row;
        }

        $never = get_string('never', 'local_resourcestats');
        $viewedrow = $rowsbyname[fullname($viewed)];
        $this->assertSame(3, $viewedrow[1]);
        $this->assertSame(userdate($firstviewtime), $viewedrow[2]);
        $this->assertSame(userdate($lastviewtime), $viewedrow[3]);

        $unviewedrow = $rowsbyname[fullname($unviewed)];
        $this->assertSame(0, $unviewedrow[1]);
        $this->assertSame($never, $unviewedrow[2]);
        $this->assertSame($never, $unviewedrow[3]);
    }

    /**
     * An activity with no enrolled students must export an empty (but well-formed) file
     * rather than erroring on a missing row to iterate.
     */
    public function test_export_with_no_students_returns_empty_rows(): void {
        [$filename, $columns, $rows] = (new controller($this->cm, $this->context))->get_rows_for_export();

        $this->assertStringStartsWith('resourcestats_', $filename);
        $this->assertNotEmpty($columns);
        $this->assertSame([], $rows);
    }

    /**
     * Builds a course forced into separate groups mode, with a role that has
     * local/resourcestats:view but not moodle/site:accessallgroups.
     *
     * @return array Four-element array: [$course, $cm, $context, $restrictedroleid].
     */
    private function create_separategroups_scenario(): array {
        $generator = $this->getDataGenerator();

        // The page module does not declare FEATURE_GROUPS support, so effectivegroupmode would
        // stay NOGROUPS regardless of the course's forced setting; the choice module does.
        $course = $generator->create_course(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $choice = $generator->create_module('choice', ['course' => $course->id]);
        $cmrecord = get_coursemodule_from_instance('choice', $choice->id, $course->id, false, MUST_EXIST);
        $modinfo = get_fast_modinfo($course);
        $cm = $modinfo->get_cm($cmrecord->id);
        $context = \context_module::instance($cmrecord->id);

        $restrictedroleid = $generator->create_role(['shortname' => 'grouprestrictedteacher']);
        $generator->create_role_capability(
            $restrictedroleid,
            ['local/resourcestats:view' => 'allow'],
            \context_system::instance()
        );

        return [$course, $cm, $context, $restrictedroleid];
    }

    /**
     * A teacher without moodle/site:accessallgroups, restricted to one of two separate
     * groups, must only see students from their own group; the other group's student
     * must not appear, and must not be miscounted as a deleted/erased row either.
     */
    public function test_group_restricted_teacher_sees_only_own_group(): void {
        global $DB;

        [$course, $cm, $context, $restrictedroleid] = $this->create_separategroups_scenario();
        $generator = $this->getDataGenerator();

        $group1 = $generator->create_group(['courseid' => $course->id]);
        $group2 = $generator->create_group(['courseid' => $course->id]);

        $ingroup = $generator->create_user();
        $outgroup = $generator->create_user();
        $generator->enrol_user($ingroup->id, $course->id, 'student');
        $generator->enrol_user($outgroup->id, $course->id, 'student');
        groups_add_member($group1, $ingroup);
        groups_add_member($group2, $outgroup);

        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, $restrictedroleid);
        groups_add_member($group1, $teacher);

        $DB->insert_record('local_resourcestats_user_views', (object) [
            'cmid' => $cm->id, 'courseid' => $cm->course, 'userid' => $ingroup->id, 'viewcount' => 4,
            'firstviewtime' => time(), 'lastviewtime' => time(),
        ]);
        $DB->insert_record('local_resourcestats_user_views', (object) [
            'cmid' => $cm->id, 'courseid' => $cm->course, 'userid' => $outgroup->id, 'viewcount' => 7,
            'firstviewtime' => time(), 'lastviewtime' => time(),
        ]);

        $this->setUser($teacher);
        $ctx = (new controller($cm, $context))->get_template_context();

        $this->assertCount(1, $ctx['students']);
        $this->assertStringContainsString(fullname($ingroup), $ctx['students'][0]['fullname']);
        $this->assertEquals(4, $ctx['totalviews']);
        $this->assertEquals(1, $ctx['uniqueviews']);
        // The other group's student must vanish entirely, not surface as a deleted row.
        $this->assertFalse($ctx['hasdeletedrow']);
    }

    /**
     * A teacher without moodle/site:accessallgroups who belongs to none of the course's
     * groups must see no students at all, not the full unfiltered list.
     */
    public function test_group_restricted_teacher_in_no_group_sees_no_students(): void {
        [$course, $cm, $context, $restrictedroleid] = $this->create_separategroups_scenario();
        $generator = $this->getDataGenerator();

        $group1 = $generator->create_group(['courseid' => $course->id]);
        $student = $generator->create_user();
        $generator->enrol_user($student->id, $course->id, 'student');
        groups_add_member($group1, $student);

        $this->insert_user_view_for($cm->id, $student->id, 3);

        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, $restrictedroleid);
        // Deliberately not added to any group.

        $this->setUser($teacher);
        $ctx = (new controller($cm, $context))->get_template_context();

        $this->assertEmpty($ctx['students']);
        $this->assertEquals(0, $ctx['totalviews']);
        $this->assertFalse($ctx['hasdeletedrow']);
    }

    /**
     * A teacher without moodle/site:accessallgroups must never see the course-wide
     * GDPR-erased totals (local_resourcestats_views.deletedviews/deletedcount), since that
     * aggregate cannot be attributed to any specific group once the student's row is gone.
     * A teacher who does hold accessallgroups must still see it, unaffected.
     */
    public function test_group_restricted_teacher_never_sees_gdpr_erased_totals(): void {
        global $DB;

        [$course, $cm, $context, $restrictedroleid] = $this->create_separategroups_scenario();
        $generator = $this->getDataGenerator();

        $group1 = $generator->create_group(['courseid' => $course->id]);
        $ingroup = $generator->create_user();
        $generator->enrol_user($ingroup->id, $course->id, 'student');
        groups_add_member($group1, $ingroup);

        $this->insert_user_view_for($cm->id, $ingroup->id, 2);

        // Simulates the aggregate state after an unrelated (out-of-group) student was
        // GDPR-erased: no row left in user_views, only the course-wide aggregate columns.
        $DB->insert_record('local_resourcestats_views', (object) [
            'cmid' => $cm->id, 'courseid' => $cm->course, 'totalviews' => 2, 'uniqueviews' => 1,
            'lastuserid' => null, 'lastviewtime' => time(),
            'deletedviews' => 8, 'deletedcount' => 2,
        ]);

        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, $restrictedroleid);
        groups_add_member($group1, $teacher);

        $this->setUser($teacher);
        $ctx = (new controller($cm, $context))->get_template_context();

        $this->assertFalse($ctx['hasdeletedrow']);
        $this->assertEquals(2, $ctx['totalviews']);
        $this->assertEquals(1, $ctx['uniqueviews']);
    }

    /**
     * Group membership ends with the enrolment, so a former student's views cannot be attributed
     * to any group: a restricted teacher, in a group or in none, gets no deleted row for them,
     * while a viewer of every group still does.
     */
    public function test_group_restricted_teacher_never_sees_unenrolled_students_views(): void {
        global $DB;

        [$course, $cm, $context, $restrictedroleid] = $this->create_separategroups_scenario();
        $generator = $this->getDataGenerator();

        $group1 = $generator->create_group(['courseid' => $course->id]);
        $group2 = $generator->create_group(['courseid' => $course->id]);
        $former = $generator->create_and_enrol($course, 'student');
        groups_add_member($group2, $former);
        $this->insert_user_view_for($cm->id, $former->id, 7);

        $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        enrol_get_plugin('manual')->unenrol_user($instance, $former->id);

        $ingroup = $generator->create_user();
        $generator->enrol_user($ingroup->id, $course->id, $restrictedroleid);
        groups_add_member($group1, $ingroup);
        $nogroup = $generator->create_user();
        $generator->enrol_user($nogroup->id, $course->id, $restrictedroleid);

        foreach ([$ingroup, $nogroup] as $teacher) {
            $this->setUser($teacher);
            $ctx = (new controller($cm, $context))->get_template_context();

            $this->assertFalse($ctx['hasdeletedrow']);
            $this->assertEquals(0, $ctx['totalviews']);
            $this->assertEquals(0, $ctx['uniqueviews']);
        }

        $this->setAdminUser();
        $ctx = (new controller($cm, $context))->get_template_context();

        $this->assertTrue($ctx['hasdeletedrow']);
        $this->assertEquals(7, $ctx['totalviews']);
    }

    /**
     * A teacher holding moodle/site:accessallgroups must still see every student
     * regardless of separate groups mode; the fix must not restrict privileged staff.
     */
    public function test_teacher_with_accessallgroups_sees_every_group(): void {
        [$course, $cm, $context] = $this->create_separategroups_scenario();
        $generator = $this->getDataGenerator();

        $group1 = $generator->create_group(['courseid' => $course->id]);
        $group2 = $generator->create_group(['courseid' => $course->id]);

        $s1 = $generator->create_user();
        $s2 = $generator->create_user();
        $generator->enrol_user($s1->id, $course->id, 'student');
        $generator->enrol_user($s2->id, $course->id, 'student');
        groups_add_member($group1, $s1);
        groups_add_member($group2, $s2);

        $this->insert_user_view_for($cm->id, $s1->id, 2);
        $this->insert_user_view_for($cm->id, $s2->id, 3);

        // The default editingteacher archetype includes moodle/site:accessallgroups.
        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');

        $this->setUser($teacher);
        $ctx = (new controller($cm, $context))->get_template_context();

        $this->assertCount(2, $ctx['students']);
        $this->assertEquals(5, $ctx['totalviews']);
    }

    /**
     * Inserts a view row for an arbitrary cmid/userid pair, independent of $this->cm.
     *
     * @param int $cmid      Course module ID.
     * @param int $userid    User ID.
     * @param int $viewcount Number of accesses.
     */
    private function insert_user_view_for(int $cmid, int $userid, int $viewcount): void {
        global $DB;
        $courseid = (int)$DB->get_field('course_modules', 'course', ['id' => $cmid]);
        $DB->insert_record('local_resourcestats_user_views', (object) [
            'cmid' => $cmid, 'courseid' => $courseid, 'userid' => $userid, 'viewcount' => $viewcount,
            'firstviewtime' => time(), 'lastviewtime' => time(),
        ]);
    }

    /**
     * Each student row carries their own completion situation, and the column only exists
     * when the activity tracks completion at all.
     */
    public function test_student_rows_carry_completion_state(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/completionlib.php');

        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['enablecompletion' => 1]);
        $page = $generator->create_module('page', [
            'course'     => $course->id,
            'completion' => COMPLETION_TRACKING_MANUAL,
        ]);
        $done = $generator->create_user(['firstname' => 'Done', 'lastname' => 'Student']);
        $notdone = $generator->create_user(['firstname' => 'Notdone', 'lastname' => 'Student']);
        $generator->enrol_user($done->id, $course->id, 'student');
        $generator->enrol_user($notdone->id, $course->id, 'student');
        $DB->insert_record('course_modules_completion', (object)[
            'coursemoduleid'  => $page->cmid,
            'userid'          => $done->id,
            'completionstate' => COMPLETION_COMPLETE,
            'overrideby'      => null,
            'timemodified'    => time(),
        ]);

        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');
        $this->setUser($teacher);

        $cm = get_fast_modinfo($course)->get_cm($page->cmid);
        $controller = new controller($cm, \context_module::instance($page->cmid));
        $context = $controller->get_template_context();

        $this->assertTrue($context['hascompletion']);

        $byname = [];
        foreach ($context['students'] as $student) {
            $byname[$student['fullname']] = $student['completed'];
        }

        $this->assertSame(get_string('yes'), $byname[fullname($done)]);
        $this->assertSame(get_string('no'), $byname[fullname($notdone)]);

        // The page offers one column for each question, completed and passed.
        $this->assertArrayHasKey('completed', $context['headers']);
        $this->assertArrayHasKey('passed', $context['headers']);
        $this->assertSame("\u{2014}", $context['students'][0]['passed']);
    }

    /**
     * A student whose enrolment is inactive (suspended or past its end date) is still listed,
     * since their views did happen, but their completion cell says why core leaves them out of
     * the completion totals instead of answering "yes" or "no".
     */
    public function test_inactive_enrolment_is_listed_with_its_own_completion_cell(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/completionlib.php');

        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['enablecompletion' => 1]);
        $page = $generator->create_module('page', [
            'course'     => $course->id,
            'completion' => COMPLETION_TRACKING_MANUAL,
        ]);
        $suspended = $generator->create_user(['firstname' => 'Suspended', 'lastname' => 'Student']);
        $expired = $generator->create_user(['firstname' => 'Expired', 'lastname' => 'Student']);
        $generator->enrol_user($suspended->id, $course->id, 'student', 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $generator->enrol_user($expired->id, $course->id, 'student', 'manual', time() - WEEKSECS, time() - DAYSECS);
        $DB->insert_record('course_modules_completion', (object)[
            'coursemoduleid'  => $page->cmid,
            'userid'          => $suspended->id,
            'completionstate' => COMPLETION_COMPLETE,
            'overrideby'      => null,
            'timemodified'    => time(),
        ]);

        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');
        $this->setUser($teacher);

        $cm = get_fast_modinfo($course)->get_cm($page->cmid);
        $context = (new controller($cm, \context_module::instance($page->cmid)))->get_template_context();

        $byname = [];
        foreach ($context['students'] as $student) {
            $byname[$student['fullname']] = $student['completed'];
        }

        $inactive = get_string('completion_state_inactive', 'local_resourcestats');
        $this->assertSame($inactive, $byname[fullname($suspended)]);
        $this->assertSame($inactive, $byname[fullname($expired)]);
    }

    /**
     * The export carries completed and passed as two columns; with no pass mark on the
     * activity the passed cell does not apply and holds a dash rather than "No".
     */
    public function test_export_splits_completed_and_passed_columns(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/completionlib.php');

        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['enablecompletion' => 1]);
        $page = $generator->create_module('page', [
            'course'     => $course->id,
            'completion' => COMPLETION_TRACKING_MANUAL,
        ]);
        $done = $generator->create_user(['firstname' => 'Done', 'lastname' => 'Student']);
        $notdone = $generator->create_user(['firstname' => 'Notdone', 'lastname' => 'Student']);
        $generator->enrol_user($done->id, $course->id, 'student');
        $generator->enrol_user($notdone->id, $course->id, 'student');
        $DB->insert_record('course_modules_completion', (object)[
            'coursemoduleid'  => $page->cmid,
            'userid'          => $done->id,
            'completionstate' => COMPLETION_COMPLETE,
            'overrideby'      => null,
            'timemodified'    => time(),
        ]);

        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');
        $this->setUser($teacher);

        $cm = get_fast_modinfo($course)->get_cm($page->cmid);
        [, $columns, $rows] = (new controller($cm, \context_module::instance($page->cmid)))->get_rows_for_export();

        $this->assertSame(
            [
                get_string('completion_state_completed', 'local_resourcestats'),
                get_string('completion_state_passed', 'local_resourcestats'),
            ],
            array_slice($columns, -2)
        );

        $cells = [];
        foreach ($rows as $row) {
            $cells[$row[0]] = array_slice($row, -2);
        }

        $dash = "\u{2014}";
        $this->assertSame([get_string('yes'), $dash], $cells[fullname($done)]);
        $this->assertSame([get_string('no'), $dash], $cells[fullname($notdone)]);
    }

    /**
     * A user enrolled with a role that lacks moodle/course:isincompletionreports is not a
     * student, so they are not listed at all, even on an activity with completion tracking.
     */
    public function test_user_without_student_capability_is_not_listed(): void {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');

        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['enablecompletion' => 1]);
        $page = $generator->create_module('page', [
            'course'     => $course->id,
            'completion' => COMPLETION_TRACKING_MANUAL,
        ]);

        $roleid = $generator->create_role(['shortname' => 'observeronly']);
        $observer = $generator->create_user(['firstname' => 'Observer', 'lastname' => 'Only']);
        $generator->enrol_user($observer->id, $course->id, $roleid);
        $student = $generator->create_user();
        $generator->enrol_user($student->id, $course->id, 'student');

        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');
        $this->setUser($teacher);

        $cm = get_fast_modinfo($course)->get_cm($page->cmid);
        $context = (new controller($cm, \context_module::instance($page->cmid)))->get_template_context();

        $this->assertSame([fullname($student)], array_column($context['students'], 'fullname'));
    }

    /**
     * A non-editing teacher's views recorded before the plugin counted students only are
     * neither listed nor shown as a deleted student's views: the teacher is still enrolled.
     */
    public function test_non_editing_teacher_views_are_neither_listed_nor_deleted(): void {
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($teacher->id, $this->course->id, 'teacher');
        $this->insert_user_view($teacher->id, 4);

        $ctx = $this->get_context();

        $this->assertEmpty($ctx['students']);
        $this->assertFalse($ctx['hasdeletedrow']);
    }

    /**
     * A user who viewed the activity and was then unenrolled is still shown in the deleted row.
     */
    public function test_unenrolled_user_views_shown_as_deleted_row(): void {
        $student = $this->getDataGenerator()->create_user();
        $this->insert_user_view($student->id, 2);

        $ctx = $this->get_context();

        $this->assertEmpty($ctx['students']);
        $this->assertTrue($ctx['hasdeletedrow']);
        $this->assertEquals(2, $ctx['deletedrow']['viewcount']);
    }

    /**
     * An activity without completion tracking gets no completion column at all.
     */
    public function test_no_completion_column_without_tracking(): void {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');

        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['enablecompletion' => 1]);
        $page = $generator->create_module('page', [
            'course'     => $course->id,
            'completion' => COMPLETION_TRACKING_NONE,
        ]);

        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');
        $this->setUser($teacher);

        $cm = get_fast_modinfo($course)->get_cm($page->cmid);
        $controller = new controller($cm, \context_module::instance($page->cmid));

        $this->assertFalse($controller->get_template_context()['hascompletion']);

        [, $columns] = $controller->get_rows_for_export();
        $this->assertNotContains(get_string('completion_state_completed', 'local_resourcestats'), $columns);
        $this->assertNotContains(get_string('completion_state_passed', 'local_resourcestats'), $columns);
    }
}
