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
 * PHPUnit tests for the event observer.
 *
 * @package    local_resourcestats
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_resourcestats;

use advanced_testcase;
use local_resourcestats\observer;

/**
 * Test cases for local_resourcestats\observer.
 *
 * @package    local_resourcestats
 * @covers     \local_resourcestats\observer
 * @covers     \local_resourcestats\local\students
 */
final class observer_test extends advanced_testcase {
    /** @var \stdClass Test course. */
    private \stdClass $course;

    /** @var \stdClass Course module record for the test page resource. */
    private \stdClass $cm;

    /** @var \stdClass Student enrolled in $course. */
    private \stdClass $student;

    /** @var \stdClass Teacher enrolled with editing role. */
    private \stdClass $teacher;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();

        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $this->course->id]);
        $this->cm = get_coursemodule_from_instance(
            'page',
            $page->id,
            $this->course->id,
            false,
            MUST_EXIST
        );
        $this->student = $generator->create_user();
        $this->teacher = $generator->create_user();
        $generator->enrol_user($this->student->id, $this->course->id, 'student');
        $generator->enrol_user($this->teacher->id, $this->course->id, 'editingteacher');
    }

    /**
     * Fires course_module_viewed directly to the observer for the given user.
     *
     * @param \stdClass      $user User performing the view.
     * @param \stdClass|null $cm   Course module; defaults to $this->cm.
     */
    private function view_module(\stdClass $user, ?\stdClass $cm = null): void {
        $cm = $cm ?? $this->cm;
        $this->setUser($user);
        $context = \context_module::instance($cm->id);
        $event = \mod_page\event\course_module_viewed::create([
            'context'  => $context,
            'objectid' => $cm->instance,
        ]);
        observer::module_viewed($event);
    }

    /**
     * Guest users must never be tracked.
     */
    public function test_guest_user_is_skipped(): void {
        global $DB, $CFG;
        $guest = \core_user::get_user($CFG->siteguest);
        $this->view_module($guest);
        $this->assertFalse(
            $DB->record_exists('local_resourcestats_views', ['cmid' => $this->cm->id])
        );
    }

    /**
     * An editing teacher is not a student and must never be tracked.
     */
    public function test_teacher_is_skipped(): void {
        global $DB;
        $this->view_module($this->teacher);
        $this->assertFalse(
            $DB->record_exists('local_resourcestats_views', ['cmid' => $this->cm->id])
        );
    }

    /**
     * A non-editing teacher has no moodle/course:isincompletionreports either, so they are not
     * tracked, although they cannot manage activities.
     */
    public function test_non_editing_teacher_is_skipped(): void {
        global $DB;
        $nonediting = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($nonediting->id, $this->course->id, 'teacher');

        $this->view_module($nonediting);

        $this->assertFalse(
            $DB->record_exists('local_resourcestats_views', ['cmid' => $this->cm->id])
        );
    }

    /**
     * An administrator enrolled as a teacher must not count as a student through the
     * administrator's implicit permission to do anything.
     */
    public function test_administrator_enrolled_as_teacher_is_skipped(): void {
        global $DB;
        $admin = get_admin();
        $this->getDataGenerator()->enrol_user($admin->id, $this->course->id, 'editingteacher');

        $this->view_module($admin);

        $this->assertFalse(
            $DB->record_exists('local_resourcestats_views', ['cmid' => $this->cm->id])
        );
    }

    /**
     * A user holding the student role through a category assignment, without being enrolled in
     * the course, is not one of its students.
     */
    public function test_student_role_without_enrolment_is_skipped(): void {
        global $DB;
        $user = $this->getDataGenerator()->create_user();
        $studentroleid = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        role_assign($studentroleid, $user->id, \context_coursecat::instance($this->course->category)->id);

        $this->view_module($user);

        $this->assertFalse(
            $DB->record_exists('local_resourcestats_views', ['cmid' => $this->cm->id])
        );
    }

    /**
     * A student's first view must create one row in each statistics table.
     */
    public function test_first_access_creates_both_records(): void {
        global $DB;
        $this->view_module($this->student);
        $this->assertTrue(
            $DB->record_exists('local_resourcestats_views', ['cmid' => $this->cm->id])
        );
        $this->assertTrue($DB->record_exists(
            'local_resourcestats_user_views',
            ['cmid' => $this->cm->id, 'userid' => $this->student->id]
        ));
    }

    /**
     * On first access firstviewtime and lastviewtime must be identical and non-zero.
     */
    public function test_first_access_sets_equal_timestamps(): void {
        global $DB;
        $this->view_module($this->student);
        $record = $DB->get_record(
            'local_resourcestats_user_views',
            ['cmid' => $this->cm->id, 'userid' => $this->student->id]
        );
        $this->assertNotEmpty($record->firstviewtime);
        $this->assertEquals($record->firstviewtime, $record->lastviewtime);
    }

    /**
     * Each subsequent view by the same student must increment viewcount.
     */
    public function test_repeat_access_increments_viewcount(): void {
        global $DB;
        $this->view_module($this->student);
        $this->view_module($this->student);
        $record = $DB->get_record(
            'local_resourcestats_user_views',
            ['cmid' => $this->cm->id, 'userid' => $this->student->id]
        );
        $this->assertEquals(2, (int) $record->viewcount);
    }

    /**
     * firstviewtime must not change on a subsequent access.
     */
    public function test_repeat_access_preserves_first_timestamp(): void {
        global $DB;
        $this->view_module($this->student);

        // Backdate firstviewtime so we can assert it remains unchanged.
        $past = time() - 3600;
        $DB->set_field(
            'local_resourcestats_user_views',
            'firstviewtime',
            $past,
            ['cmid' => $this->cm->id, 'userid' => $this->student->id]
        );

        $this->view_module($this->student);

        $record = $DB->get_record(
            'local_resourcestats_user_views',
            ['cmid' => $this->cm->id, 'userid' => $this->student->id]
        );
        $this->assertEquals($past, (int) $record->firstviewtime);
    }

    /**
     * lastviewtime must be updated on each subsequent access.
     */
    public function test_repeat_access_updates_last_timestamp(): void {
        global $DB;
        $this->view_module($this->student);

        // Backdate lastviewtime to confirm it gets updated on the next view.
        $past = time() - 3600;
        $DB->set_field(
            'local_resourcestats_user_views',
            'lastviewtime',
            $past,
            ['cmid' => $this->cm->id, 'userid' => $this->student->id]
        );

        $this->view_module($this->student);

        $record = $DB->get_record(
            'local_resourcestats_user_views',
            ['cmid' => $this->cm->id, 'userid' => $this->student->id]
        );
        $this->assertGreaterThan($past, (int) $record->lastviewtime);
    }

    /**
     * uniqueviews must only increase on the first view by each distinct student.
     */
    public function test_unique_count_increments_only_on_first_access(): void {
        global $DB;
        $this->view_module($this->student);
        $this->view_module($this->student);
        $this->view_module($this->student);
        $aggregate = $DB->get_record('local_resourcestats_views', ['cmid' => $this->cm->id]);
        $this->assertEquals(1, (int) $aggregate->uniqueviews);
    }

    /**
     * totalviews must increase on every access, including repeats by the same student.
     */
    public function test_total_count_increments_every_access(): void {
        global $DB;
        $this->view_module($this->student);
        $this->view_module($this->student);
        $this->view_module($this->student);
        $aggregate = $DB->get_record('local_resourcestats_views', ['cmid' => $this->cm->id]);
        $this->assertEquals(3, (int) $aggregate->totalviews);
    }

    /**
     * Two students must be tracked independently without interfering with each other.
     */
    public function test_two_students_tracked_independently(): void {
        global $DB;
        $student2 = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student2->id, $this->course->id, 'student');

        $this->view_module($this->student);
        $this->view_module($this->student);
        $this->view_module($student2);

        $record1 = $DB->get_record(
            'local_resourcestats_user_views',
            ['cmid' => $this->cm->id, 'userid' => $this->student->id]
        );
        $record2 = $DB->get_record(
            'local_resourcestats_user_views',
            ['cmid' => $this->cm->id, 'userid' => $student2->id]
        );

        $this->assertEquals(2, (int) $record1->viewcount);
        $this->assertEquals(1, (int) $record2->viewcount);

        $aggregate = $DB->get_record('local_resourcestats_views', ['cmid' => $this->cm->id]);
        $this->assertEquals(3, (int) $aggregate->totalviews);
        $this->assertEquals(2, (int) $aggregate->uniqueviews);
    }


    /**
     * Deletes a course module through whichever core API the running branch offers.
     *
     * Moodle 5.2 moved this operation to core_courseformat\local\cmactions::delete() and
     * deprecated the global function, which now emits a debugging() notice; 4.5 and 5.1 only
     * have the global function, and their cmactions class has no delete() at all. Choosing by
     * whether the method exists keeps each branch on its own supported path — a version number
     * check would have to be revised every time the range moves.
     *
     * @param int $cmid Course module ID.
     */
    private function delete_module(int $cmid): void {
        $cmactions = new \core_courseformat\local\cmactions($this->course);

        if (method_exists($cmactions, 'delete')) {
            $cmactions->delete($cmid);
            return;
        }

        course_delete_module($cmid);
    }

    /**
     * Deleting a course module via the real core API must remove its rows from both
     * statistics tables, not just leave them orphaned.
     */
    public function test_course_delete_module_removes_statistics_rows(): void {
        global $DB;

        $this->view_module($this->student);
        $this->assertTrue($DB->record_exists('local_resourcestats_views', ['cmid' => $this->cm->id]));

        $this->delete_module((int)$this->cm->id);

        $this->assertFalse($DB->record_exists('local_resourcestats_views', ['cmid' => $this->cm->id]));
        $this->assertFalse($DB->record_exists('local_resourcestats_user_views', ['cmid' => $this->cm->id]));
    }

    /**
     * Deleting a course module must not affect statistics rows belonging to a different
     * module.
     */
    public function test_course_delete_module_does_not_affect_other_modules(): void {
        global $DB;

        $otherpage = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id]);
        $othercm = get_coursemodule_from_instance('page', $otherpage->id, $this->course->id, false, MUST_EXIST);
        $this->view_module($this->student, $othercm);

        $this->view_module($this->student);
        $this->delete_module((int)$this->cm->id);

        $this->assertTrue($DB->record_exists('local_resourcestats_views', ['cmid' => $othercm->id]));
    }

    /**
     * Deleting an entire course via the real core API must remove statistics rows for
     * every module it contained, although core fires no course_module_deleted for them.
     */
    public function test_delete_course_removes_statistics_rows(): void {
        global $DB;

        $this->view_module($this->student);
        $this->assertTrue($DB->record_exists('local_resourcestats_views', ['cmid' => $this->cm->id]));

        delete_course($this->course, false);

        $this->assertFalse($DB->record_exists('local_resourcestats_views', ['cmid' => $this->cm->id]));
        $this->assertFalse($DB->record_exists('local_resourcestats_user_views', ['cmid' => $this->cm->id]));
    }

    /**
     * Deleting a course removes only that course's rows: another course's statistics, and a
     * row orphaned some other way, are left alone (no purge of the whole table runs).
     */
    public function test_delete_course_leaves_other_rows_alone(): void {
        global $DB;

        $generator = $this->getDataGenerator();
        $othercourse = $generator->create_course();
        $otherpage = $generator->create_module('page', ['course' => $othercourse->id]);
        $generator->enrol_user($this->student->id, $othercourse->id, 'student');
        $othercm = get_coursemodule_from_instance('page', $otherpage->id, $othercourse->id, false, MUST_EXIST);
        $this->view_module($this->student, $othercm);
        $this->view_module($this->student);

        $DB->insert_record('local_resourcestats_views', (object) [
            'cmid' => 999999, 'courseid' => 0, 'totalviews' => 5, 'uniqueviews' => 1,
            'lastuserid' => $this->student->id, 'lastviewtime' => time(),
            'deletedviews' => 0, 'deletedcount' => 0,
        ]);

        delete_course($this->course, false);

        $this->assertFalse($DB->record_exists('local_resourcestats_user_views', ['cmid' => $this->cm->id]));
        $this->assertTrue($DB->record_exists('local_resourcestats_user_views', ['cmid' => $othercm->id]));
        $this->assertTrue($DB->record_exists('local_resourcestats_views', ['cmid' => $othercm->id]));
        $this->assertTrue($DB->record_exists('local_resourcestats_views', ['cmid' => 999999]));
    }

    /**
     * A restore that deletes the existing contents of the course removes that course's rows.
     * remove_course_contents() deletes the modules there without course_module_deleted, and no
     * hook is dispatched: only course_content_deleted fires, once the modules are gone, so the
     * rows are found through the course ID both tables store. Another course is left alone.
     */
    public function test_restore_deleting_course_contents_removes_statistics_rows(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

        $generator = $this->getDataGenerator();
        $othercourse = $generator->create_course();
        $otherpage = $generator->create_module('page', ['course' => $othercourse->id]);
        $generator->enrol_user($this->student->id, $othercourse->id, 'student');
        $othercm = get_coursemodule_from_instance('page', $otherpage->id, $othercourse->id, false, MUST_EXIST);
        $this->view_module($this->student, $othercm);
        $this->view_module($this->student);

        $this->assertEquals(
            $this->course->id,
            $DB->get_field('local_resourcestats_user_views', 'courseid', ['cmid' => $this->cm->id])
        );
        $this->assertEquals($this->course->id, $DB->get_field('local_resourcestats_views', 'courseid', ['cmid' => $this->cm->id]));

        // The call restore_controller::execute_plan() makes for a "delete the existing contents" target.
        \restore_dbops::delete_course_content($this->course->id);

        $this->assertFalse($DB->record_exists('course_modules', ['id' => $this->cm->id]));
        $this->assertFalse($DB->record_exists('local_resourcestats_user_views', ['cmid' => $this->cm->id]));
        $this->assertFalse($DB->record_exists('local_resourcestats_views', ['cmid' => $this->cm->id]));
        $this->assertTrue($DB->record_exists('local_resourcestats_user_views', ['cmid' => $othercm->id]));
        $this->assertTrue($DB->record_exists('local_resourcestats_views', ['cmid' => $othercm->id]));
    }

    /**
     * Calls the observer's private insert_if_absent() helper.
     *
     * Two concurrent first views cannot be reproduced in a single PHPUnit process, so the
     * request that loses the race is reproduced directly: its insert runs after the other
     * request's row already exists.
     *
     * @param string    $table      Table name without prefix.
     * @param \stdClass $record     Row to insert.
     * @param array     $conditions The row's unique key.
     * @return bool
     */
    private function insert_if_absent(string $table, \stdClass $record, array $conditions): bool {
        $method = new \ReflectionMethod(observer::class, 'insert_if_absent');
        return $method->invoke(null, $table, $record, $conditions);
    }

    /**
     * The request that loses the first-view race on the aggregate's unique cmid key must
     * be told so, not thrown out, so it can increment the row the other request created.
     */
    public function test_losing_the_aggregate_insert_race_is_reported(): void {
        global $DB;
        $this->view_module($this->student);

        $record = (object) [
            'cmid' => $this->cm->id, 'totalviews' => 1, 'uniqueviews' => 1,
            'lastuserid' => $this->student->id, 'lastviewtime' => time(),
        ];
        $this->assertFalse($this->insert_if_absent('local_resourcestats_views', $record, ['cmid' => $this->cm->id]));
        $this->assertEquals(1, $DB->count_records('local_resourcestats_views', ['cmid' => $this->cm->id]));
    }

    /**
     * The same applies to the student's own row (cmid, userid), e.g. on a double click.
     */
    public function test_losing_the_student_row_insert_race_is_reported(): void {
        $this->view_module($this->student);

        $conditions = ['cmid' => $this->cm->id, 'userid' => $this->student->id];
        $record = (object) ($conditions + ['viewcount' => 1, 'firstviewtime' => time(), 'lastviewtime' => time()]);
        $this->assertFalse($this->insert_if_absent('local_resourcestats_user_views', $record, $conditions));
    }

    /**
     * A write failure that is not a lost race must still surface.
     */
    public function test_insert_failure_other_than_a_lost_race_is_rethrown(): void {
        // No cmid at all: the NOT NULL column rejects the row, and no row has the key.
        $record = (object) ['totalviews' => 1, 'uniqueviews' => 1];

        $this->expectException(\dml_write_exception::class);
        $this->insert_if_absent('local_resourcestats_views', $record, ['cmid' => 999999]);
    }

    /**
     * When the aggregate row is missing but the student already has their own row, the
     * view is a repeat: the aggregate is created without counting a new unique student.
     */
    public function test_repeat_view_without_aggregate_is_not_counted_as_unique(): void {
        global $DB;
        $this->view_module($this->student);
        $DB->delete_records('local_resourcestats_views', ['cmid' => $this->cm->id]);

        $this->view_module($this->student);

        $aggregate = $DB->get_record('local_resourcestats_views', ['cmid' => $this->cm->id]);
        $this->assertEquals(1, (int) $aggregate->totalviews);
        $this->assertEquals(0, (int) $aggregate->uniqueviews);
        $userrecord = $DB->get_record(
            'local_resourcestats_user_views',
            ['cmid' => $this->cm->id, 'userid' => $this->student->id]
        );
        $this->assertEquals(2, (int) $userrecord->viewcount);
    }
}
