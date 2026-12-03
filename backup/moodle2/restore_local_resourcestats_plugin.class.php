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
 * Restore of the view statistics of each course module.
 *
 * @package    local_resourcestats
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Restores an activity's view statistics, only when the restore includes user data.
 *
 * @package    local_resourcestats
 */
class restore_local_resourcestats_plugin extends restore_local_plugin {
    /**
     * Returns the XML paths to process, relative to the module node.
     *
     * A backup made with user data can still be restored without it; the statistics are
     * students' views, so they are skipped then, as core skips activity completion.
     *
     * @return restore_path_element[]
     */
    protected function define_module_plugin_structure(): array {
        if (!$this->get_setting_value('userinfo')) {
            return [];
        }

        return [
            new restore_path_element('local_resourcestats_views', $this->get_pathfor('/views')),
            new restore_path_element('local_resourcestats_userview', $this->get_pathfor('/userviews/userview')),
        ];
    }

    /**
     * Restores the module's aggregate row under the new course module and course.
     *
     * The view times are kept as they were, not shifted with the course dates: they record
     * when the views happened, like the restored completion and grade times.
     *
     * @param array $data Element data from the backup XML.
     * @throws \dml_exception
     */
    public function process_local_resourcestats_views(array $data): void {
        global $DB;

        $data = (object)$data;
        unset($data->id);
        $data->cmid = $this->task->get_moduleid();
        $data->courseid = $this->task->get_courseid();
        $data->lastuserid = empty($data->lastuserid) ? null : ($this->get_mappingid('user', $data->lastuserid) ?: null);

        $DB->insert_record('local_resourcestats_views', $data);
    }

    /**
     * Restores one student's row under the new course module and course.
     *
     * A row whose user was not restored cannot be attributed to anyone on this site: its views
     * move into the aggregate's deleted columns, the way an erased student's do, so the totals
     * still add up. The aggregate is restored first, being earlier in the XML.
     *
     * @param array $data Element data from the backup XML.
     * @throws \dml_exception
     */
    public function process_local_resourcestats_userview(array $data): void {
        global $DB;

        $data = (object)$data;
        $cmid = $this->task->get_moduleid();
        $userid = (int)$this->get_mappingid('user', $data->userid);

        if (!$userid) {
            $aggregate = $DB->get_record('local_resourcestats_views', ['cmid' => $cmid]);
            if ($aggregate) {
                $aggregate->deletedviews += (int)$data->viewcount;
                $aggregate->deletedcount++;
                $DB->update_record('local_resourcestats_views', $aggregate);
            }
            return;
        }

        unset($data->id);
        $data->cmid = $cmid;
        $data->courseid = $this->task->get_courseid();
        $data->userid = $userid;

        $DB->insert_record('local_resourcestats_user_views', $data);
    }
}
