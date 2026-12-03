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
 * Backup of the view statistics of each course module.
 *
 * @package    local_resourcestats
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Adds an activity's view statistics to its backup, only when user data is included.
 *
 * Both tables are made of students' views, the aggregate included (its totals and last viewer),
 * so they follow core's rule for user data such as activity completion: a backup made to reuse
 * the course without its users carries no statistics, and the copy starts from zero.
 *
 * @package    local_resourcestats
 */
class backup_local_resourcestats_plugin extends backup_local_plugin {
    /**
     * Returns the statistics sub-tree added inside the module's backup node.
     *
     * The cmid and courseid columns are left out: the restore takes them from the restored
     * module and course.
     *
     * @return backup_plugin_element
     */
    protected function define_module_plugin_structure(): backup_plugin_element {
        $plugin = $this->get_plugin_element();

        $wrapper = new backup_nested_element($this->get_recommended_name());
        $plugin->add_child($wrapper);

        $views = new backup_nested_element('views', ['id'], [
            'totalviews',
            'uniqueviews',
            'lastuserid',
            'lastviewtime',
            'deletedviews',
            'deletedcount',
        ]);
        $userviews = new backup_nested_element('userviews');
        $userview = new backup_nested_element('userview', ['id'], [
            'userid',
            'viewcount',
            'firstviewtime',
            'lastviewtime',
        ]);
        $wrapper->add_child($views);
        $wrapper->add_child($userviews);
        $userviews->add_child($userview);

        // Without user data the elements stay in the tree with no source, so no row is written.
        if ($this->get_setting_value('userinfo')) {
            $views->set_source_table('local_resourcestats_views', ['cmid' => backup::VAR_MODID]);
            $userview->set_source_table('local_resourcestats_user_views', ['cmid' => backup::VAR_MODID]);
        }

        $views->annotate_ids('user', 'lastuserid');
        $userview->annotate_ids('user', 'userid');

        return $plugin;
    }
}
