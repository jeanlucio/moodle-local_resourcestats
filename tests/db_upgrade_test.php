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
 * PHPUnit tests for the local_resourcestats upgrade steps.
 *
 * @package    local_resourcestats
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_resourcestats;

use advanced_testcase;
use xmldb_field;
use xmldb_index;
use xmldb_key;
use xmldb_table;

/**
 * Test cases for xmldb_local_resourcestats_upgrade() and its frozen step functions.
 *
 * @package    local_resourcestats
 * @covers     ::xmldb_local_resourcestats_upgrade
 * @covers     ::local_resourcestats_upgrade_purge_orphaned_rows
 * @covers     ::local_resourcestats_upgrade_add_courseid
 */
final class db_upgrade_test extends advanced_testcase {
    #[\Override]
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();

        // The savepoint helper lives in upgradelib.php, only autoloaded by the real upgrade
        // runner — calling the upgrade function directly in a test needs it pulled in by hand.
        require_once($CFG->libdir . '/upgradelib.php');
        require_once(__DIR__ . '/../db/upgrade.php');
    }

    /**
     * Fails a test that leaves the plugin's tables different from install.xml.
     *
     * The tests rebuild older schemas with DDL, which the test reset does not undo on MySQL and
     * MariaDB; a table left behind would break every later test there and nowhere else.
     */
    #[\Override]
    protected function tearDown(): void {
        global $DB;

        // Read before the reset, which must run even when the check fails.
        $file = new \xmldb_file(__DIR__ . '/../db/install.xml');
        $file->loadXMLStructure();
        $differences = $DB->get_manager()->check_database_schema($file->getStructure(), ['extratables' => false]);

        parent::tearDown();
        $this->assertSame([], $differences);
    }

    /**
     * Lowers the plugin's own recorded version, exactly as it would be on a real site partway
     * through an upgrade, so the call below is a genuine step forward instead of a no-op
     * "downgrade" — upgrade_plugin_savepoint() refuses anything else.
     *
     * @param int $version Version to record as the plugin's current one.
     */
    private function set_current_version(int $version): void {
        set_config('version', $version, 'local_resourcestats');
    }

    /**
     * Returns the plugin's recorded version.
     *
     * @return string
     */
    private function get_current_version(): string {
        global $DB;

        return $DB->get_field('config_plugins', 'value', ['plugin' => 'local_resourcestats', 'name' => 'version']);
    }

    /**
     * Rebuilds the schema as it was before step 2026120302: no courseid column.
     *
     * DDL is not transactional on MySQL and MariaDB, so the test reset does not undo it there:
     * every test that calls this must leave each table it names as install.xml defines it.
     *
     * @param string[] $tablenames Tables to change, both by default.
     */
    private function drop_courseid(array $tablenames = ['local_resourcestats_user_views', 'local_resourcestats_views']): void {
        global $DB;

        $dbman = $DB->get_manager();
        foreach ($tablenames as $tablename) {
            $table = new xmldb_table($tablename);
            $dbman->drop_key($table, new xmldb_key('courseid', XMLDB_KEY_FOREIGN, ['courseid'], 'course', ['id']));
            $dbman->drop_field($table, new xmldb_field('courseid'));
        }
    }

    /**
     * Asserts that a table's courseid column is NOT NULL and indexed, as install.xml defines it.
     *
     * @param string $tablename Table name without prefix.
     */
    private function assert_courseid_column(string $tablename): void {
        global $DB;

        $this->assertTrue($DB->get_columns($tablename, false)['courseid']->not_null);
        $index = new xmldb_index('c', XMLDB_INDEX_NOTUNIQUE, ['courseid']);
        $this->assertTrue($DB->get_manager()->index_exists(new xmldb_table($tablename), $index));
    }

    /**
     * Inserts a statistics row for a cmid that does not exist in course_modules.
     *
     * @return int The orphaned cmid used.
     */
    private function insert_orphaned_row(): int {
        global $DB;

        $cmid = 999999;
        $DB->insert_record('local_resourcestats_views', (object) [
            'cmid' => $cmid, 'courseid' => 0, 'totalviews' => 3, 'uniqueviews' => 1,
            'lastuserid' => null, 'lastviewtime' => time(),
            'deletedviews' => 0, 'deletedcount' => 0,
        ]);

        return $cmid;
    }

    /**
     * The frozen purge deletes rows whose module no longer exists and keeps the others.
     */
    public function test_purge_orphaned_rows_keeps_existing_modules(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $DB->insert_record('local_resourcestats_views', (object) [
            'cmid' => $page->cmid, 'courseid' => $course->id, 'totalviews' => 1, 'uniqueviews' => 1,
            'lastuserid' => null, 'lastviewtime' => time(),
            'deletedviews' => 0, 'deletedcount' => 0,
        ]);
        $orphan = $this->insert_orphaned_row();

        local_resourcestats_upgrade_purge_orphaned_rows();

        $this->assertFalse($DB->record_exists('local_resourcestats_views', ['cmid' => $orphan]));
        $this->assertTrue($DB->record_exists('local_resourcestats_views', ['cmid' => $page->cmid]));
    }

    /**
     * Crossing the 2026090700 savepoint must purge orphaned rows and record the savepoint;
     * the later steps run on the way and leave the schema as install.xml defines it.
     */
    public function test_upgrade_crossing_the_savepoint_purges_orphans(): void {
        global $DB;

        $this->set_current_version(2026090699);
        $cmid = $this->insert_orphaned_row();

        $result = xmldb_local_resourcestats_upgrade(2026090699);

        $this->assertTrue($result);
        $this->assertFalse($DB->record_exists('local_resourcestats_views', ['cmid' => $cmid]));
        $this->assertEquals(2026120302, $this->get_current_version());
    }

    /**
     * An $oldversion already past every savepoint must be a no-op: no purge, and the
     * plugin's recorded version left exactly as it was.
     */
    public function test_upgrade_already_past_the_savepoints_is_a_noop(): void {
        global $DB;

        $before = $this->get_current_version();
        $cmid = $this->insert_orphaned_row();

        $result = xmldb_local_resourcestats_upgrade(2026120302);

        $this->assertTrue($result);
        $this->assertTrue($DB->record_exists('local_resourcestats_views', ['cmid' => $cmid]));
        $this->assertEquals($before, $this->get_current_version());
    }

    /**
     * The 2026120301 step, on the schema it was written for (userid nullable, no foreign keys):
     * removes a NULL userid row, keeps the others, makes userid NOT NULL and leaves an index
     * starting with userid and one on lastuserid, with the unique key back in place.
     */
    public function test_upgrade_indexes_userid_and_makes_it_not_null(): void {
        global $DB;

        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_resourcestats_user_views');
        $views = new xmldb_table('local_resourcestats_views');
        $unique = new xmldb_key('cmid_userid', XMLDB_KEY_UNIQUE, ['cmid', 'userid']);

        // Rebuild the 2026120300 schema.
        $this->drop_courseid();
        $dbman->drop_key($table, new xmldb_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']));
        $dbman->drop_key($views, new xmldb_key('lastuserid', XMLDB_KEY_FOREIGN, ['lastuserid'], 'user', ['id']));
        $dbman->drop_key($table, $unique);
        $dbman->change_field_notnull(
            $table,
            new xmldb_field('userid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'cmid')
        );
        $dbman->add_key($table, $unique);
        $this->assertFalse($dbman->index_exists($table, new xmldb_index('u', XMLDB_INDEX_NOTUNIQUE, ['userid'])));

        $user = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $now = time();
        $DB->insert_record('local_resourcestats_user_views', (object) [
            'cmid' => $page->cmid, 'userid' => null, 'viewcount' => 2, 'firstviewtime' => $now, 'lastviewtime' => $now,
        ]);
        $DB->insert_record('local_resourcestats_user_views', (object) [
            'cmid' => $page->cmid, 'userid' => $user->id, 'viewcount' => 1, 'firstviewtime' => $now, 'lastviewtime' => $now,
        ]);
        $this->set_current_version(2026120300);

        $this->assertTrue(xmldb_local_resourcestats_upgrade(2026120300));

        $this->assertSame(1, $DB->count_records('local_resourcestats_user_views'));
        $this->assertTrue($DB->record_exists('local_resourcestats_user_views', ['userid' => $user->id]));
        $this->assertTrue($DB->get_columns('local_resourcestats_user_views', false)['userid']->not_null);
        $this->assertTrue($dbman->index_exists($table, new xmldb_index('u', XMLDB_INDEX_NOTUNIQUE, ['userid'])));
        $this->assertTrue($dbman->index_exists($table, new xmldb_index('cu', XMLDB_INDEX_UNIQUE, ['cmid', 'userid'])));
        $this->assertTrue($dbman->index_exists($views, new xmldb_index('l', XMLDB_INDEX_NOTUNIQUE, ['lastuserid'])));
        $this->assertEquals(2026120302, $this->get_current_version());
    }

    /**
     * The 2026120302 step, on the schema it was written for: fills courseid in both tables from
     * course_modules, deletes the rows of modules that no longer exist (what a restore deleting
     * the course contents left behind), and leaves courseid NOT NULL and indexed.
     */
    public function test_upgrade_adds_courseid_and_drops_rows_without_a_module(): void {
        global $DB;

        $this->drop_courseid();
        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $user = $this->getDataGenerator()->create_user();
        $now = time();
        foreach ([(int)$page->cmid, 999999] as $cmid) {
            $DB->insert_record('local_resourcestats_user_views', (object) [
                'cmid' => $cmid, 'userid' => $user->id, 'viewcount' => 1, 'firstviewtime' => $now, 'lastviewtime' => $now,
            ]);
            $DB->insert_record('local_resourcestats_views', (object) [
                'cmid' => $cmid, 'totalviews' => 1, 'uniqueviews' => 1, 'lastuserid' => $user->id, 'lastviewtime' => $now,
            ]);
        }
        $this->set_current_version(2026120301);

        $this->assertTrue(xmldb_local_resourcestats_upgrade(2026120301));

        foreach (['local_resourcestats_user_views', 'local_resourcestats_views'] as $tablename) {
            $this->assert_courseid_column($tablename);
            $this->assertEquals([(int)$course->id], array_map('intval', $DB->get_fieldset($tablename, 'courseid')));
            $this->assertFalse($DB->record_exists($tablename, ['cmid' => 999999]));
        }
        $this->assertEquals(2026120302, $this->get_current_version());
    }

    /**
     * An interrupted 2026120302 step can run again: resumed after the column was added but
     * before it was filled, and then once more, it ends with the same rows and schema.
     */
    public function test_add_courseid_can_run_again(): void {
        global $DB;

        $this->drop_courseid(['local_resourcestats_user_views']);
        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $user = $this->getDataGenerator()->create_user();
        $DB->insert_record('local_resourcestats_user_views', (object) [
            'cmid' => $page->cmid, 'userid' => $user->id, 'viewcount' => 4, 'firstviewtime' => 1, 'lastviewtime' => 2,
        ]);
        $DB->get_manager()->add_field(
            new xmldb_table('local_resourcestats_user_views'),
            new xmldb_field('courseid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'cmid')
        );

        local_resourcestats_upgrade_add_courseid('local_resourcestats_user_views');
        $first = $DB->get_records('local_resourcestats_user_views');
        local_resourcestats_upgrade_add_courseid('local_resourcestats_user_views');

        $this->assertEquals($first, $DB->get_records('local_resourcestats_user_views'));
        $this->assertEquals($course->id, reset($first)->courseid);
        $this->assert_courseid_column('local_resourcestats_user_views');
    }
}
