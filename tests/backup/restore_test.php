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
 * PHPUnit tests for the backup and restore of the view statistics.
 *
 * @package    local_resourcestats
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_resourcestats\backup;

use advanced_testcase;
use backup;
use backup_controller;
use backup_setting;
use restore_controller;
use restore_dbops;
use stdClass;

/**
 * Backs up a course with recorded views and restores it into a new course.
 *
 * @package    local_resourcestats
 * @covers     \backup_local_resourcestats_plugin
 * @covers     \restore_local_resourcestats_plugin
 */
final class restore_test extends advanced_testcase {
    /** @var stdClass The source course. */
    private stdClass $course;

    /** @var stdClass The page module record of the source course. */
    private stdClass $page;

    /** @var stdClass The student who views the page twice, first. */
    private stdClass $first;

    /** @var stdClass The student who views the page once, last. */
    private stdClass $last;

    #[\Override]
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();

        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course();
        $this->page = $generator->create_module('page', ['course' => $this->course->id]);
        $this->first = $generator->create_and_enrol($this->course, 'student');
        $this->last = $generator->create_and_enrol($this->course, 'student');

        $this->view_page($this->first);
        $this->view_page($this->first);
        $this->view_page($this->last);

        $this->setAdminUser();
    }

    /**
     * Records one view of the source page through the real event and observer.
     *
     * @param stdClass $user The student viewing the page.
     */
    private function view_page(stdClass $user): void {
        $this->setUser($user);
        \mod_page\event\course_module_viewed::create([
            'context'  => \context_module::instance($this->page->cmid),
            'objectid' => $this->page->id,
        ])->trigger();
    }

    /**
     * Backs up the source course, leaving the backup's XML in its temporary directory.
     *
     * @param bool $users Whether the backup includes user data.
     * @return string The backup ID, also the name of its temporary directory.
     */
    private function backup(bool $users): string {
        global $CFG, $USER;

        $CFG->backup_file_logger_level = backup::LOG_NONE;

        // The import mode skips the ZIP; its user data setting is unlocked to test both values.
        $bc = new backup_controller(
            backup::TYPE_1COURSE,
            $this->course->id,
            backup::FORMAT_MOODLE,
            backup::INTERACTIVE_NO,
            backup::MODE_IMPORT,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_status(backup_setting::NOT_LOCKED);
        $bc->get_plan()->get_setting('users')->set_value($users);
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $bc->destroy();

        return $backupid;
    }

    /**
     * Backs up the source course and restores it into a new course.
     *
     * @param bool $backupusers  Whether the backup includes user data.
     * @param bool $restoreusers Whether the restore includes user data.
     * @return int The restored page's course module ID.
     */
    private function backup_and_restore(bool $backupusers, bool $restoreusers): int {
        global $USER;

        $backupid = $this->backup($backupusers);
        $newcourseid = restore_dbops::create_new_course(
            $this->course->fullname,
            $this->course->shortname . '_restored',
            $this->course->category
        );
        $rc = new restore_controller(
            $backupid,
            $newcourseid,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            $USER->id,
            backup::TARGET_NEW_COURSE
        );
        $rc->get_plan()->get_setting('users')->set_status(backup_setting::NOT_LOCKED);
        $rc->get_plan()->get_setting('users')->set_value($restoreusers);
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        $cms = get_fast_modinfo($newcourseid)->get_instances_of('page');

        return (int)reset($cms)->id;
    }

    /**
     * With user data in the backup and the restore, both tables come back under the restored
     * module and course, with the same counts, times and students as the source.
     */
    public function test_statistics_travel_with_user_data(): void {
        global $DB;

        $newcmid = $this->backup_and_restore(true, true);
        $newcourseid = (int)$DB->get_field('course_modules', 'course', ['id' => $newcmid]);

        $source = $DB->get_record('local_resourcestats_views', ['cmid' => $this->page->cmid], '*', MUST_EXIST);
        $views = $DB->get_record('local_resourcestats_views', ['cmid' => $newcmid], '*', MUST_EXIST);
        $this->assertEquals($newcourseid, $views->courseid);
        $this->assertEquals(3, $views->totalviews);
        $this->assertEquals(2, $views->uniqueviews);
        $this->assertEquals($this->last->id, $views->lastuserid);
        $this->assertEquals($source->lastviewtime, $views->lastviewtime);

        // Keyed by student; the field list is explicit, since "userid, *" is not valid on MySQL.
        $fields = 'userid, courseid, viewcount, firstviewtime, lastviewtime';
        $sourcerows = $DB->get_records('local_resourcestats_user_views', ['cmid' => $this->page->cmid], '', $fields);
        $rows = $DB->get_records('local_resourcestats_user_views', ['cmid' => $newcmid], '', $fields);
        $this->assertEqualsCanonicalizing([$this->first->id, $this->last->id], array_keys($rows));
        foreach ($rows as $userid => $row) {
            $this->assertEquals($newcourseid, $row->courseid);
            $this->assertEquals($sourcerows[$userid]->viewcount, $row->viewcount);
            $this->assertEquals($sourcerows[$userid]->firstviewtime, $row->firstviewtime);
            $this->assertEquals($sourcerows[$userid]->lastviewtime, $row->lastviewtime);
        }

        // The source course keeps its own rows.
        $this->assertCount(2, $sourcerows);
    }

    /**
     * A backup made without user data, the usual way to reuse a course, carries no statistics:
     * the restored course starts from zero, as it does for activity completion.
     */
    public function test_backup_without_user_data_carries_no_statistics(): void {
        global $DB;

        $newcmid = $this->backup_and_restore(false, false);

        $this->assertFalse($DB->record_exists('local_resourcestats_views', ['cmid' => $newcmid]));
        $this->assertFalse($DB->record_exists('local_resourcestats_user_views', ['cmid' => $newcmid]));
    }

    /**
     * The backup itself holds no statistics without user data, whatever the restore would do.
     * The module's XML has the plugin's element either way, with rows only in the first case.
     */
    public function test_backup_writes_rows_only_with_user_data(): void {
        global $CFG;

        foreach ([true, false] as $users) {
            $backupid = $this->backup($users);
            $xml = file_get_contents(
                "{$CFG->tempdir}/backup/{$backupid}/activities/page_{$this->page->cmid}/module.xml"
            );
            $this->assertStringContainsString('plugin_local_resourcestats_module', $xml);
            $this->assertSame($users, str_contains($xml, '<totalviews>3</totalviews>'));
            $this->assertSame($users, str_contains($xml, '<userview id='));
        }
    }

    /**
     * A backup made with user data, restored without it, leaves the statistics out too.
     */
    public function test_restore_without_user_data_skips_statistics(): void {
        global $DB;

        $newcmid = $this->backup_and_restore(true, false);

        $this->assertFalse($DB->record_exists('local_resourcestats_views', ['cmid' => $newcmid]));
        $this->assertFalse($DB->record_exists('local_resourcestats_user_views', ['cmid' => $newcmid]));
    }
}
