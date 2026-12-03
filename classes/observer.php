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
 * Event observers and hook callbacks that keep the statistics tables up to date.
 *
 * @package    local_resourcestats
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_resourcestats;

use context_course;
use local_resourcestats\local\students;
use stdClass;

/**
 * Class observer
 *
 * @package local_resourcestats
 */
class observer {
    /**
     * Handles the course_module_viewed event to update view statistics.
     *
     * Records only students as local\students defines them; teachers, managers, guests and
     * users reaching the course through guest access are skipped.
     * Tracks both total accesses and distinct-student (unique) views.
     *
     * @param \core\event\base $event The triggered event.
     * @throws \dml_exception
     */
    public static function module_viewed(\core\event\base $event): void {
        global $DB;

        $cmid = $event->contextinstanceid;
        $userid = $event->userid;
        $courseid = $event->courseid;
        $time = $event->timecreated;

        if (empty($cmid) || empty($userid) || empty($courseid) || isguestuser($userid)) {
            return;
        }

        $coursecontext = context_course::instance($courseid, IGNORE_MISSING);
        if (!$coursecontext) {
            return;
        }

        if (!students::is_student($coursecontext, (int)$userid)) {
            return;
        }

        $isunique = self::record_student_view($cmid, $userid, $time);
        self::record_module_view($cmid, $userid, $time, $isunique);
    }

    /**
     * Counts one view in the student's own row and reports whether it was their first.
     *
     * The first view is decided by whoever wins the insert, not by the existence check
     * before it: two requests from the same student (a double click) can both find no row,
     * and only one of them may count as the student's first view.
     *
     * @param int $cmid   Course module ID.
     * @param int $userid Student user ID.
     * @param int $time   Time of the view.
     * @return bool True when this call created the student's row.
     * @throws \dml_exception
     */
    private static function record_student_view(int $cmid, int $userid, int $time): bool {
        global $DB;

        $conditions = ['cmid' => $cmid, 'userid' => $userid];
        if (!$DB->record_exists('local_resourcestats_user_views', $conditions)) {
            $record = (object) [
                'cmid'          => $cmid,
                'userid'        => $userid,
                'viewcount'     => 1,
                'firstviewtime' => $time,
                'lastviewtime'  => $time,
            ];
            if (self::insert_if_absent('local_resourcestats_user_views', $record, $conditions)) {
                return true;
            }
        }

        // Incremented in SQL rather than read, changed in PHP and saved with update_record():
        // concurrent views would otherwise read the same value and one of them would be lost.
        // The DML API has no atomic increment, hence execute(), as core does in
        // \core_question\versions::increment_next_version().
        $DB->execute(
            "UPDATE {local_resourcestats_user_views}
                SET viewcount = viewcount + 1,
                    lastviewtime = :time
              WHERE cmid = :cmid
                AND userid = :userid",
            ['time' => $time, 'cmid' => $cmid, 'userid' => $userid]
        );

        return false;
    }

    /**
     * Counts one view in the module's aggregate row.
     *
     * @param int  $cmid     Course module ID.
     * @param int  $userid   Student user ID.
     * @param int  $time     Time of the view.
     * @param bool $isunique Whether this was the student's first view of the module.
     * @throws \dml_exception
     */
    private static function record_module_view(int $cmid, int $userid, int $time, bool $isunique): void {
        global $DB;

        $conditions = ['cmid' => $cmid];
        if (!$DB->record_exists('local_resourcestats_views', $conditions)) {
            $record = (object) [
                'cmid'         => $cmid,
                'totalviews'   => 1,
                'uniqueviews'  => (int) $isunique,
                'lastuserid'   => $userid,
                'lastviewtime' => $time,
            ];
            if (self::insert_if_absent('local_resourcestats_views', $record, $conditions)) {
                return;
            }
        }

        // Atomic increment, for the same reason as in record_student_view().
        $DB->execute(
            "UPDATE {local_resourcestats_views}
                SET totalviews = totalviews + 1,
                    uniqueviews = uniqueviews + :uniqueincrement,
                    lastuserid = :userid,
                    lastviewtime = :time
              WHERE cmid = :cmid",
            ['uniqueincrement' => (int) $isunique, 'userid' => $userid, 'time' => $time, 'cmid' => $cmid]
        );
    }

    /**
     * Inserts a row unless a concurrent request has already inserted the same unique key.
     *
     * Two first views of the same module can both pass the existence check before either
     * inserts; the second insert then violates the table's unique key. That case is reported
     * as false so the caller can fall back to incrementing the row the other request created.
     * On PostgreSQL the failed statement does not abort an enclosing transaction: the driver
     * rolls back to its own savepoint on error (MDL-35506).
     *
     * @param string   $table      Table name without prefix.
     * @param stdClass $record     Row to insert.
     * @param array    $conditions The unique key of the row, used to tell a lost race apart
     *                             from any other write failure.
     * @return bool True when this call inserted the row, false when the key was already taken.
     * @throws \dml_write_exception When the insert fails for any other reason.
     * @throws \dml_exception
     */
    private static function insert_if_absent(string $table, stdClass $record, array $conditions): bool {
        global $DB;

        try {
            $DB->insert_record($table, $record, false);
            return true;
        } catch (\dml_write_exception $e) {
            if ($DB->record_exists($table, $conditions)) {
                return false;
            }
            throw $e;
        }
    }

    /**
     * Handles the course_module_deleted event by removing that module's statistics.
     *
     * Without this, rows in both tables become orphaned once the module (and its context)
     * are gone, which also makes them unreachable from the Privacy API: get_contexts_for_userid()
     * joins on {context} by cmid, and a deleted module has no context row left to match.
     *
     * Only one module deleted on its own fires this event; a whole course is handled by
     * before_course_deleted().
     *
     * @param \core\event\course_module_deleted $event The triggered event.
     * @throws \dml_exception
     */
    public static function course_module_deleted(\core\event\course_module_deleted $event): void {
        global $DB;

        $cmid = $event->objectid;
        $DB->delete_records('local_resourcestats_user_views', ['cmid' => $cmid]);
        $DB->delete_records('local_resourcestats_views', ['cmid' => $cmid]);
    }

    /**
     * Removes the statistics of every module of a course that is about to be deleted.
     *
     * remove_course_contents(), which delete_course() calls, deletes the course_modules rows
     * itself and never fires course_module_deleted, so course_module_deleted() does not run for
     * them. This hook is dispatched before that, while the course's modules still exist, so the
     * delete can be limited to this course's rows instead of scanning both tables.
     *
     * Not covered: a restore that deletes the existing contents of the target course also calls
     * remove_course_contents() but dispatches no hook, so those modules' rows stay behind.
     *
     * @param \core_course\hook\before_course_deleted $hook The hook instance.
     * @throws \dml_exception
     */
    public static function before_course_deleted(\core_course\hook\before_course_deleted $hook): void {
        global $DB;

        $where = 'cmid IN (SELECT cm.id FROM {course_modules} cm WHERE cm.course = :courseid)';
        $params = ['courseid' => (int)$hook->course->id];

        $DB->delete_records_select('local_resourcestats_user_views', $where, $params);
        $DB->delete_records_select('local_resourcestats_views', $where, $params);
    }
}
