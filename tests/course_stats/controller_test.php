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
 * PHPUnit tests for the course_stats controller.
 *
 * @package    local_resourcestats
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_resourcestats\course_stats;

use advanced_testcase;
use context_course;

/**
 * Test cases for local_resourcestats\course_stats\controller.
 *
 * @package    local_resourcestats
 * @covers     \local_resourcestats\course_stats\controller
 * @covers     \local_resourcestats\local\group_visibility
 * @covers     \local_resourcestats\local\students
 */
final class controller_test extends advanced_testcase {
    /** @var \stdClass Test course. */
    private \stdClass $course;

    /** @var context_course Course context. */
    private context_course $context;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();

        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course();
        $this->context = context_course::instance($this->course->id);
        // The page requires a logged-in user, and activities are listed only if that user can
        // open them. Tests about a specific role set their own user.
        $this->setAdminUser();
    }

    /**
     * Inserts an aggregate view record directly into local_resourcestats_views.
     *
     * @param int      $cmid        Course module ID.
     * @param int      $totalviews  Total access count.
     * @param int      $uniqueviews Distinct student count.
     * @param int|null $lastviewts  Timestamp of last view; null for no timestamp.
     */
    private function insert_view_aggregate(
        int $cmid,
        int $totalviews,
        int $uniqueviews,
        ?int $lastviewts = null
    ): void {
        global $DB;
        $courseid = (int)$DB->get_field('course_modules', 'course', ['id' => $cmid]);
        $DB->insert_record('local_resourcestats_views', (object) [
            'cmid'         => $cmid,
            'courseid'       => $courseid,
            'totalviews'   => $totalviews,
            'uniqueviews'  => $uniqueviews,
            'lastuserid'   => null,
            'lastviewtime' => $lastviewts,
            'deletedviews' => 0,
            'deletedcount' => 0,
        ]);
    }

    /**
     * Inserts one student's row into local_resourcestats_user_views.
     *
     * @param int $cmid      Course module ID.
     * @param int $userid    Student user ID.
     * @param int $viewcount Number of accesses.
     */
    private function insert_user_view(int $cmid, int $userid, int $viewcount = 1): void {
        global $DB;
        $courseid = (int)$DB->get_field('course_modules', 'course', ['id' => $cmid]);
        $DB->insert_record('local_resourcestats_user_views', (object) [
            'cmid'          => $cmid,
            'courseid'        => $courseid,
            'userid'        => $userid,
            'viewcount'     => $viewcount,
            'firstviewtime' => time(),
            'lastviewtime'  => time(),
        ]);
    }

    /**
     * An activity's engagement counts only the students enrolled now, while the unique
     * column keeps the historical aggregate: a student who unenrolled and one erased via
     * GDPR still count as unique viewers, but not towards the percentage of enrolled
     * students who opened the activity.
     */
    public function test_engagement_ignores_viewers_no_longer_enrolled(): void {
        $gen = $this->getDataGenerator();
        $enrolled = $gen->create_user();
        $leaver = $gen->create_user();
        $promoted = $gen->create_user();
        $gen->enrol_user($enrolled->id, $this->course->id, 'student');
        $gen->enrol_user($promoted->id, $this->course->id, 'editingteacher');

        $page = $gen->create_module('page', ['course' => $this->course->id]);
        $cm = get_coursemodule_from_instance('page', $page->id, $this->course->id, false, MUST_EXIST);
        // Four unique viewers in the aggregate: the enrolled student, one who has left the
        // course (row kept), one who viewed as a student and is now a teacher, and one
        // erased via GDPR (row deleted, still in the aggregate).
        $this->insert_view_aggregate($cm->id, 8, 4);
        $this->insert_user_view($cm->id, $enrolled->id, 2);
        $this->insert_user_view($cm->id, $leaver->id, 2);
        $this->insert_user_view($cm->id, $promoted->id, 2);

        $row = $this->get_context()['activities'][0];

        $this->assertEquals(4, $row['uniqueviews']);
        // 1 enrolled student, who opened it: 100%, not 400%.
        $this->assertEquals(100, $row['engagementpct']);
    }

    /**
     * Returns the template context from a fresh controller instance.
     *
     * @param string $sort Sort column (default 'activityname').
     * @param string $dir  Sort direction (default 'asc').
     * @return array
     */
    private function get_context(string $sort = 'activityname', string $dir = 'asc'): array {
        return (new controller($this->course, $this->context, $sort, $dir))->get_template_context();
    }

    /**
     * Runs get_rows_for_export() and returns its rows as a list.
     *
     * The real export receives the rows as a generator, so they stream into the download; a
     * test needs them as an array to index and count them.
     *
     * @param \stdClass $course The course.
     * @param context_course $context The course context.
     * @return array Three-element array: [filename, columns, rows as a list].
     */
    private function export_course(\stdClass $course, context_course $context): array {
        [$filename, $columns, $rows] = (new controller($course, $context))->get_rows_for_export();

        $list = [];
        foreach ($rows as $row) {
            $list[] = $row;
        }

        return [$filename, $columns, $list];
    }

    /**
     * A non-editing teacher is not a student: not counted in totalstudents and, for a view of
     * theirs recorded before the plugin counted students only, not counted as an engaged viewer.
     */
    public function test_non_editing_teacher_is_not_counted(): void {
        global $DB;

        $gen = $this->getDataGenerator();
        $teacher = $gen->create_user();
        $gen->enrol_user($teacher->id, $this->course->id, 'teacher');
        $gen->enrol_user($gen->create_user()->id, $this->course->id, 'student');
        $page = $gen->create_module('page', ['course' => $this->course->id]);
        $DB->insert_record('local_resourcestats_user_views', (object) [
            'cmid' => $page->cmid, 'courseid' => $page->course, 'userid' => $teacher->id, 'viewcount' => 3,
            'firstviewtime' => time(), 'lastviewtime' => time(),
        ]);

        $ctx = $this->get_context();

        $this->assertEquals(1, $ctx['totalstudents']);
        $this->assertEquals(0, $ctx['activities'][0]['engagementpct']);
    }

    /**
     * The course export lists students only, and hands its rows over as a generator so that
     * download_data() writes them one at a time instead of receiving them all at once.
     */
    public function test_export_streams_student_rows_only(): void {
        $gen = $this->getDataGenerator();
        $teacher = $gen->create_user();
        $student = $gen->create_user();
        $gen->enrol_user($teacher->id, $this->course->id, 'teacher');
        $gen->enrol_user($student->id, $this->course->id, 'student');
        $gen->create_module('page', ['course' => $this->course->id]);

        [, , $rows] = (new controller($this->course, $this->context))->get_rows_for_export();
        $this->assertInstanceOf(\Generator::class, $rows);

        [, , $list] = $this->export_course($this->course, $this->context);
        $this->assertSame([fullname($student)], array_column($list, 1));
    }

    /**
     * The export reads views and completion a batch of activities at a time: a course with more
     * activities than one batch still gets every row right, in the first batch and the next.
     */
    public function test_export_spanning_several_batches(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/completionlib.php');

        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['enablecompletion' => 1]);
        $cmids = [];
        for ($i = 1; $i <= 51; $i++) {
            $cmids[$i] = (int)$gen->create_module('page', [
                'course'     => $course->id,
                'name'       => sprintf('Page %02d', $i),
                'completion' => COMPLETION_TRACKING_MANUAL,
            ])->cmid;
        }
        $student = $gen->create_and_enrol($course, 'student');
        $this->insert_user_view($cmids[1], (int)$student->id, 2);
        $this->insert_user_view($cmids[51], (int)$student->id, 5);
        foreach ([1, 51] as $i) {
            $DB->insert_record('course_modules_completion', (object)[
                'coursemoduleid'  => $cmids[$i],
                'userid'          => $student->id,
                'completionstate' => COMPLETION_COMPLETE,
                'overrideby'      => null,
                'timemodified'    => time(),
            ]);
        }
        $this->setUser($gen->create_and_enrol($course, 'editingteacher'));

        [, , $rows] = $this->export_course($course, context_course::instance($course->id));

        $this->assertCount(51, $rows);
        $byname = array_column($rows, null, 0);
        $yes = get_string('yes');
        $no = get_string('no');
        $this->assertSame([2, $yes], [$byname['Page 01'][2], $byname['Page 01'][5]]);
        $this->assertSame([0, $no], [$byname['Page 02'][2], $byname['Page 02'][5]]);
        $this->assertSame([0, $no], [$byname['Page 50'][2], $byname['Page 50'][5]]);
        $this->assertSame([5, $yes], [$byname['Page 51'][2], $byname['Page 51'][5]]);
    }

    /**
     * A course with no trackable activities returns hasactivities = false and an empty list.
     */
    public function test_no_trackable_activities_returns_empty_state(): void {
        $ctx = $this->get_context();
        $this->assertFalse($ctx['hasactivities']);
        $this->assertEmpty($ctx['activities']);
    }

    /**
     * An activity with no aggregate row in the views table has unviewed = true and all
     * numeric counts equal zero.
     */
    public function test_activity_with_no_views_is_marked_unviewed(): void {
        $this->getDataGenerator()->create_module('page', ['course' => $this->course->id, 'name' => 'Lesson']);

        $ctx = $this->get_context();
        $this->assertTrue($ctx['hasactivities']);
        $this->assertCount(1, $ctx['activities']);

        $row = $ctx['activities'][0];
        $this->assertTrue($row['unviewed']);
        $this->assertEquals(0, $row['totalviews']);
        $this->assertEquals(0, $row['uniqueviews']);
        $this->assertEquals(0, $row['engagementpct']);
        $this->assertSame('', $row['lastviewtime']);
    }

    /**
     * An activity with a view record shows correct totalviews, uniqueviews, and the
     * engagement percentage computed as round(uniqueviews / totalstudents * 100).
     */
    public function test_activity_row_has_correct_engagement_data(): void {
        $gen = $this->getDataGenerator();
        $s1 = $gen->create_user();
        $s2 = $gen->create_user();
        $gen->enrol_user($s1->id, $this->course->id, 'student');
        $gen->enrol_user($s2->id, $this->course->id, 'student');

        $page = $gen->create_module('page', ['course' => $this->course->id, 'name' => 'Lesson']);
        $cm = get_coursemodule_from_instance('page', $page->id, $this->course->id, false, MUST_EXIST);
        $this->insert_view_aggregate($cm->id, 5, 1);
        $this->insert_user_view($cm->id, $s1->id, 5);

        $ctx = $this->get_context();
        $row = $ctx['activities'][0];

        $this->assertFalse($row['unviewed']);
        $this->assertEquals(5, $row['totalviews']);
        $this->assertEquals(1, $row['uniqueviews']);
        // 2 students enrolled, 1 accessed: 50%.
        $this->assertEquals(50, $row['engagementpct']);
    }

    /**
     * When no students are enrolled, engagement percentage is always zero (prevents
     * division-by-zero).
     */
    public function test_engagement_is_zero_when_no_students_enrolled(): void {
        $gen = $this->getDataGenerator();
        $page = $gen->create_module('page', ['course' => $this->course->id, 'name' => 'Lesson']);
        $cm = get_coursemodule_from_instance('page', $page->id, $this->course->id, false, MUST_EXIST);
        $this->insert_view_aggregate($cm->id, 3, 3);

        $ctx = $this->get_context();
        $this->assertEquals(0, $ctx['activities'][0]['engagementpct']);
        $this->assertEquals(0, $ctx['totalstudents']);
    }

    /**
     * Users enrolled as editing teachers are not students and must not be counted in
     * totalstudents.
     */
    public function test_teacher_excluded_from_total_students(): void {
        $gen = $this->getDataGenerator();
        $gen->enrol_user($gen->create_user()->id, $this->course->id, 'editingteacher');
        $gen->enrol_user($gen->create_user()->id, $this->course->id, 'student');

        $gen->create_module('page', ['course' => $this->course->id]);

        $ctx = $this->get_context();
        $this->assertEquals(1, $ctx['totalstudents']);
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
    public function test_get_students_does_not_scale_with_enrolment_count(): void {
        global $DB;

        $gen = $this->getDataGenerator();
        $gen->create_module('page', ['course' => $this->course->id]);
        $gen->enrol_user($gen->create_user()->id, $this->course->id, 'student');

        $before = $DB->perf_get_queries();
        $this->get_context();
        $querieswithfew = $DB->perf_get_queries() - $before;

        for ($i = 0; $i < 20; $i++) {
            $gen->enrol_user($gen->create_user()->id, $this->course->id, 'student');
        }

        $before = $DB->perf_get_queries();
        $this->get_context();
        $querieswithmany = $DB->perf_get_queries() - $before;

        // 20 extra enrolled users must not add anywhere near 20 extra queries.
        $this->assertLessThan(10, $querieswithmany - $querieswithfew);
    }

    /**
     * The section field of each row must be a non-empty string derived from the course
     * format (e.g., "General" for section 0 in topics format).
     */
    public function test_activity_row_has_section_name(): void {
        $this->getDataGenerator()->create_module('page', ['course' => $this->course->id]);

        $ctx = $this->get_context();
        $this->assertNotEmpty($ctx['activities'][0]['section']);
        $this->assertIsString($ctx['activities'][0]['section']);
    }

    /**
     * Sorting by activityname ascending places the alphabetically earlier name first.
     */
    public function test_sort_by_activityname_asc(): void {
        $gen = $this->getDataGenerator();
        $gen->create_module('page', ['course' => $this->course->id, 'name' => 'Zeta resource']);
        $gen->create_module('page', ['course' => $this->course->id, 'name' => 'Alpha resource']);

        $ctx = $this->get_context('activityname', 'asc');
        $this->assertStringContainsString('Alpha', $ctx['activities'][0]['activityname']);
        $this->assertStringContainsString('Zeta', $ctx['activities'][1]['activityname']);
    }

    /**
     * Activity names sort in language order, so an accented or lowercase initial sits with its
     * letter instead of after "Z".
     */
    public function test_sort_by_activityname_follows_language_order(): void {
        $gen = $this->getDataGenerator();
        foreach (['Zoologia', 'Árvore de decisão', 'Ética', 'aula 1'] as $name) {
            $gen->create_module('page', ['course' => $this->course->id, 'name' => $name]);
        }

        $ctx = $this->get_context('activityname', 'asc');

        $this->assertSame(
            ['Árvore de decisão', 'aula 1', 'Ética', 'Zoologia'],
            array_column($ctx['activities'], 'activityname')
        );
    }

    /**
     * Sorting by activityname descending places the alphabetically later name first.
     */
    public function test_sort_by_activityname_desc(): void {
        $gen = $this->getDataGenerator();
        $gen->create_module('page', ['course' => $this->course->id, 'name' => 'Alpha resource']);
        $gen->create_module('page', ['course' => $this->course->id, 'name' => 'Zeta resource']);

        $ctx = $this->get_context('activityname', 'desc');
        $this->assertStringContainsString('Zeta', $ctx['activities'][0]['activityname']);
        $this->assertStringContainsString('Alpha', $ctx['activities'][1]['activityname']);
    }

    /**
     * Sorting by totalviews descending places the most-viewed activity first.
     */
    public function test_sort_by_totalviews_desc(): void {
        $gen = $this->getDataGenerator();
        $p1 = $gen->create_module('page', ['course' => $this->course->id, 'name' => 'Page A']);
        $p2 = $gen->create_module('page', ['course' => $this->course->id, 'name' => 'Page B']);
        $cm1 = get_coursemodule_from_instance('page', $p1->id, $this->course->id, false, MUST_EXIST);
        $cm2 = get_coursemodule_from_instance('page', $p2->id, $this->course->id, false, MUST_EXIST);
        $this->insert_view_aggregate($cm1->id, 3, 1);
        $this->insert_view_aggregate($cm2->id, 10, 1);

        $ctx = $this->get_context('totalviews', 'desc');
        $this->assertEquals(10, $ctx['activities'][0]['totalviews']);
        $this->assertEquals(3, $ctx['activities'][1]['totalviews']);
    }

    /**
     * An invalid sort parameter is silently rejected and the list falls back to
     * activityname ascending (default).
     */
    public function test_invalid_sort_falls_back_to_activityname_asc(): void {
        $gen = $this->getDataGenerator();
        $gen->create_module('page', ['course' => $this->course->id, 'name' => 'Zeta resource']);
        $gen->create_module('page', ['course' => $this->course->id, 'name' => 'Alpha resource']);

        $ctx = $this->get_context('notacolumn', 'asc');
        $this->assertStringContainsString('Alpha', $ctx['activities'][0]['activityname']);
        $this->assertStringContainsString('Zeta', $ctx['activities'][1]['activityname']);
    }

    /**
     * A teacher without moodle/site:accessallgroups, restricted to one of two separate
     * groups in a course with separate groups mode, must only count students from their
     * own group in totalstudents while every activity is itself in separate groups.
     */
    public function test_group_restricted_teacher_sees_only_own_group(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['groupmode' => SEPARATEGROUPS]);
        $context = context_course::instance($course->id);

        $group1 = $generator->create_group(['courseid' => $course->id]);
        $group2 = $generator->create_group(['courseid' => $course->id]);

        $ingroup = $generator->create_user();
        $outgroup = $generator->create_user();
        $generator->enrol_user($ingroup->id, $course->id, 'student');
        $generator->enrol_user($outgroup->id, $course->id, 'student');
        groups_add_member($group1, $ingroup);
        groups_add_member($group2, $outgroup);

        $restrictedroleid = $generator->create_role(['shortname' => 'grouprestrictedteacher']);
        $generator->create_role_capability(
            $restrictedroleid,
            ['local/resourcestats:view' => 'allow'],
            \context_system::instance()
        );
        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, $restrictedroleid);
        groups_add_member($group1, $teacher);

        $generator->create_module('page', ['course' => $course->id, 'groupmode' => SEPARATEGROUPS]);

        $this->setUser($teacher);
        $ctx = (new controller($course, $context))->get_template_context();

        $this->assertEquals(1, $ctx['totalstudents']);
        $this->assertFalse($ctx['showgrouptotal']);
    }

    /**
     * Builds a course in separate groups mode (not forced) with one student in the
     * teacher's own group and two in another group, plus a page set to "No groups" whose
     * course-wide aggregate counts all three students.
     *
     * @param bool $teacheringroup Whether the restricted teacher belongs to the first group.
     * @return array [course, context, teacher]
     */
    private function create_course_with_ungrouped_activity(bool $teacheringroup): array {
        global $DB;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 0]);
        $context = context_course::instance($course->id);

        $group1 = $generator->create_group(['courseid' => $course->id]);
        $group2 = $generator->create_group(['courseid' => $course->id]);
        $studentids = [];
        foreach ([$group1, $group2, $group2] as $group) {
            $student = $generator->create_user();
            $generator->enrol_user($student->id, $course->id, 'student');
            groups_add_member($group, $student);
            $studentids[] = $student->id;
        }

        $restrictedroleid = $generator->create_role(['shortname' => 'grouprestrictedteacher']);
        $generator->create_role_capability(
            $restrictedroleid,
            ['local/resourcestats:view' => 'allow'],
            \context_system::instance()
        );
        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, $restrictedroleid);
        if ($teacheringroup) {
            groups_add_member($group1, $teacher);
        }

        $page = $generator->create_module('page', ['course' => $course->id, 'groupmode' => NOGROUPS]);
        $cm = get_coursemodule_from_instance('page', $page->id, $course->id, false, MUST_EXIST);
        $DB->insert_record('local_resourcestats_views', (object) [
            'cmid' => $cm->id, 'courseid' => $cm->course, 'totalviews' => 5, 'uniqueviews' => 3,
            'lastuserid' => null, 'lastviewtime' => time(),
            'deletedviews' => 0, 'deletedcount' => 0,
        ]);
        foreach ($studentids as $studentid) {
            $this->insert_user_view($cm->id, $studentid);
        }

        return [$course, $context, $teacher];
    }

    /**
     * The course export scopes each activity by its own group mode, like the course page and
     * the activity page: an activity set to "No groups" lists every student of the course and
     * one in separate groups only the teacher's group.
     *
     * @dataProvider teacher_group_provider
     * @param bool $teacheringroup       Whether the teacher belongs to the first group.
     * @param int  $visibleingroupedpage Students the teacher sees in the separate-groups page.
     */
    public function test_export_lists_every_student_of_an_ungrouped_activity(
        bool $teacheringroup,
        int $visibleingroupedpage
    ): void {
        [$course, $context, $teacher] = $this->create_course_with_ungrouped_activity($teacheringroup);
        $this->getDataGenerator()->create_module('page', [
            'course'    => $course->id,
            'name'      => 'Grouped page',
            'groupmode' => SEPARATEGROUPS,
        ]);

        $this->setUser($teacher);
        [, , $rows] = $this->export_course($course, $context);

        $grouped = array_filter($rows, fn(array $row): bool => $row[0] === 'Grouped page');
        $ungrouped = array_values(array_diff_key($rows, $grouped));
        $this->assertCount(3, $ungrouped);
        $this->assertSame([1, 1, 1], array_column($ungrouped, 2));
        $this->assertCount($visibleingroupedpage, $grouped);
    }

    /**
     * A teacher in the first group, and a teacher in no group.
     *
     * @return array
     */
    public static function teacher_group_provider(): array {
        return [
            'teacher in a group'   => [true, 1],
            'teacher in no group'  => [false, 0],
        ];
    }

    /**
     * An activity set to "No groups" in a course in separate groups reads the course-wide
     * aggregate, so its engagement is measured against every student of the course, not
     * the restricted teacher's own group, and the footer counts that same population.
     */
    public function test_ungrouped_activity_in_separate_groups_course_uses_every_student(): void {
        [$course, $context, $teacher] = $this->create_course_with_ungrouped_activity(true);

        $this->setUser($teacher);
        $ctx = (new controller($course, $context))->get_template_context();
        $row = $ctx['activities'][0];

        $this->assertEquals(3, $row['uniqueviews']);
        // 3 of the course's 3 students; dividing by the teacher's group of 1 gave 300%.
        $this->assertEquals(100, $row['engagementpct']);
        $this->assertEquals(3, $ctx['totalstudents']);
        $this->assertTrue($ctx['showgrouptotal']);
        $this->assertEquals(1, $ctx['grouptotalstudents']);
    }

    /**
     * A restricted teacher in no group still sees the real engagement of an activity set
     * to "No groups", not 0% for an activity every student opened.
     */
    public function test_ungrouped_activity_engagement_for_teacher_in_no_group(): void {
        [$course, $context, $teacher] = $this->create_course_with_ungrouped_activity(false);

        $this->setUser($teacher);
        $ctx = (new controller($course, $context))->get_template_context();

        $this->assertEquals(100, $ctx['activities'][0]['engagementpct']);
        $this->assertEquals(3, $ctx['totalstudents']);
        $this->assertEquals(0, $ctx['grouptotalstudents']);
    }

    /**
     * A teacher restricted to one group must see per-activity totalviews/uniqueviews
     * recomputed from only their own group's students, never the course-wide aggregate
     * that includes the other group's access.
     */
    public function test_group_restricted_teacher_sees_only_own_group_activity_totals(): void {
        global $DB;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['groupmode' => SEPARATEGROUPS]);
        $context = context_course::instance($course->id);

        $group1 = $generator->create_group(['courseid' => $course->id]);
        $group2 = $generator->create_group(['courseid' => $course->id]);

        $ingroup = $generator->create_user();
        $outgroup = $generator->create_user();
        $generator->enrol_user($ingroup->id, $course->id, 'student');
        $generator->enrol_user($outgroup->id, $course->id, 'student');
        groups_add_member($group1, $ingroup);
        groups_add_member($group2, $outgroup);

        $restrictedroleid = $generator->create_role(['shortname' => 'grouprestrictedteacher']);
        $generator->create_role_capability(
            $restrictedroleid,
            ['local/resourcestats:view' => 'allow'],
            \context_system::instance()
        );
        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, $restrictedroleid);
        groups_add_member($group1, $teacher);

        // The activity's own groupmode must actually match the course's, mirroring how a
        // new activity inherits the course's group mode by default in the real UI; without
        // groupmodeforce, effectivegroupmode comes from the activity's own setting, not the
        // course's, so leaving it unset here would test an unrelated scenario (see the
        // per-activity-override fix, which handles exactly the case where they diverge).
        $page = $generator->create_module('page', ['course' => $course->id, 'groupmode' => SEPARATEGROUPS]);
        $cm = get_coursemodule_from_instance('page', $page->id, $course->id, false, MUST_EXIST);

        $now = time();
        $DB->insert_record('local_resourcestats_user_views', (object) [
            'cmid' => $cm->id, 'courseid' => $cm->course, 'userid' => $ingroup->id, 'viewcount' => 3,
            'firstviewtime' => $now - 200, 'lastviewtime' => $now - 100,
        ]);
        $DB->insert_record('local_resourcestats_user_views', (object) [
            'cmid' => $cm->id, 'courseid' => $cm->course, 'userid' => $outgroup->id, 'viewcount' => 9,
            'firstviewtime' => $now - 300, 'lastviewtime' => $now - 10,
        ]);
        // The aggregate is course-wide: 12 views, last visitor is the out-of-group student.
        $DB->insert_record('local_resourcestats_views', (object) [
            'cmid' => $cm->id, 'courseid' => $cm->course, 'totalviews' => 12, 'uniqueviews' => 2,
            'lastuserid' => $outgroup->id, 'lastviewtime' => $now - 10,
            'deletedviews' => 0, 'deletedcount' => 0,
        ]);

        $this->setUser($teacher);
        $ctx = (new controller($course, $context))->get_template_context();
        $row = $ctx['activities'][0];

        $this->assertEquals(3, $row['totalviews']);
        $this->assertEquals(1, $row['uniqueviews']);
        $this->assertEquals(100, $row['engagementpct']);
    }

    /**
     * A teacher restricted to no group must see zeroed-out activity totals, not the
     * unfiltered course-wide aggregate.
     */
    public function test_group_restricted_teacher_in_no_group_sees_zero_activity_totals(): void {
        global $DB;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['groupmode' => SEPARATEGROUPS]);
        $context = context_course::instance($course->id);

        $group1 = $generator->create_group(['courseid' => $course->id]);
        $student = $generator->create_user();
        $generator->enrol_user($student->id, $course->id, 'student');
        groups_add_member($group1, $student);

        $restrictedroleid = $generator->create_role(['shortname' => 'grouprestrictedteacher']);
        $generator->create_role_capability(
            $restrictedroleid,
            ['local/resourcestats:view' => 'allow'],
            \context_system::instance()
        );
        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, $restrictedroleid);
        // Deliberately not added to any group.

        // See the comment in the sibling test above: the activity must adopt the course's
        // groupmode explicitly, since effectivegroupmode is not forced here.
        $page = $generator->create_module('page', ['course' => $course->id, 'groupmode' => SEPARATEGROUPS]);
        $cm = get_coursemodule_from_instance('page', $page->id, $course->id, false, MUST_EXIST);

        $DB->insert_record('local_resourcestats_user_views', (object) [
            'cmid' => $cm->id, 'courseid' => $cm->course, 'userid' => $student->id, 'viewcount' => 4,
            'firstviewtime' => time(), 'lastviewtime' => time(),
        ]);
        $DB->insert_record('local_resourcestats_views', (object) [
            'cmid' => $cm->id, 'courseid' => $cm->course, 'totalviews' => 4, 'uniqueviews' => 1,
            'lastuserid' => $student->id, 'lastviewtime' => time(),
            'deletedviews' => 0, 'deletedcount' => 0,
        ]);

        $this->setUser($teacher);
        $ctx = (new controller($course, $context))->get_template_context();
        $row = $ctx['activities'][0];

        $this->assertEquals(0, $ctx['totalstudents']);
        $this->assertEquals(0, $row['totalviews']);
        $this->assertEquals(0, $row['uniqueviews']);
        $this->assertSame('', $row['lastviewtime']);
    }

    /**
     * The consolidated export for a course-level controller must also respect separate
     * groups: a group-restricted teacher's export must not contain rows for students
     * outside their own group.
     */
    public function test_export_rows_respect_group_restriction(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['groupmode' => SEPARATEGROUPS]);
        $context = context_course::instance($course->id);

        $group1 = $generator->create_group(['courseid' => $course->id]);
        $group2 = $generator->create_group(['courseid' => $course->id]);

        // Explicit distinct names: two independently-generated random users can
        // occasionally share the same fake name from the generator's fixed pool, which
        // would make the fullname()-based assertions below spuriously pass or fail.
        $ingroup = $generator->create_user(['firstname' => 'InGroup', 'lastname' => 'Student']);
        $outgroup = $generator->create_user(['firstname' => 'OutGroup', 'lastname' => 'Student']);
        $generator->enrol_user($ingroup->id, $course->id, 'student');
        $generator->enrol_user($outgroup->id, $course->id, 'student');
        groups_add_member($group1, $ingroup);
        groups_add_member($group2, $outgroup);

        $restrictedroleid = $generator->create_role(['shortname' => 'grouprestrictedteacher']);
        $generator->create_role_capability(
            $restrictedroleid,
            ['local/resourcestats:view' => 'allow'],
            \context_system::instance()
        );
        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, $restrictedroleid);
        groups_add_member($group1, $teacher);

        // In separate groups, as a new activity of this course gets in the form; the generator
        // would leave it as "No groups", which the export rightly lists in full.
        $generator->create_module('page', ['course' => $course->id, 'groupmode' => SEPARATEGROUPS]);

        $this->setUser($teacher);
        [, , $rows] = $this->export_course($course, $context);

        $studentnames = array_column($rows, 1);
        $this->assertContains(fullname($ingroup), $studentnames);
        $this->assertNotContains(fullname($outgroup), $studentnames);
    }

    /**
     * A teacher holding moodle/site:accessallgroups must still count every student
     * regardless of separate groups mode; the fix must not restrict privileged staff.
     */
    public function test_teacher_with_accessallgroups_sees_every_group(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['groupmode' => SEPARATEGROUPS]);
        $context = context_course::instance($course->id);

        $group1 = $generator->create_group(['courseid' => $course->id]);
        $group2 = $generator->create_group(['courseid' => $course->id]);

        $s1 = $generator->create_user();
        $s2 = $generator->create_user();
        $generator->enrol_user($s1->id, $course->id, 'student');
        $generator->enrol_user($s2->id, $course->id, 'student');
        groups_add_member($group1, $s1);
        groups_add_member($group2, $s2);

        // The default editingteacher archetype includes moodle/site:accessallgroups.
        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');

        $this->setUser($teacher);
        $ctx = (new controller($course, $context))->get_template_context();

        $this->assertEquals(2, $ctx['totalstudents']);
    }

    /**
     * When the course itself is NOT in separate groups but one activity overrides its own
     * group mode to separate groups, that activity's row must be scoped to the caller's own
     * group — using the group's own student count as the engagement denominator, not the
     * unrestricted course-wide totalstudents. The page must also expose the group total so
     * the UI can explain why that row's percentage differs from the course-wide count.
     *
     * Regression guard: group_visibility::get_course_group_restriction() (course-level,
     * via groups_get_course_groupmode()) is not equivalent to
     * get_activity_group_restriction() (activity-level, via groups_get_activity_groupmode(),
     * which is $cm->effectivegroupmode) — a course-level-only check would treat this
     * activity as unrestricted and leak the other group's totals.
     */
    public function test_activity_overriding_course_groupmode_scopes_its_own_row(): void {
        global $DB;

        $generator = $this->getDataGenerator();
        // Course is NOT in separate groups mode — the default.
        $course = $generator->create_course();
        $context = context_course::instance($course->id);

        $group1 = $generator->create_group(['courseid' => $course->id]);
        $group2 = $generator->create_group(['courseid' => $course->id]);

        $ingroup = $generator->create_user();
        $outgroup = $generator->create_user();
        $generator->enrol_user($ingroup->id, $course->id, 'student');
        $generator->enrol_user($outgroup->id, $course->id, 'student');
        groups_add_member($group1, $ingroup);
        groups_add_member($group2, $outgroup);

        $restrictedroleid = $generator->create_role(['shortname' => 'grouprestrictedteacher']);
        $generator->create_role_capability(
            $restrictedroleid,
            ['local/resourcestats:view' => 'allow'],
            \context_system::instance()
        );
        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, $restrictedroleid);
        groups_add_member($group1, $teacher);

        // The course itself is unrestricted; only this specific activity overrides its own
        // group mode to separate groups.
        $page = $generator->create_module('page', ['course' => $course->id, 'groupmode' => SEPARATEGROUPS]);
        $cm = get_coursemodule_from_instance('page', $page->id, $course->id, false, MUST_EXIST);

        $now = time();
        $DB->insert_record('local_resourcestats_user_views', (object) [
            'cmid' => $cm->id, 'courseid' => $cm->course, 'userid' => $ingroup->id, 'viewcount' => 6,
            'firstviewtime' => $now - 200, 'lastviewtime' => $now - 100,
        ]);
        $DB->insert_record('local_resourcestats_user_views', (object) [
            'cmid' => $cm->id, 'courseid' => $cm->course, 'userid' => $outgroup->id, 'viewcount' => 9,
            'firstviewtime' => $now - 300, 'lastviewtime' => $now - 10,
        ]);
        $DB->insert_record('local_resourcestats_views', (object) [
            'cmid' => $cm->id, 'courseid' => $cm->course, 'totalviews' => 15, 'uniqueviews' => 2,
            'lastuserid' => $outgroup->id, 'lastviewtime' => $now - 10,
            'deletedviews' => 0, 'deletedcount' => 0,
        ]);

        $this->setUser($teacher);
        $ctx = (new controller($course, $context))->get_template_context();
        $row = $ctx['activities'][0];

        // Course-wide totalstudents is unaffected (the course itself is not restricted).
        $this->assertEquals(2, $ctx['totalstudents']);
        // But the row itself is scoped to the caller's own group (1 student, 6 views), with
        // engagement computed against that group's own size (1), not the course-wide 2.
        $this->assertEquals(6, $row['totalviews']);
        $this->assertEquals(1, $row['uniqueviews']);
        $this->assertEquals(100, $row['engagementpct']);

        // The page must expose the group total so the discrepancy is explained in the UI.
        $this->assertTrue($ctx['showgrouptotal']);
        $this->assertEquals(1, $ctx['grouptotalstudents']);
    }

    /**
     * The consolidated export must scope an individually-overridden activity's rows to the
     * caller's own group even when the course itself is not in separate groups mode.
     */
    public function test_export_scopes_activity_overriding_course_groupmode(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = context_course::instance($course->id);

        $group1 = $generator->create_group(['courseid' => $course->id]);
        $group2 = $generator->create_group(['courseid' => $course->id]);

        // Explicit distinct names: two independently-generated random users can
        // occasionally share the same fake name from the generator's fixed pool, which
        // would make the fullname()-based assertions below spuriously pass or fail.
        $ingroup = $generator->create_user(['firstname' => 'InGroup', 'lastname' => 'Student']);
        $outgroup = $generator->create_user(['firstname' => 'OutGroup', 'lastname' => 'Student']);
        $generator->enrol_user($ingroup->id, $course->id, 'student');
        $generator->enrol_user($outgroup->id, $course->id, 'student');
        groups_add_member($group1, $ingroup);
        groups_add_member($group2, $outgroup);

        $restrictedroleid = $generator->create_role(['shortname' => 'grouprestrictedteacher']);
        $generator->create_role_capability(
            $restrictedroleid,
            ['local/resourcestats:view' => 'allow'],
            \context_system::instance()
        );
        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, $restrictedroleid);
        groups_add_member($group1, $teacher);

        $generator->create_module('page', ['course' => $course->id, 'groupmode' => SEPARATEGROUPS]);

        $this->setUser($teacher);
        [, , $rows] = $this->export_course($course, $context);

        $studentnames = array_column($rows, 1);
        $this->assertContains(fullname($ingroup), $studentnames);
        $this->assertNotContains(fullname($outgroup), $studentnames);
    }

    /**
     * The export must carry each student's real access data (view count and formatted
     * first/last access timestamps), not just their name — every export test until now
     * only asserted on which students appear, never on the row's own view data.
     */
    public function test_export_includes_actual_view_data(): void {
        global $DB;

        $generator = $this->getDataGenerator();
        $page = $generator->create_module('page', ['course' => $this->course->id]);
        $cm = get_coursemodule_from_instance('page', $page->id, $this->course->id, false, MUST_EXIST);

        // Explicit distinct names: two independently-generated random users can
        // occasionally share the same fake name from the generator's fixed pool, which
        // would make the fullname()-keyed lookup below collide between the two rows.
        $viewed = $generator->create_user(['firstname' => 'Viewed', 'lastname' => 'Student']);
        $unviewed = $generator->create_user(['firstname' => 'Unviewed', 'lastname' => 'Student']);
        $generator->enrol_user($viewed->id, $this->course->id, 'student');
        $generator->enrol_user($unviewed->id, $this->course->id, 'student');

        $firstviewtime = time() - 3600;
        $lastviewtime = time();
        $DB->insert_record('local_resourcestats_user_views', (object) [
            'cmid' => $cm->id, 'courseid' => $cm->course, 'userid' => $viewed->id, 'viewcount' => 7,
            'firstviewtime' => $firstviewtime, 'lastviewtime' => $lastviewtime,
        ]);

        [, , $rows] = $this->export_course($this->course, $this->context);

        $rowsbyname = [];
        foreach ($rows as $row) {
            $rowsbyname[$row[1]] = $row;
        }

        $never = get_string('never', 'local_resourcestats');
        $viewedrow = $rowsbyname[fullname($viewed)];
        $this->assertSame(7, $viewedrow[2]);
        $this->assertSame(userdate($firstviewtime), $viewedrow[3]);
        $this->assertSame(userdate($lastviewtime), $viewedrow[4]);

        $unviewedrow = $rowsbyname[fullname($unviewed)];
        $this->assertSame(0, $unviewedrow[2]);
        $this->assertSame($never, $unviewedrow[3]);
        $this->assertSame($never, $unviewedrow[4]);
    }

    /**
     * The export reports "completed" and "passed" in separate cells, like the course page does:
     * a pass only exists where the activity requires a passing grade, a student who did the
     * activity but failed it is completed only where no pass is required, and a student whose
     * enrolment is inactive is reported as such, never as "yes" or "no".
     */
    public function test_export_splits_completed_and_passed_columns(): void {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');

        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['enablecompletion' => 1]);
        $withpass = $generator->create_module('assign', [
            'course'               => $course->id,
            'name'                 => 'Graded with pass mark',
            'completion'           => COMPLETION_TRACKING_AUTOMATIC,
            'completionusegrade'   => 1,
            'completionpassgrade'  => 1,
            'gradepass'            => 50,
        ]);
        $nopass = $generator->create_module('page', [
            'course'     => $course->id,
            'name'       => 'Manual completion',
            'completion' => COMPLETION_TRACKING_MANUAL,
        ]);

        $passer = $generator->create_user(['firstname' => 'Passer', 'lastname' => 'Student']);
        $failer = $generator->create_user(['firstname' => 'Failer', 'lastname' => 'Student']);
        $idler = $generator->create_user(['firstname' => 'Idler', 'lastname' => 'Student']);
        foreach ([$passer, $failer, $idler] as $user) {
            $generator->enrol_user($user->id, $course->id, 'student');
        }
        $suspended = $generator->create_user(['firstname' => 'Suspended', 'lastname' => 'Student']);
        $generator->enrol_user($suspended->id, $course->id, 'student', 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $roleid = $generator->create_role(['shortname' => 'observeronly']);
        $observer = $generator->create_user(['firstname' => 'Observer', 'lastname' => 'Only']);
        $generator->enrol_user($observer->id, $course->id, $roleid);

        $modinfo = get_fast_modinfo($course);
        $completioninfo = new \completion_info($course);
        $setstate = function (int $cmid, \stdClass $user, int $state) use ($modinfo, $completioninfo): void {
            $completioninfo->internal_set_data($modinfo->get_cm($cmid), (object)[
                'id'              => 0,
                'coursemoduleid'  => $cmid,
                'userid'          => $user->id,
                'completionstate' => $state,
                'viewed'          => 0,
                'overrideby'      => null,
                'timemodified'    => time(),
            ], true);
        };
        $setstate((int)$withpass->cmid, $passer, COMPLETION_COMPLETE_PASS);
        $setstate((int)$withpass->cmid, $failer, COMPLETION_COMPLETE_FAIL);
        $setstate((int)$nopass->cmid, $passer, COMPLETION_COMPLETE);
        $setstate((int)$nopass->cmid, $suspended, COMPLETION_COMPLETE);

        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');
        $this->setUser($teacher);

        [, $columns, $rows] = $this->export_course($course, context_course::instance($course->id));

        $this->assertSame(
            [
                get_string('completion_state_completed', 'local_resourcestats'),
                get_string('completion_state_passed', 'local_resourcestats'),
            ],
            array_slice($columns, -2)
        );

        $cells = [];
        foreach ($rows as $row) {
            $cells[$row[0]][$row[1]] = array_slice($row, -2);
        }

        $yes = get_string('yes');
        $no = get_string('no');
        $dash = "\u{2014}";

        $this->assertSame([$yes, $yes], $cells['Graded with pass mark'][fullname($passer)]);
        $this->assertSame([$no, $no], $cells['Graded with pass mark'][fullname($failer)]);
        $this->assertSame([$no, $no], $cells['Graded with pass mark'][fullname($idler)]);
        // A role without moodle/course:isincompletionreports is not a student at all.
        $this->assertArrayNotHasKey(fullname($observer), $cells['Graded with pass mark']);

        $this->assertSame([$yes, $dash], $cells['Manual completion'][fullname($passer)]);
        $this->assertSame([$no, $dash], $cells['Manual completion'][fullname($idler)]);
        // Core leaves an inactive enrolment out of the completion totals, so the cell says why.
        $inactive = get_string('completion_state_inactive', 'local_resourcestats');
        $this->assertSame([$inactive, $dash], $cells['Manual completion'][fullname($suspended)]);
    }

    /**
     * The type column shows the activity type as the user's language names it, not the
     * internal module name stored in the database.
     */
    public function test_template_context_shows_localised_module_type(): void {
        $this->getDataGenerator()->create_module('page', ['course' => $this->course->id]);

        $ctx = $this->get_context();

        $this->assertSame(get_string('pluginname', 'mod_page'), $ctx['activities'][0]['modtype']);
    }

    /**
     * A course with no trackable activities must export an empty (but well-formed) file
     * rather than erroring on a missing activity to iterate.
     */
    public function test_export_with_no_trackable_activities_returns_empty_rows(): void {
        [$filename, $columns, $rows] = $this->export_course($this->course, $this->context);

        $this->assertStringStartsWith('resourcestats_course_', $filename);
        $this->assertNotEmpty($columns);
        $this->assertSame([], $rows);
    }

    /**
     * More than one page's worth of activities (PERPAGE = 50) must render a paging bar;
     * every other test in this file stays well under that threshold.
     */
    public function test_pagination_renders_when_activities_exceed_one_page(): void {
        $generator = $this->getDataGenerator();
        for ($i = 0; $i < 51; $i++) {
            $generator->create_module('page', ['course' => $this->course->id]);
        }

        $ctx = $this->get_context();

        $this->assertCount(50, $ctx['activities']);
        $this->assertNotSame('', $ctx['paginationhtml']);
    }

    /**
     * The activity table carries the completion aggregate, and marks an activity without
     * completion tracking as such rather than reporting it as zero completions.
     */
    public function test_template_context_includes_completion_columns(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/completionlib.php');

        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['enablecompletion' => 1]);
        $tracked = $generator->create_module('page', [
            'course'     => $course->id,
            'completion' => COMPLETION_TRACKING_MANUAL,
        ]);
        $untracked = $generator->create_module('page', [
            'course'     => $course->id,
            'completion' => COMPLETION_TRACKING_NONE,
        ]);

        $student = $generator->create_user();
        $generator->enrol_user($student->id, $course->id, 'student');
        $DB->insert_record('course_modules_completion', (object)[
            'coursemoduleid'  => $tracked->cmid,
            'userid'          => $student->id,
            'completionstate' => COMPLETION_COMPLETE,
            'overrideby'      => null,
            'timemodified'    => time(),
        ]);

        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');
        $this->setUser($teacher);

        $controller = new controller($course, \context_course::instance($course->id));
        $context = $controller->get_template_context();

        $byid = [];
        foreach ($context['activities'] as $activity) {
            $byid[$activity['cmid']] = $activity;
        }

        $this->assertTrue($byid[(int)$tracked->cmid]['hascompletion']);
        $this->assertSame(1, $byid[(int)$tracked->cmid]['completed']);
        $this->assertSame(1, $byid[(int)$tracked->cmid]['trackedtotal']);
        $this->assertFalse($byid[(int)$tracked->cmid]['haspass']);

        $this->assertFalse($byid[(int)$untracked->cmid]['hascompletion']);
        $this->assertSame(-1, $byid[(int)$untracked->cmid]['_completedsort']);
    }

    /**
     * Sorting by the completion column keeps activities where completion does not apply
     * below the ones where it does, instead of mixing them in with zero completions.
     */
    public function test_sorting_by_completed_places_inapplicable_last(): void {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');

        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['enablecompletion' => 1]);
        $generator->create_module('page', [
            'course'     => $course->id,
            'completion' => COMPLETION_TRACKING_NONE,
            'name'       => 'AAA no completion',
        ]);
        $tracked = $generator->create_module('page', [
            'course'     => $course->id,
            'completion' => COMPLETION_TRACKING_MANUAL,
            'name'       => 'BBB tracked',
        ]);

        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');
        $this->setUser($teacher);

        $controller = new controller($course, \context_course::instance($course->id), 'completed', 'desc');
        $context = $controller->get_template_context();

        $first = $context['activities'][0];
        $this->assertSame((int)$tracked->cmid, $first['cmid']);
    }

    /**
     * The completion lookup must cost the same whether the course has two activities or
     * twenty: it is fetched in one batched pass, not once per activity.
     *
     * This is the guard for the query cost this feature added to a page teachers open on
     * every course — the count-per-test baseline catches a regression only after the fact,
     * whereas this fails on the spot.
     */
    public function test_completion_lookup_does_not_scale_with_activity_count(): void {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');

        global $DB;

        // The shared fixture course has completion off; these figures only exist with it on.
        set_config('enablecompletion', 1);
        $DB->set_field('course', 'enablecompletion', 1, ['id' => $this->course->id]);
        rebuild_course_cache($this->course->id, true);
        $this->course = $DB->get_record('course', ['id' => $this->course->id], '*', MUST_EXIST);

        $gen = $this->getDataGenerator();
        $gen->enrol_user($gen->create_user()->id, $this->course->id, 'student');

        $addactivities = function (int $count) use ($gen): void {
            for ($i = 0; $i < $count; $i++) {
                $gen->create_module('page', [
                    'course'     => $this->course->id,
                    'completion' => COMPLETION_TRACKING_MANUAL,
                ]);
            }
        };

        // Each measurement is preceded by a discarded run. Creating an activity invalidates
        // the course cache, so the first call afterwards also pays to rebuild it — counting
        // that would measure the cost of the fixture instead of the cost of the page, and it
        // grows with the number of activities regardless of what this plugin does.
        $measure = function () use ($DB): int {
            $this->get_context();
            $before = $DB->perf_get_queries();
            $this->get_context();

            return $DB->perf_get_queries() - $before;
        };

        $addactivities(2);
        $querieswithfew = $measure();

        $addactivities(18);
        $querieswithmany = $measure();

        // 18 extra activities must not add queries at all: completion is read in one batched
        // pass for the whole page.
        $this->assertLessThan(3, $querieswithmany - $querieswithfew);
    }

    /**
     * In a course without separate groups, an activity can still be in separate groups: another
     * group's access to it must not lower the restricted teacher's "no activity" count.
     */
    public function test_no_access_alert_ignores_other_groups_views_on_a_restricted_activity(): void {
        global $DB;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['groupmode' => NOGROUPS]);
        $page = $generator->create_module('page', ['course' => $course->id, 'groupmode' => SEPARATEGROUPS]);
        $group1 = $generator->create_group(['courseid' => $course->id]);
        $group2 = $generator->create_group(['courseid' => $course->id]);
        $ingroup = $generator->create_and_enrol($course, 'student');
        $outgroup = $generator->create_and_enrol($course, 'student');
        $teacher = $generator->create_and_enrol($course, 'teacher');
        $nogroupteacher = $generator->create_and_enrol($course, 'teacher');
        groups_add_member($group1, $ingroup);
        groups_add_member($group2, $outgroup);
        groups_add_member($group1, $teacher);

        $DB->insert_record('local_resourcestats_user_views', (object) [
            'cmid' => $page->cmid, 'courseid' => $course->id, 'userid' => $outgroup->id, 'viewcount' => 1,
            'firstviewtime' => time(), 'lastviewtime' => time(),
        ]);

        $context = \context_course::instance($course->id);
        $expected = get_string('insight_zero_students_plural', 'local_resourcestats', 2);
        foreach ([$teacher, $nogroupteacher] as $viewer) {
            $this->setUser($viewer);
            $alerts = (new controller($course, $context))->get_template_context()['alerts'];
            $this->assertContains($expected, array_column($alerts, 'message'));
        }

        // A viewer of every group sees the access, leaving one student without any.
        $this->setAdminUser();
        $alerts = (new controller($course, $context))->get_template_context()['alerts'];
        $this->assertContains(
            get_string('insight_zero_students', 'local_resourcestats', 1),
            array_column($alerts, 'message')
        );

        // An access by the teacher's own group student does count.
        $DB->insert_record('local_resourcestats_user_views', (object) [
            'cmid' => $page->cmid, 'courseid' => $course->id, 'userid' => $ingroup->id, 'viewcount' => 1,
            'firstviewtime' => time(), 'lastviewtime' => time(),
        ]);
        $this->setUser($teacher);
        $alerts = (new controller($course, $context))->get_template_context()['alerts'];
        $this->assertContains(
            get_string('insight_zero_students', 'local_resourcestats', 1),
            array_column($alerts, 'message')
        );
    }

    /**
     * An activity waiting to be deleted is listed nowhere, and a hidden one only for a viewer
     * who may see hidden activities.
     */
    public function test_activities_the_viewer_cannot_open_are_left_out(): void {
        global $DB;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $shown = $generator->create_module('page', ['course' => $course->id]);
        $hidden = $generator->create_module('page', ['course' => $course->id, 'visible' => 0]);
        $deleting = $generator->create_module('page', ['course' => $course->id]);
        $DB->set_field('course_modules', 'deletioninprogress', 1, ['id' => $deleting->cmid]);
        rebuild_course_cache($course->id, true);
        $context = \context_course::instance($course->id);

        $generator->create_and_enrol($course, 'student');
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $roleid = $generator->create_role(['shortname' => 'statsonly']);
        $generator->create_role_capability($roleid, ['local/resourcestats:view' => 'allow'], \context_system::instance());
        $viewer = $generator->create_user();
        $generator->enrol_user($viewer->id, $course->id, $roleid);

        $expected = [
            [$teacher, [(int)$shown->cmid, (int)$hidden->cmid]],
            [$viewer, [(int)$shown->cmid]],
        ];
        foreach ($expected as [$user, $cmids]) {
            $this->setUser($user);
            $controller = new controller($course, $context);
            $this->assertEqualsCanonicalizing($cmids, array_column($controller->get_template_context()['activities'], 'cmid'));
            [, , $rows] = $controller->get_rows_for_export();
            // One enrolled student, so one export row per listed activity.
            $this->assertCount(count($cmids), iterator_to_array($rows, false));
        }
    }

    /**
     * A course with nothing to export offers no export button, instead of one with an empty link.
     */
    public function test_page_without_activities_has_no_export_buttons(): void {
        global $OUTPUT, $PAGE;

        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $this->setAdminUser();
        $PAGE->set_context($context);

        $data = (new controller($course, $context))->get_template_context();
        $html = $OUTPUT->render_from_template('local_resourcestats/course_stats_page', $data);

        $this->assertStringNotContainsString('href=""', $html);
        $this->assertStringNotContainsString(get_string('export_csv', 'local_resourcestats'), $html);
    }
}
