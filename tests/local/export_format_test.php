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
 * PHPUnit tests for the export format allow-list.
 *
 * @package    local_resourcestats
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_resourcestats\local;

use advanced_testcase;

/**
 * Test cases for local_resourcestats\local\export_format.
 *
 * @package    local_resourcestats
 * @covers     \local_resourcestats\local\export_format
 */
final class export_format_test extends advanced_testcase {
    /**
     * The spreadsheet formats the pages link to are accepted.
     */
    public function test_linked_formats_are_accepted(): void {
        export_format::require_allowed('csv');
        export_format::require_allowed('excel');
        $this->assertSame(['csv', 'excel'], export_format::ALLOWED);
    }

    /**
     * Writers that print the cells as HTML are refused even though the site has them enabled:
     * the decoded activity name would become live markup, and TCPDF would fetch its image sources
     * from the server.
     */
    public function test_html_writers_are_refused(): void {
        $enabled = array_keys(\core_plugin_manager::instance()->get_enabled_plugins('dataformat'));
        $this->assertContains('pdf', $enabled);
        $this->assertContains('html', $enabled);

        foreach (['pdf', 'html', 'json', 'ods'] as $format) {
            try {
                export_format::require_allowed($format);
                $this->fail("The {$format} format was accepted.");
            } catch (\moodle_exception $e) {
                $this->assertSame('invalidformat', $e->errorcode);
            }
        }
    }
}
