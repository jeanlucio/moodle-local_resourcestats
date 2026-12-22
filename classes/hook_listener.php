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
 * Hook listener for injecting course badges via AMD.
 *
 * @package    local_resourcestats
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_resourcestats;

use cm_info;
use context_course;
use core\hook\output\before_standard_footer_html_generation;
use local_resourcestats\local\completion_stats;
use local_resourcestats\local\group_visibility;
use local_resourcestats\local\students;

/**
 * Hook listener class.
 *
 * @package local_resourcestats
 */
class hook_listener {
    /** @var string User preference key for showing the total-accesses badge. */
    const PREF_SHOW_TOTAL = 'local_resourcestats_show_total';

    /** @var string User preference key for showing the unique-students badge. */
    const PREF_SHOW_UNIQUE = 'local_resourcestats_show_unique';

    /** @var string User preference key for showing the last-user badge. */
    const PREF_SHOW_LASTUSER = 'local_resourcestats_show_lastuser';

    /** @var string User preference key for showing the completion badge. */
    const PREF_SHOW_COMPLETED = 'local_resourcestats_show_completed';

    /** @var string User preference key for showing the pass badge. */
    const PREF_SHOW_PASSED = 'local_resourcestats_show_passed';

    /** @var string ID of the hidden element carrying the badge payload for the AMD module. */
    const DATA_ELEMENT_ID = 'local-resourcestats-badge-data';

    /**
     * Returns whether the total-accesses badge should be shown for the current user.
     *
     * Falls back to the admin-configured site default, then to true if unset.
     *
     * @return bool
     */
    public static function get_pref_show_total(): bool {
        $cfgdefault = get_config('local_resourcestats', 'default_show_total');
        $default = ($cfgdefault !== false) ? $cfgdefault : '0';
        return (bool) get_user_preferences(self::PREF_SHOW_TOTAL, $default);
    }

    /**
     * Returns whether the unique-students badge should be shown for the current user.
     *
     * Falls back to the admin-configured site default, then to false if unset.
     *
     * @return bool
     */
    public static function get_pref_show_unique(): bool {
        $cfgdefault = get_config('local_resourcestats', 'default_show_unique');
        $default = ($cfgdefault !== false) ? $cfgdefault : '0';
        return (bool) get_user_preferences(self::PREF_SHOW_UNIQUE, $default);
    }

    /**
     * Returns whether the last-user badge should be shown for the current user.
     *
     * Falls back to the admin-configured site default, then to false if unset.
     *
     * @return bool
     */
    public static function get_pref_show_lastuser(): bool {
        $cfgdefault = get_config('local_resourcestats', 'default_show_lastuser');
        $default = ($cfgdefault !== false) ? $cfgdefault : '0';
        return (bool) get_user_preferences(self::PREF_SHOW_LASTUSER, $default);
    }

    /**
     * Returns whether the completion badge should be shown for the current user.
     *
     * Falls back to the admin-configured site default, then to false if unset.
     *
     * @return bool
     */
    public static function get_pref_show_completed(): bool {
        $cfgdefault = get_config('local_resourcestats', 'default_show_completed');
        $default = ($cfgdefault !== false) ? $cfgdefault : '0';
        return (bool) get_user_preferences(self::PREF_SHOW_COMPLETED, $default);
    }

    /**
     * Returns whether the pass badge should be shown for the current user.
     *
     * Falls back to the admin-configured site default, then to false if unset.
     *
     * @return bool
     */
    public static function get_pref_show_passed(): bool {
        $cfgdefault = get_config('local_resourcestats', 'default_show_passed');
        $default = ($cfgdefault !== false) ? $cfgdefault : '0';
        return (bool) get_user_preferences(self::PREF_SHOW_PASSED, $default);
    }

    /**
     * Injects course statistics badges by queuing an AMD module call.
     *
     * Reads the teacher's display preferences and exits immediately when every badge is
     * disabled. The two families of data are then loaded independently: the view statistics
     * only when a view badge is on, the completion statistics only when a completion badge
     * is on, so enabling one family never pays for the queries of the other.
     *
     * The payload is passed through a hidden element's data attribute rather than as
     * arguments to js_call_amd(), because it grows with the number of activities in the
     * course and would eventually cross the argument size limit.
     *
     * @param before_standard_footer_html_generation $hook The hook instance.
     * @throws \dml_exception
     * @throws \coding_exception
     */
    public static function inject_course_badges(before_standard_footer_html_generation $hook): void {
        global $PAGE, $USER;

        if (!str_starts_with($PAGE->pagetype, 'course-view-')) {
            return;
        }

        $course = $PAGE->course;
        if (!$course || $course->id <= 1) {
            return;
        }

        $coursecontext = context_course::instance($course->id, IGNORE_MISSING);
        if (!$coursecontext) {
            return;
        }

        if (!has_capability('local/resourcestats:view', $coursecontext, $USER->id)) {
            return;
        }

        $show = [
            'total'     => self::get_pref_show_total(),
            'unique'    => self::get_pref_show_unique(),
            'lastuser'  => self::get_pref_show_lastuser(),
            'completed' => self::get_pref_show_completed(),
            'passed'    => self::get_pref_show_passed(),
        ];

        if (!in_array(true, $show, true)) {
            return;
        }

        $modinfo = get_fast_modinfo($course);
        $cmsbyid = [];
        $cmids = [];
        $excludedcmids = [];
        $inlinemodules = ['label', 'subsection'];
        foreach ($modinfo->get_cms() as $cm) {
            // Labels and subsections never fire course_module_viewed. An activity the caller cannot
            // open (hidden, restricted or being deleted) gets no badge either.
            if (!$cm->uservisible || in_array($cm->modname, $inlinemodules, true)) {
                $excludedcmids[] = (int)$cm->id;
            } else {
                $cmids[] = (int)$cm->id;
                $cmsbyid[(int)$cm->id] = $cm;
            }
        }

        if (empty($cmids)) {
            return;
        }

        $groupidscache = [];
        $statsmap = [];

        if ($show['total'] || $show['unique'] || $show['lastuser']) {
            $statsmap = self::build_view_stats($cmids, $cmsbyid, $coursecontext, $groupidscache);
        }

        if ($show['completed'] || $show['passed']) {
            self::merge_completion_stats($statsmap, $cmsbyid, $coursecontext, $groupidscache);
        }

        $payload = [
            'stats'    => (object)$statsmap,
            'excluded' => $excludedcmids,
            'show'     => $show,
        ];

        $hook->add_html(\html_writer::tag('div', '', [
            'id'           => self::DATA_ELEMENT_ID,
            'hidden'       => true,
            'data-payload' => json_encode($payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT),
        ]));

        $PAGE->requires->js_call_amd('local_resourcestats/course_badges', 'init');
    }

    /**
     * Builds the view statistics for every trackable course module on the page.
     *
     * @param int[]          $cmids         Trackable course module IDs.
     * @param cm_info[]      $cmsbyid       The same modules, indexed by course module ID.
     * @param context_course $coursecontext The course context.
     * @param array          $groupidscache Memoisation cache for the group restriction lookup,
     *                                      passed by reference and shared with the completion pass.
     * @return array Stat objects indexed by course module ID.
     * @throws \coding_exception
     * @throws \dml_exception
     */
    private static function build_view_stats(
        array $cmids,
        array $cmsbyid,
        context_course $coursecontext,
        array &$groupidscache
    ): array {
        global $DB;

        [$insql, $inparams] = $DB->get_in_or_equal($cmids, SQL_PARAMS_NAMED, 'cm');

        $sql = "SELECT v.cmid, v.totalviews, v.uniqueviews, v.lastviewtime, v.lastuserid,
                       u.firstname, u.lastname,
                       u.firstnamephonetic, u.lastnamephonetic,
                       u.middlename, u.alternatename
                  FROM {local_resourcestats_views} v
             LEFT JOIN {user} u ON u.id = v.lastuserid AND u.deleted = 0
                 WHERE v.cmid $insql";

        $rows = $DB->get_records_sql($sql, $inparams);

        $restrictions = [];
        foreach ($rows as $row) {
            $cmid = (int)$row->cmid;
            $cm = $cmsbyid[$cmid] ?? null;
            $restrictions[$cmid] = $cm
                ? group_visibility::get_activity_group_restriction($cm, $cm->context, $groupidscache)
                : null;
        }

        $groupstats = self::get_group_stats($restrictions, $coursecontext);

        $statsmap = [];
        foreach ($rows as $row) {
            $cmid = (int)$row->cmid;

            if ($restrictions[$cmid] === null) {
                $statsmap[$cmid] = self::build_stat_from_aggregate($row);
            } else {
                // A restricted activity nobody in the caller's groups opened, or a caller in no
                // group at all, shows zero rather than the course-wide aggregate.
                $statsmap[$cmid] = $groupstats[$cmid] ?? (object)[
                    'totalviews'   => 0,
                    'uniqueviews'  => 0,
                    'lastusername' => '',
                ];
            }
        }

        return $statsmap;
    }

    /**
     * Computes the badge stats of the activities restricted to the caller's own groups.
     *
     * Recomputed from the per-student rows rather than the course-wide aggregate, so a
     * restricted caller never sees a total, count or name derived from a group they cannot
     * access. The sums are made in the database, limited to the students of those groups, so
     * the rows read grow with the caller's groups and not with the course. Activities sharing
     * the same groups are computed together, two queries per distinct set of groups.
     *
     * @param array          $restrictions  The caller's group IDs per course module ID, or null
     *                                      for an activity not restricted to groups.
     * @param context_course $coursecontext The course context.
     * @return array Stat objects (totalviews, uniqueviews, lastusername) indexed by course module
     *               ID, only for activities with at least one view from those groups.
     * @throws \coding_exception
     * @throws \dml_exception
     */
    private static function get_group_stats(array $restrictions, context_course $coursecontext): array {
        global $DB;

        $buckets = [];
        foreach ($restrictions as $cmid => $groupids) {
            if (!empty($groupids)) {
                $key = implode(',', $groupids);
                $buckets[$key]['groupids'] = $groupids;
                $buckets[$key]['cmids'][] = $cmid;
            }
        }

        $stats = [];
        foreach ($buckets as $bucket) {
            [$insql, $inparams] = $DB->get_in_or_equal($bucket['cmids'], SQL_PARAMS_NAMED, 'tcm');
            [$studentsql, $studentparams] = students::get_sql($coursecontext, $bucket['groupids']);
            $totals = $DB->get_records_sql(
                "SELECT uv.cmid, SUM(uv.viewcount) AS totalviews, COUNT(uv.userid) AS uniqueviews
                   FROM {local_resourcestats_user_views} uv
                   JOIN ($studentsql) s ON s.id = uv.userid
                  WHERE uv.cmid $insql
               GROUP BY uv.cmid",
                array_merge($inparams, $studentparams)
            );
            foreach ($totals as $cmid => $total) {
                $stats[$cmid] = (object)[
                    'totalviews'   => (int)$total->totalviews,
                    'uniqueviews'  => (int)$total->uniqueviews,
                    'lastusername' => '',
                ];
            }

            foreach (self::get_last_viewers($bucket['cmids'], $bucket['groupids'], $coursecontext) as $cmid => $user) {
                if (isset($stats[$cmid])) {
                    $stats[$cmid]->lastusername = fullname($user);
                }
            }
        }

        return $stats;
    }

    /**
     * Returns the last viewer of each activity among the students of the given groups.
     *
     * The last viewer is the student whose own last view is the latest; on a tie, the one with
     * the lowest row ID.
     *
     * @param int[]          $cmids         Course module IDs.
     * @param int[]          $groupids      Group IDs whose students count.
     * @param context_course $coursecontext The course context.
     * @return \stdClass[] User name fields for fullname(), indexed by course module ID.
     * @throws \coding_exception
     * @throws \dml_exception
     */
    private static function get_last_viewers(array $cmids, array $groupids, context_course $coursecontext): array {
        global $DB;

        // The student restriction applies to the latest time and to the row holding it, so the
        // SQL appears twice, each copy with its own parameters.
        [$insql, $inparams] = $DB->get_in_or_equal($cmids, SQL_PARAMS_NAMED, 'lcm');
        [$maxinsql, $maxinparams] = $DB->get_in_or_equal($cmids, SQL_PARAMS_NAMED, 'mcm');
        [$studentsql, $studentparams] = students::get_sql($coursecontext, $groupids);
        [$maxstudentsql, $maxstudentparams] = students::get_sql($coursecontext, $groupids);

        $rows = $DB->get_recordset_sql(
            "SELECT uv.id, uv.cmid, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic,
                    u.middlename, u.alternatename
               FROM {local_resourcestats_user_views} uv
               JOIN ($studentsql) s ON s.id = uv.userid
               JOIN {user} u ON u.id = uv.userid
               JOIN (SELECT muv.cmid, MAX(muv.lastviewtime) AS maxtime
                       FROM {local_resourcestats_user_views} muv
                       JOIN ($maxstudentsql) ms ON ms.id = muv.userid
                      WHERE muv.cmid $maxinsql
                   GROUP BY muv.cmid) latest ON latest.cmid = uv.cmid AND latest.maxtime = uv.lastviewtime
              WHERE uv.cmid $insql
           ORDER BY uv.cmid, uv.id",
            array_merge($studentparams, $maxstudentparams, $maxinparams, $inparams)
        );

        $users = [];
        foreach ($rows as $row) {
            $users[(int)$row->cmid] ??= $row;
        }
        $rows->close();

        return $users;
    }

    /**
     * Adds the completion counts to the stat objects, creating entries for activities that
     * have no view statistics of their own yet.
     *
     * Only activities with completion tracking enabled gain these fields, so the template can
     * tell "nobody completed it" apart from "completion does not apply here".
     *
     * @param array          $statsmap      Stat objects indexed by course module ID, by reference.
     * @param cm_info[]      $cmsbyid       Trackable modules, indexed by course module ID.
     * @param context_course $coursecontext The course context.
     * @param array          $groupidscache Memoisation cache for the group restriction lookup,
     *                                      passed by reference and shared with the view pass.
     * @throws \coding_exception
     * @throws \dml_exception
     */
    private static function merge_completion_stats(
        array &$statsmap,
        array $cmsbyid,
        context_course $coursecontext,
        array &$groupidscache
    ): void {
        $completion = completion_stats::get_stats_for_modules($coursecontext, $cmsbyid, $groupidscache);

        foreach ($completion as $cmid => $stat) {
            if (!isset($statsmap[$cmid])) {
                // No view row for this activity, either because nobody opened it or because
                // the view badges are switched off. Keep the shape uniform for the template.
                $statsmap[$cmid] = (object)[
                    'totalviews'   => 0,
                    'uniqueviews'  => 0,
                    'lastusername' => '',
                ];
            }

            $statsmap[$cmid]->completed = $stat->completed;
            $statsmap[$cmid]->passed = $stat->passed;
            $statsmap[$cmid]->trackedtotal = $stat->total;
            $statsmap[$cmid]->haspass = $stat->haspass;
        }
    }

    /**
     * Builds a badge stat object from the plugin's course-wide aggregate row.
     *
     * Used whenever the caller is not restricted to specific groups for this activity.
     *
     * @param \stdClass $row One row from local_resourcestats_views, left-joined with {user}.
     * @return \stdClass Object with totalviews, uniqueviews, lastusername.
     */
    private static function build_stat_from_aggregate(\stdClass $row): \stdClass {
        $stat = new \stdClass();
        $stat->totalviews = (int)$row->totalviews;
        $stat->uniqueviews = (int)$row->uniqueviews;
        $stat->lastusername = '';

        if (!empty($row->firstname) || !empty($row->lastname)) {
            $fakeuser = (object)[
                'firstname'         => $row->firstname ?? '',
                'lastname'          => $row->lastname ?? '',
                'firstnamephonetic' => $row->firstnamephonetic ?? '',
                'lastnamephonetic'  => $row->lastnamephonetic ?? '',
                'middlename'        => $row->middlename ?? '',
                'alternatename'     => $row->alternatename ?? '',
            ];
            $stat->lastusername = fullname($fakeuser);
        }

        return $stat;
    }
}
