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
 * Controller for the view_stats page.
 *
 * @package    local_resourcestats
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_resourcestats\view_stats;

use context_course;
use context_module;
use local_resourcestats\local\completion_stats;
use local_resourcestats\local\group_visibility;
use local_resourcestats\local\row_sorter;
use local_resourcestats\local\students;
use local_resourcestats\local\text;
use moodle_url;

/**
 * Controller for the module statistics page.
 *
 * @package local_resourcestats
 */
class controller {
    /** @var int Rows per page for the student list. */
    private const PERPAGE = 50;

    /** @var string[] Allowed values for the sort URL parameter. */
    private const SORT_ALLOWLIST = ['fullname', 'viewcount', 'firstviewtime', 'lastviewtime', 'completed', 'passed'];

    /** @var array<string,string> Maps sort param to the row key used for comparison. */
    private const SORT_MAP = [
        'fullname'      => 'fullname',
        'viewcount'     => 'viewcount',
        'firstviewtime' => '_firstviewts',
        'lastviewtime'  => '_lastviewts',
        'completed'     => 'completed',
        'passed'        => 'passed',
    ];

    /** @var \cm_info The course module info object. */
    private \cm_info $cm;

    /** @var context_module The module context. */
    private context_module $context;

    /** @var string Active sort column. */
    private string $sort;

    /** @var string Sort direction: 'asc' or 'desc'. */
    private string $dir;

    /** @var int Current page (0-based). */
    private int $page;

    /**
     * Constructor.
     *
     * @param \cm_info       $cm      The course module.
     * @param context_module $context The module context.
     * @param string         $sort    Sort column name (validated against allowlist).
     * @param string         $dir     Sort direction: 'asc' or 'desc'.
     * @param int            $page    Current page (0-based).
     */
    public function __construct(
        \cm_info $cm,
        context_module $context,
        string $sort = 'viewcount',
        string $dir = 'desc',
        int $page = 0
    ) {
        $this->cm      = $cm;
        $this->context = $context;
        $this->sort    = in_array($sort, self::SORT_ALLOWLIST, true) ? $sort : 'viewcount';
        $this->dir     = $dir === 'asc' ? 'asc' : 'desc';
        $this->page    = max(0, $page);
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
     * Builds the list of student rows, sorted according to constructor params.
     *
     * Students with no access appear with viewcount = 0. Only students as local\\students
     * defines them are listed, the same population observer.php records.
     *
     * View records for users no longer enrolled (e.g. soft-deleted accounts) are
     * returned as orphan totals so the caller can include them in the deleted row.
     * Students outside the caller's visible groups (separate groups mode without
     * moodle/site:accessallgroups) are excluded entirely, not counted as orphans, and so
     * are rows of users still enrolled without being students (a non-editing teacher's
     * views recorded before the plugin counted students only).
     *
     * @return array Three-element array [$rows, $orphanviews, $orphancount]:
     *               $rows is the indexed array of active student rows; $orphanviews
     *               and $orphancount accumulate views from soft-deleted/unenrolled users.
     * @throws \dml_exception
     * @throws \coding_exception
     */
    private function build_student_rows(): array {
        global $DB;

        $coursecontext = context_course::instance($this->cm->course);

        // Null when the caller sees every group, otherwise their own group IDs (none at all for
        // a caller in no group, who sees no student).
        $restriction = group_visibility::get_activity_group_restriction($this->cm, $this->context);
        $groupids = $restriction ?? 0;

        $studentids = $restriction === []
            ? []
            : students::get_all($coursecontext, students::NAME_FIELDS, $groupids, 'u.lastname ASC, u.firstname ASC');

        // Only the rows that are shown are read: those of the visible students, and those of
        // users no longer enrolled, which make up the deleted row. Another group's students and
        // enrolled users who are not students stay in the database.
        [$enrolledsql, $enrolledparams] = get_enrolled_sql($coursecontext);
        $where = "uv.userid NOT IN ($enrolledsql)";
        $params = ['cmid' => (int)$this->cm->id] + $enrolledparams;
        if ($restriction !== []) {
            [$studentsql, $studentparams] = students::get_sql($coursecontext, $groupids);
            $where = "(uv.userid IN ($studentsql) OR $where)";
            $params += $studentparams;
        }
        $viewrows = $DB->get_records_sql(
            "SELECT uv.id, uv.userid, uv.viewcount, uv.firstviewtime, uv.lastviewtime
               FROM {local_resourcestats_user_views} uv
              WHERE uv.cmid = :cmid AND $where",
            $params
        );

        $viewsbyuser = [];
        $orphanviews = 0;
        $orphancount = 0;
        foreach ($viewrows as $vrow) {
            if (isset($studentids[$vrow->userid])) {
                $viewsbyuser[$vrow->userid] = $vrow;
            } else {
                // Genuinely unenrolled/deleted, not merely outside the caller's visible groups.
                $orphanviews += (int)$vrow->viewcount;
                $orphancount++;
            }
        }

        // Read for the listed students only, like the view rows above. With none listed nothing
        // is read: an empty group list would mean no group restriction to the queries.
        $completionenabled = completion_stats::is_enabled($this->cm);
        $completionstates = [];
        $trackedusers = [];
        if ($completionenabled && $studentids) {
            $cmid = (int)$this->cm->id;
            $completionstates = completion_stats::get_user_states([$cmid], $coursecontext, $groupids)[$cmid] ?? [];
            $trackedusers = completion_stats::get_tracked_userids($coursecontext, $groupids);
        }

        $rows = [];
        foreach ($studentids as $userid => $user) {
            $vrow = $viewsbyuser[$userid] ?? null;
            [$completed, $passed] = $completionenabled
                ? completion_stats::describe_cells(
                    $this->cm,
                    $completionstates[$userid] ?? null,
                    isset($trackedusers[$userid])
                )
                : ['', ''];
            $rows[] = [
                'fullname'      => fullname($user),
                'viewcount'     => $vrow ? (int)$vrow->viewcount : 0,
                'firstviewtime' => ($vrow && $vrow->firstviewtime) ? userdate($vrow->firstviewtime) : '',
                'lastviewtime'  => ($vrow && $vrow->lastviewtime) ? userdate($vrow->lastviewtime) : '',
                'neveraccessed' => ($vrow === null),
                'hascompletion' => $completionenabled,
                'completed'     => $completed,
                'passed'        => $passed,
                '_firstviewts'  => $vrow ? (int)$vrow->firstviewtime : 0,
                '_lastviewts'   => $vrow ? (int)$vrow->lastviewtime : 0,
            ];
        }

        $rows = row_sorter::sort($rows, self::SORT_MAP[$this->sort] ?? 'viewcount', $this->dir === 'asc');

        return [$rows, $orphanviews, $orphancount];
    }

    /**
     * Returns the template context array for the stats page.
     *
     * The GDPR-erased contribution accumulated in local_resourcestats_views
     * (deletedviews/deletedcount) is course-wide by construction: once a student's row is
     * erased it can no longer be attributed to any group. A caller restricted to specific
     * groups therefore must not see it at all — only the still-genuinely-orphaned totals
     * from build_student_rows() (unenrolled/soft-deleted accounts, which are never counted
     * as belonging to any group in the first place) are shown in that case.
     *
     * @return array Context array ready for render_from_template.
     * @throws \dml_exception
     * @throws \coding_exception
     */
    public function get_template_context(): array {
        global $DB, $OUTPUT;

        [$allrows, $orphanviews, $orphancount] = $this->build_student_rows();

        $restricted = group_visibility::get_activity_group_restriction($this->cm, $this->context) !== null;

        if ($restricted) {
            $gdprdeletedviews = $orphanviews;
            $gdprdeletedcount = $orphancount;
        } else {
            $aggregate        = $DB->get_record('local_resourcestats_views', ['cmid' => $this->cm->id]);
            $gdprdeletedviews = ($aggregate ? (int)$aggregate->deletedviews : 0) + $orphanviews;
            $gdprdeletedcount = ($aggregate ? (int)$aggregate->deletedcount : 0) + $orphancount;
        }

        $totalviews  = $gdprdeletedviews;
        $uniquecount = $gdprdeletedcount;
        foreach ($allrows as $s) {
            $totalviews += $s['viewcount'];
            if (!$s['neveraccessed']) {
                $uniquecount++;
            }
        }

        $deletedrow = null;
        if ($gdprdeletedcount > 0) {
            $deletedrow = [
                'label'     => get_string('deleted_students', 'local_resourcestats', $gdprdeletedcount),
                'viewcount' => $gdprdeletedviews,
            ];
        }

        $total    = count($allrows);
        $students = array_slice($allrows, $this->page * self::PERPAGE, self::PERPAGE);

        $paginationhtml = '';
        if ($total > self::PERPAGE) {
            $pagingurl = new moodle_url($this->get_page_url(), ['sort' => $this->sort, 'dir' => $this->dir]);
            $paginationhtml = $OUTPUT->render(new \paging_bar($total, $this->page, self::PERPAGE, $pagingurl));
        }

        $exporturlcsv   = new moodle_url('/local/resourcestats/export.php', ['id' => $this->cm->id, 'format' => 'csv']);
        $exporturlexcel = new moodle_url('/local/resourcestats/export.php', ['id' => $this->cm->id, 'format' => 'excel']);

        $headers = [
            'fullname'      => $this->sort_header('fullname', get_string('col_student', 'local_resourcestats')),
            'viewcount'     => $this->sort_header('viewcount', get_string('col_accesses', 'local_resourcestats')),
            'firstviewtime' => $this->sort_header('firstviewtime', get_string('col_firstaccess', 'local_resourcestats')),
            'lastviewtime'  => $this->sort_header('lastviewtime', get_string('col_lastaccess', 'local_resourcestats')),
            'completed'     => $this->sort_header('completed', get_string('completion_state_completed', 'local_resourcestats')),
            'passed'        => $this->sort_header('passed', get_string('completion_state_passed', 'local_resourcestats')),
        ];

        return [
            'cmname'         => text::plain($this->cm->name, $this->context),
            'students'       => $students,
            'hascompletion'  => completion_stats::is_enabled($this->cm),
            'hasviews'       => !empty($allrows) || $gdprdeletedcount > 0,
            'totalviews'     => $totalviews,
            'uniqueviews'    => $uniquecount,
            'hasdeletedrow'  => $gdprdeletedcount > 0,
            'deletedrow'     => $deletedrow,
            'exporturlcsv'   => $exporturlcsv->out(false),
            'exporturlexcel' => $exporturlexcel->out(false),
            'headers'        => $headers,
            'paginationhtml' => $paginationhtml,
        ];
    }

    /**
     * Returns the data needed for a file download export (all rows, no pagination).
     *
     * @return array Three-element array: [filename, columns, datarows].
     * @throws \dml_exception
     * @throws \coding_exception
     */
    public function get_rows_for_export(): array {
        [$students] = $this->build_student_rows();

        $hascompletion = completion_stats::is_enabled($this->cm);

        $columns = [
            get_string('col_student', 'local_resourcestats'),
            get_string('col_accesses', 'local_resourcestats'),
            get_string('col_firstaccess', 'local_resourcestats'),
            get_string('col_lastaccess', 'local_resourcestats'),
        ];

        if ($hascompletion) {
            $columns[] = get_string('completion_state_completed', 'local_resourcestats');
            $columns[] = get_string('completion_state_passed', 'local_resourcestats');
        }

        $never = get_string('never', 'local_resourcestats');

        $rows = [];
        foreach ($students as $s) {
            $row = [
                $s['fullname'],
                $s['viewcount'],
                $s['firstviewtime'] ?: $never,
                $s['lastviewtime'] ?: $never,
            ];

            if ($hascompletion) {
                array_push($row, $s['completed'], $s['passed']);
            }

            $rows[] = $row;
        }

        $filename = 'resourcestats_' . clean_filename($this->cm->name) . '_' . date('Ymd');

        return [$filename, $columns, $rows];
    }

    /**
     * Returns the base page URL for this statistics view.
     *
     * @return moodle_url
     */
    public function get_page_url(): moodle_url {
        return new moodle_url('/local/resourcestats/view_stats.php', ['id' => $this->cm->id]);
    }
}
