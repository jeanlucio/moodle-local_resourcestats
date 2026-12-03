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
 * Upgrade script for local_resourcestats.
 *
 * @package    local_resourcestats
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */


/**
 * Upgrade function for local_resourcestats.
 *
 * @param int $oldversion Previous installed version.
 * @return bool
 */
function xmldb_local_resourcestats_upgrade(int $oldversion): bool {
    global $DB;

    $dbman = $DB->get_manager();

    if ($oldversion < 2026090700) {
        // Purge statistics rows orphaned by module/course deletions that predate the
        // course_module_deleted/course_deleted observers.
        local_resourcestats_upgrade_purge_orphaned_rows();

        upgrade_plugin_savepoint(true, 2026090700, 'local', 'resourcestats');
    }

    if ($oldversion < 2026120301) {
        // Index the per-student table by user, for the Privacy API's lookups by user, and make
        // userid NOT NULL: since v1.0.0 an erased student's row is deleted, never anonymised.
        $table = new xmldb_table('local_resourcestats_user_views');

        // A NULL userid can only be left from a pre-release build that anonymised rows.
        $DB->delete_records_select('local_resourcestats_user_views', 'userid IS NULL');

        // The column cannot change while an index on it exists, so the unique key is dropped
        // around the change. Skipped when the column already is NOT NULL (a site installed from
        // this install.xml, whose userid index would also block the change).
        if (!$DB->get_columns('local_resourcestats_user_views', false)['userid']->not_null) {
            $unique = new xmldb_key('cmid_userid', XMLDB_KEY_UNIQUE, ['cmid', 'userid']);
            $dbman->drop_key($table, $unique);
            $field = new xmldb_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null, 'cmid');
            $dbman->change_field_notnull($table, $field);
            $dbman->add_key($table, $unique);
        }

        // A foreign key creates its own index, unless one on the same fields already exists.
        $dbman->add_key($table, new xmldb_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']));

        $views = new xmldb_table('local_resourcestats_views');
        $dbman->add_key($views, new xmldb_key('lastuserid', XMLDB_KEY_FOREIGN, ['lastuserid'], 'user', ['id']));

        upgrade_plugin_savepoint(true, 2026120301, 'local', 'resourcestats');
    }

    return true;
}

// The functions below hold the data work of one upgrade step each, frozen as it was in that
// version. A step always runs with the newest code, so calling the plugin's own classes would
// let a later change alter what an old step does on a site that skips versions. Fix a frozen
// function only if it is wrong; new behaviour belongs in a new step.

/**
 * Deletes statistics rows whose course module no longer exists (step 2026090700).
 *
 * @throws \dml_exception
 */
function local_resourcestats_upgrade_purge_orphaned_rows(): void {
    global $DB;

    $orphansql = 'cmid NOT IN (SELECT cm.id FROM {course_modules} cm)';
    $DB->delete_records_select('local_resourcestats_user_views', $orphansql);
    $DB->delete_records_select('local_resourcestats_views', $orphansql);
}
