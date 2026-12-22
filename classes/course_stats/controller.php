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
 * Controller for the course statistics overview page.
 *
 * @package    local_resourcestats
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_resourcestats\course_stats;

use context_course;
use local_resourcestats\local\completion_stats;
use local_resourcestats\local\group_visibility;
use local_resourcestats\local\row_sorter;
use local_resourcestats\local\students;
use local_resourcestats\local\text;
use moodle_url;

/**
 * Controller for the course-level statistics page.
 *
 * @package local_resourcestats
 */
class controller {
    /** @var int Rows per page for the activity list. */
    private const PERPAGE = 50;

    /** @var string[] Allowed values for the sort URL parameter. */
    private const SORT_ALLOWLIST = [
        'activityname', 'modtype', 'section', 'totalviews', 'uniqueviews', 'engagementpct', 'lastviewtime',
        'completed', 'passed',
    ];

    /** @var int Activities whose view counts and completion states the export reads at a time. */
    private const EXPORT_BATCH = 50;

    /** @var array<string,string> Maps sort param to the row key used for comparison. */
    private const SORT_MAP = [
        'activityname'  => 'activityname',
        'modtype'       => 'modtype',
        'section'       => '_sectionnumber',
        'totalviews'    => 'totalviews',
        'uniqueviews'   => 'uniqueviews',
        'engagementpct' => 'engagementpct',
        'lastviewtime'  => '_lastviewts',
        // Activities without completion sort below zero rather than alongside the ones where
        // nobody completed anything: "does not apply" is not the same as "none yet".
        'completed'     => '_completedsort',
        'passed'        => '_passedsort',
    ];

    /** @var \stdClass The course record. */
    private \stdClass $course;

    /** @var context_course The course context. */
    private context_course $context;

    /** @var string Active sort column; empty string means natural course order. */
    private string $sort;

    /** @var string Sort direction: 'asc' or 'desc'. */
    private string $dir;

    /** @var int Current page (0-based). */
    private int $page;

    /**
     * Constructor.
     *
     * @param \stdClass      $course  The course record.
     * @param context_course $context The course context.
     * @param string         $sort    Sort column name (validated against allowlist).
     * @param string         $dir     Sort direction: 'asc' or 'desc'.
     * @param int            $page    Current page (0-based).
     */
    public function __construct(
        \stdClass $course,
        context_course $context,
        string $sort = 'activityname',
        string $dir = 'asc',
        int $page = 0
    ) {
        $this->course  = $course;
        $this->context = $context;
        $this->sort    = in_array($sort, self::SORT_ALLOWLIST, true) ? $sort : '';
        $this->dir     = $dir === 'desc' ? 'desc' : 'asc';
        $this->page    = max(0, $page);
    }

    /**
     * Returns every student of the course (see local\\students). Not scoped by group —
     * callers apply their own group scoping on top.
     *
     * @return \stdClass[] Indexed by userid.
     * @throws \coding_exception
     * @throws \dml_exception
     */
    private function get_all_students(): array {
        return students::get_all($this->context, students::NAME_FIELDS, 0, 'u.lastname ASC, u.firstname ASC');
    }

    /**
     * Returns the students visible to the caller at the course level: every enrolled
     * student, restricted by the course's own group mode (not by any individual
     * activity's override — see fetch_activity_rows() and get_rows_for_export() for that).
     *
     * @param \stdClass[] $allstudents Every enrolled student, from get_all_students().
     * @return \stdClass[] Indexed by userid.
     * @throws \coding_exception
     * @throws \dml_exception
     */
    private function get_students(array $allstudents): array {
        return group_visibility::restrict_students_by_course($allstudents, $this->course, $this->context);
    }

    /**
     * Returns the number of the caller's own group's students, among the given students,
     * regardless of the course's own group mode setting.
     *
     * Used as the engagement-percentage denominator for an activity that overrides the
     * course's group mode (e.g. course is "No groups" but the activity is "Separate
     * groups") — the course-wide $totalstudents denominator would not describe the
     * population that activity's row is actually scoped to.
     *
     * @param \stdClass[] $allstudents Every enrolled student, from get_all_students().
     * @return int|null Null when the caller holds moodle/site:accessallgroups (no such
     *                   activity can ever restrict them, so no fallback is needed).
     * @throws \coding_exception
     * @throws \dml_exception
     */
    private function count_my_group_students(array $allstudents): ?int {
        $mygroupids = group_visibility::get_my_group_restriction($this->course, $this->context);
        if ($mygroupids === null) {
            return null;
        }

        if (empty($mygroupids)) {
            return 0;
        }

        $visible = get_enrolled_users($this->context, '', $mygroupids, 'u.id');

        return count(array_intersect_key($allstudents, $visible));
    }

    /**
     * Returns per-activity stat rows: cmid, modtype, totalviews, uniqueviews, lastviewtime,
     * _denominator and _engagementviewers (the engagement percentage's denominator and
     * numerator for that row) and _coursewide (whether the row covers every student of the
     * course) and _groupids (the groups the row is restricted to, or null).
     *
     * Each activity's own effective group mode is checked independently
     * (group_visibility::get_activity_group_restriction()) rather than deciding once for
     * the whole course: a course can be "No groups" while one specific activity overrides
     * that to "Separate groups", and the two checks are not equivalent
     * (groups_get_course_groupmode() vs groups_get_activity_groupmode()). Activities are
     * therefore bucketed by their own restriction and fetched with one batched query per
     * bucket, not one query per activity.
     *
     * An activity whose own group mode does not restrict it reads the course-wide running
     * aggregate in local_resourcestats_views, which also preserves the contribution of
     * GDPR-erased students (their view counted at the time it happened, never later
     * decremented). Its denominator is every student of the course, not the course-level
     * visible subset: a course in separate groups that does not force its group mode can hold
     * an activity set to "No groups", whose aggregate counts students of every group, and
     * dividing that by the caller's own group alone could exceed 100%. Its numerator is not the
     * aggregate's uniqueviews either: that count never decreases, so it still includes students
     * who have since left the course or been erased. The engagement numerator counts only the
     * currently enrolled students with a row of their own, while the displayed unique count
     * keeps the historical aggregate.
     *
     * An activity restricted to specific groups recomputes from
     * local_resourcestats_user_views instead, scoped to the caller's own group members for
     * that activity — exactly the leak view_stats, export, and the course-view badges
     * already avoid — using that group's own student count as its denominator. The
     * GDPR-erased contribution is necessarily lost on this path, since an erased student's
     * row is gone and can no longer be attributed to any group.
     *
     * @param int[]       $cmids       Trackable course module IDs.
     * @param \stdClass[] $allstudents Every enrolled student, from get_all_students().
     * @return \stdClass[] Rows, in $cmids order.
     * @throws \dml_exception
     * @throws \coding_exception
     */
    private function fetch_activity_rows(array $cmids, array $allstudents): array {
        global $DB;

        $modinfo = get_fast_modinfo($this->course);
        $groupidscache = [];

        $unrestrictedcmids = [];
        $buckets = [];
        foreach ($cmids as $cmid) {
            $cm = $modinfo->get_cm($cmid);
            $restriction = group_visibility::get_activity_group_restriction($cm, $cm->context, $groupidscache);
            if ($restriction === null) {
                $unrestrictedcmids[] = $cmid;
                continue;
            }
            $bucketkey = implode(',', $restriction);
            $buckets[$bucketkey]['cmids'][] = $cmid;
            $buckets[$bucketkey]['groupids'] = $restriction;
        }

        $rowsbycmid = [];

        if (!empty($unrestrictedcmids)) {
            [$insql, $inparams] = $DB->get_in_or_equal($unrestrictedcmids, SQL_PARAMS_NAMED, 'cm');
            [$viewerinsql, $viewerinparams] = $DB->get_in_or_equal($unrestrictedcmids, SQL_PARAMS_NAMED, 'vcm');
            // Same population as get_all_students().
            [$studentsql, $studentparams] = students::get_sql($this->context);
            $sql = "SELECT cm.id AS cmid, m.name AS modtype,
                           COALESCE(v.totalviews, 0) AS totalviews,
                           COALESCE(v.uniqueviews, 0) AS uniqueviews,
                           v.lastviewtime,
                           COALESCE(ev.viewers, 0) AS enrolledviewers
                      FROM {course_modules} cm
                      JOIN {modules} m ON m.id = cm.module
                 LEFT JOIN {local_resourcestats_views} v ON v.cmid = cm.id
                 LEFT JOIN (
                               SELECT uv.cmid, COUNT(1) AS viewers
                                 FROM {local_resourcestats_user_views} uv
                                 JOIN ($studentsql) eu ON eu.id = uv.userid
                                WHERE uv.cmid $viewerinsql
                             GROUP BY uv.cmid
                           ) ev ON ev.cmid = cm.id
                     WHERE cm.id $insql";
            $params = array_merge($inparams, $viewerinparams, $studentparams);
            foreach ($DB->get_records_sql($sql, $params) as $row) {
                $row->_denominator = count($allstudents);
                $row->_engagementviewers = (int)$row->enrolledviewers;
                $row->_coursewide = true;
                $row->_groupids = null;
                $rowsbycmid[$row->cmid] = $row;
            }
        }

        foreach ($buckets as $bucket) {
            $bucketcmids = $bucket['cmids'];
            $groupids    = $bucket['groupids'];

            [$insql, $inparams] = $DB->get_in_or_equal($bucketcmids, SQL_PARAMS_NAMED, 'cm');

            $groupmemberids = [];
            if (!empty($groupids)) {
                $groupmembers   = students::get_all($this->context, 'u.id', $groupids);
                $groupmemberids = array_keys($groupmembers);
            }

            if (empty($groupmemberids)) {
                $sql = "SELECT cm.id AS cmid, m.name AS modtype,
                               0 AS totalviews, 0 AS uniqueviews, NULL AS lastviewtime
                          FROM {course_modules} cm
                          JOIN {modules} m ON m.id = cm.module
                         WHERE cm.id $insql";
                foreach ($DB->get_records_sql($sql, $inparams) as $row) {
                    $row->_denominator = 0;
                    $row->_engagementviewers = 0;
                    $row->_coursewide = false;
                    $row->_groupids = $groupids;
                    $rowsbycmid[$row->cmid] = $row;
                }
                continue;
            }

            $bucketdenominator = count(array_intersect_key($allstudents, array_flip($groupmemberids)));

            [$userinsql, $userinparams] = $DB->get_in_or_equal($groupmemberids, SQL_PARAMS_NAMED, 'u');
            $params = array_merge($inparams, $userinparams);

            $sql = "SELECT cm.id AS cmid, m.name AS modtype,
                           COALESCE(SUM(uv.viewcount), 0) AS totalviews,
                           COUNT(uv.userid) AS uniqueviews,
                           MAX(uv.lastviewtime) AS lastviewtime
                      FROM {course_modules} cm
                      JOIN {modules} m ON m.id = cm.module
                 LEFT JOIN {local_resourcestats_user_views} uv ON uv.cmid = cm.id AND uv.userid $userinsql
                     WHERE cm.id $insql
                  GROUP BY cm.id, m.name";
            foreach ($DB->get_records_sql($sql, $params) as $row) {
                $row->_denominator = $bucketdenominator;
                // Group members are students by construction, and an erased student's row is
                // gone, so the displayed unique count already is the students' one here.
                $row->_engagementviewers = (int)$row->uniqueviews;
                $row->_coursewide = false;
                $row->_groupids = $groupids;
                $rowsbycmid[$row->cmid] = $row;
            }
        }

        $rows = [];
        foreach ($cmids as $cmid) {
            if (isset($rowsbycmid[$cmid])) {
                $rows[] = $rowsbycmid[$cmid];
            }
        }

        return $rows;
    }

    /**
     * Returns the list of trackable course module IDs (excludes labels, subsections).
     *
     * Activities the caller cannot open are left out too: hidden or restricted ones without the
     * capability to see them, and those waiting to be deleted (recycle bin), which core marks
     * as not visible to anyone.
     *
     * @return int[]
     */
    private function get_trackable_cmids(): array {
        $modinfo  = get_fast_modinfo($this->course);
        $excluded = ['label', 'subsection'];
        $cmids    = [];
        foreach ($modinfo->get_cms() as $cm) {
            if ($cm->uservisible && !in_array($cm->modname, $excluded, true)) {
                $cmids[] = (int)$cm->id;
            }
        }
        return $cmids;
    }

    /**
     * Builds a sort-header context array for one column.
     *
     * @param string $colname URL sort-param value for this column.
     * @param string $label   Already-translated column label.
     * @return array Keys: url, label, icon_class.
     */
    private function sort_header(string $colname, string $label): array {
        $isactive = $this->sort === $colname;
        $nextdir  = ($isactive && $this->dir === 'asc') ? 'desc' : 'asc';
        if (!$isactive) {
            $iconclass = 'fa-sort text-muted';
        } else if ($this->dir === 'asc') {
            $iconclass = 'fa-sort-asc text-primary';
        } else {
            $iconclass = 'fa-sort-desc text-primary';
        }
        return [
            'url'        => (new moodle_url(
                $this->get_page_url(),
                ['sort' => $colname, 'dir' => $nextdir, 'page' => 0]
            ))->out(false),
            'label'      => $label,
            'icon_class' => $iconclass,
        ];
    }

    /**
     * Builds the sort-header context arrays for all activity columns.
     *
     * @return array Keyed by column name.
     * @throws \coding_exception
     */
    private function build_activity_headers(): array {
        return [
            'activityname'  => $this->sort_header('activityname', get_string('col_activity', 'local_resourcestats')),
            'modtype'       => $this->sort_header('modtype', get_string('col_type', 'local_resourcestats')),
            'section'       => $this->sort_header('section', get_string('col_section', 'local_resourcestats')),
            'totalviews'    => $this->sort_header('totalviews', get_string('col_accesses', 'local_resourcestats')),
            'uniqueviews'   => $this->sort_header('uniqueviews', get_string('col_unique_students', 'local_resourcestats')),
            'engagementpct' => $this->sort_header('engagementpct', get_string('col_engagement', 'local_resourcestats')),
            'lastviewtime'  => $this->sort_header('lastviewtime', get_string('col_lastaccess', 'local_resourcestats')),
            'completed'     => $this->sort_header('completed', get_string('col_completed', 'local_resourcestats')),
            'passed'        => $this->sort_header('passed', get_string('col_passed', 'local_resourcestats')),
        ];
    }

    /**
     * Returns the template context array for the course statistics page.
     *
     * Each row contains summary data for one course module. Rows with
     * zero unique views are highlighted as warnings.
     *
     * @return array
     * @throws \dml_exception
     * @throws \coding_exception
     */
    public function get_template_context(): array {
        global $CFG, $OUTPUT;
        require_once($CFG->dirroot . '/course/lib.php');

        $allstudents      = $this->get_all_students();
        $students         = $this->get_students($allstudents);
        $totalstudents    = count($students);
        $grouptotalcount  = $this->count_my_group_students($allstudents);
        $showgrouptotal   = $grouptotalcount !== null && $grouptotalcount !== $totalstudents;
        $cmids            = $this->get_trackable_cmids();

        $statsurl = new moodle_url('/local/resourcestats/course_stats.php', ['courseid' => $this->course->id]);
        $prefsurl = new moodle_url('/local/resourcestats/preferences.php', ['returnurl' => $statsurl->out(false)]);

        if (empty($cmids)) {
            return [
                'coursename'         => text::plain($this->course->fullname, $this->context),
                'activities'         => [],
                'hasactivities'      => false,
                'totalstudents'      => $totalstudents,
                'showgrouptotal'     => $showgrouptotal,
                'grouptotalstudents' => $grouptotalcount ?? 0,
                'exporturlcsv'       => '',
                'exporturlexcel'     => '',
                'prefsurl'           => $prefsurl->out(false),
                'headers'            => $this->build_activity_headers(),
                'paginationhtml'     => '',
            ];
        }

        $rows    = $this->fetch_activity_rows($cmids, $allstudents);
        $modinfo = get_fast_modinfo($this->course);

        // The footer counts the population the percentages in the table are measured against.
        // Once any row covers the whole course, that is every student of the course, with the
        // caller's own group shown as part of it.
        $footertotal = $totalstudents;
        foreach ($rows as $row) {
            if ($row->_coursewide) {
                $footertotal = count($allstudents);
                break;
            }
        }
        $showgrouptotal = $grouptotalcount !== null && $grouptotalcount !== $footertotal;

        $cms = [];
        foreach ($cmids as $cmid) {
            $cms[(int)$cmid] = $modinfo->get_cm($cmid);
        }
        $completioncache = [];
        $completion = completion_stats::get_stats_for_modules($this->context, $cms, $completioncache);

        $sectionnames = [];
        foreach ($modinfo->get_section_info_all() as $sinfo) {
            $sectionnames[$sinfo->section] = text::from_html(get_section_name($this->course, $sinfo));
        }

        $activities = [];
        foreach ($rows as $row) {
            $cm            = $modinfo->get_cm($row->cmid);
            $denominator   = $row->_denominator;
            $engagementpct = $denominator > 0 ? round($row->_engagementviewers / $denominator * 100) : 0;
            $detailurl     = new moodle_url('/local/resourcestats/view_stats.php', ['id' => $row->cmid]);
            $sectionnum    = $cm->sectionnum;
            $sectionname   = $sectionnames[$sectionnum] ?? get_string('section') . ' ' . $sectionnum;

            $activities[] = [
                'cmid'           => (int)$row->cmid,
                'activityname'   => text::plain($cm->name, $this->context),
                'modtype'        => (string)$cm->get_module_type_name(),
                'section'        => $sectionname,
                '_sectionnumber' => $sectionnum,
                'totalviews'     => (int)$row->totalviews,
                'uniqueviews'    => (int)$row->uniqueviews,
                'engagementpct'  => $engagementpct,
                '_engagementbase' => (int)$denominator,
                '_groupids'      => $row->_groupids,
                'lastviewtime'   => $row->lastviewtime ? userdate($row->lastviewtime) : '',
                '_lastviewts'    => (int)($row->lastviewtime ?? 0),
                'detailurl'      => $detailurl->out(false),
                'unviewed'       => ((int)$row->uniqueviews === 0),
                'hascompletion'  => isset($completion[(int)$row->cmid]),
                'completed'      => $completion[(int)$row->cmid]->completed ?? 0,
                'passed'         => $completion[(int)$row->cmid]->passed ?? 0,
                'trackedtotal'   => $completion[(int)$row->cmid]->total ?? 0,
                'haspass'        => $completion[(int)$row->cmid]->haspass ?? false,
                '_completedsort' => isset($completion[(int)$row->cmid]) ? $completion[(int)$row->cmid]->completed : -1,
                '_passedsort'    => ($completion[(int)$row->cmid]->haspass ?? false)
                    ? $completion[(int)$row->cmid]->passed
                    : -1,
            ];
        }

        $activities = row_sorter::sort($activities, self::SORT_MAP[$this->sort] ?? 'activityname', $this->dir === 'asc');

        $total    = count($activities);
        $paged    = array_slice($activities, $this->page * self::PERPAGE, self::PERPAGE);

        $paginationhtml = '';
        if ($total > self::PERPAGE) {
            $pagingurl = new moodle_url($this->get_page_url(), ['sort' => $this->sort, 'dir' => $this->dir]);
            $paginationhtml = $OUTPUT->render(new \paging_bar($total, $this->page, self::PERPAGE, $pagingurl));
        }

        $exporturlcsv   = new moodle_url(
            '/local/resourcestats/export.php',
            ['courseid' => $this->course->id, 'format' => 'csv']
        );
        $exporturlexcel = new moodle_url(
            '/local/resourcestats/export.php',
            ['courseid' => $this->course->id, 'format' => 'excel']
        );

        $insightengine = new insights($activities, $totalstudents, array_keys($students));
        $alerts        = $insightengine->get_alerts();

        return [
            'coursename'         => text::plain($this->course->fullname, $this->context),
            'activities'         => $paged,
            'hasactivities'      => !empty($activities),
            'totalstudents'      => $footertotal,
            'showgrouptotal'     => $showgrouptotal,
            'grouptotalstudents' => $grouptotalcount ?? 0,
            'exporturlcsv'       => $exporturlcsv->out(false),
            'exporturlexcel'     => $exporturlexcel->out(false),
            'prefsurl'           => $prefsurl->out(false),
            'headers'            => $this->build_activity_headers(),
            'paginationhtml'     => $paginationhtml,
            'alerts'             => $alerts,
            'hasalerts'          => !empty($alerts),
        ];
    }

    /**
     * Returns export data covering all students across all trackable activities.
     *
     * One row per (student, activity) combination. Students with no access have viewcount = 0.
     *
     * Each activity's own group mode decides its rows, as on the course page, the activity page
     * and its own export: an activity restricted to the caller's groups lists those groups'
     * students, and one that is not (set to "No groups" in a course in separate groups that
     * does not force it) lists every student of the course. The list therefore starts from all
     * students, not from those the caller sees at course level, which would drop the others
     * from such an activity.
     *
     * @return array Three-element array: [filename, columns, datarows]; datarows is iterable,
     *               produced one row at a time (see generate_export_rows()).
     * @throws \dml_exception
     * @throws \coding_exception
     */
    public function get_rows_for_export(): array {
        $students = $this->get_all_students();
        $cmids    = $this->get_trackable_cmids();

        $columns = [
            get_string('col_activity', 'local_resourcestats'),
            get_string('col_student', 'local_resourcestats'),
            get_string('col_accesses', 'local_resourcestats'),
            get_string('col_firstaccess', 'local_resourcestats'),
            get_string('col_lastaccess', 'local_resourcestats'),
            get_string('completion_state_completed', 'local_resourcestats'),
            get_string('completion_state_passed', 'local_resourcestats'),
        ];

        $filename = 'resourcestats_course_' . clean_filename($this->course->shortname) . '_' . date('Ymd');

        if (empty($cmids) || empty($students)) {
            return [$filename, $columns, []];
        }

        return [$filename, $columns, $this->generate_export_rows($cmids, $students)];
    }

    /**
     * Yields the export rows of get_rows_for_export(), one at a time.
     *
     * The export has one row per student per activity, so a large course reaches hundreds of
     * thousands of rows. \core\dataformat::download_data() accepts any iterable and writes each
     * row as it arrives, so the rows are never held in memory together.
     *
     * The view counts and completion states the rows need are read EXPORT_BATCH activities at a
     * time, so memory grows with the students times the batch, not times every activity. Within
     * a batch, activities sharing the same group restriction are read together and only for the
     * students that restriction lets the caller see, so another group's rows are never loaded.
     * The queries run per batch on purpose, trading a few queries for bounded memory.
     *
     * The body runs when download_data() starts iterating, after the response headers.
     *
     * @param int[] $cmids Trackable course module IDs, in course order.
     * @param \stdClass[] $students Every student of the course, by user ID.
     * @return \Generator Rows of seven cells, matching the columns of get_rows_for_export().
     * @throws \dml_exception
     * @throws \coding_exception
     */
    private function generate_export_rows(array $cmids, array $students): \Generator {
        $modinfo       = get_fast_modinfo($this->course);
        $never         = get_string('never', 'local_resourcestats');
        $groupidscache = [];
        $enrolledcache = [];
        $names         = array_map(fn(\stdClass $user): string => fullname($user), $students);
        $trackedusers  = completion_stats::get_tracked_userids($this->context);

        foreach (array_chunk($cmids, self::EXPORT_BATCH) as $batch) {
            // Null for an activity the caller sees whole; an empty list (a caller in no group of
            // a restricted activity) needs no read, since nobody is listed.
            $scopes = [];
            foreach ($batch as $cmid) {
                $cm = $modinfo->get_cm($cmid);
                $restriction = group_visibility::get_activity_group_restriction($cm, $cm->context, $groupidscache);
                if ($restriction !== []) {
                    $key = $restriction === null ? 'all' : implode(',', $restriction);
                    $scopes[$key]['groupids'] = $restriction ?? 0;
                    $scopes[$key]['cmids'][] = $cmid;
                }
            }

            $viewsindex = [];
            $completionstates = [];
            foreach ($scopes as $scope) {
                $viewsindex += $this->get_views_index($scope['cmids'], $scope['groupids']);
                $completionstates += completion_stats::get_user_states($scope['cmids'], $this->context, $scope['groupids']);
            }

            foreach ($batch as $cmid) {
                $cm            = $modinfo->get_cm($cmid);
                $activityname  = text::plain($cm->name, $this->context);
                $hascompletion = completion_stats::is_enabled($cm);

                $cmstudents = group_visibility::restrict_students_by_activity(
                    $students,
                    $cm,
                    $cm->context,
                    $this->context,
                    $groupidscache,
                    $enrolledcache
                );

                foreach (array_keys($cmstudents) as $userid) {
                    [$viewcount, $firstviewtime, $lastviewtime] = $viewsindex[$cmid][$userid] ?? [0, 0, 0];

                    $completioncells = ['', ''];
                    if ($hascompletion) {
                        $completioncells = completion_stats::describe_cells(
                            $cm,
                            $completionstates[$cmid][$userid] ?? null,
                            isset($trackedusers[$userid])
                        );
                    }

                    yield [
                        $activityname,
                        $names[$userid],
                        $viewcount,
                        $firstviewtime ? userdate($firstviewtime) : $never,
                        $lastviewtime ? userdate($lastviewtime) : $never,
                        ...$completioncells,
                    ];
                }
            }
        }
    }

    /**
     * Returns each student's view count, first view time and last view time on some activities.
     *
     * @param int[]     $cmids    Course module IDs.
     * @param int[]|int $groupids Group IDs to restrict the students to, or 0 for no restriction.
     * @return array Three-integer lists keyed by course module ID, then by user ID; a student
     *               who never opened the activity is absent.
     * @throws \dml_exception
     * @throws \coding_exception
     */
    private function get_views_index(array $cmids, int|array $groupids): array {
        global $DB;

        [$insql, $inparams] = $DB->get_in_or_equal($cmids, SQL_PARAMS_NAMED, 'cm');
        [$studentsql, $studentparams] = students::get_sql($this->context, $groupids);
        $viewrows = $DB->get_recordset_sql(
            "SELECT uv.id, uv.cmid, uv.userid, uv.viewcount, uv.firstviewtime, uv.lastviewtime
               FROM {local_resourcestats_user_views} uv
               JOIN ($studentsql) s ON s.id = uv.userid
              WHERE uv.cmid $insql",
            array_merge($studentparams, $inparams)
        );

        $viewsindex = [];
        foreach ($viewrows as $vrow) {
            $viewsindex[(int)$vrow->cmid][(int)$vrow->userid] = [
                (int)$vrow->viewcount,
                (int)$vrow->firstviewtime,
                (int)$vrow->lastviewtime,
            ];
        }
        $viewrows->close();

        return $viewsindex;
    }

    /**
     * Returns the base page URL for the course statistics view.
     *
     * @return moodle_url
     */
    public function get_page_url(): moodle_url {
        return new moodle_url('/local/resourcestats/course_stats.php', ['courseid' => $this->course->id]);
    }
}
