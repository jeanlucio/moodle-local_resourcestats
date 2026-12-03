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
 * Export formats the plugin accepts.
 *
 * @package    local_resourcestats
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_resourcestats\local;

/**
 * The allow-list of \core\dataformat writers the export may use.
 *
 * The cells are plain text: activity names have their entities decoded, which is right for a
 * spreadsheet but turns into live markup in the writers that print HTML (html, pdf), and TCPDF
 * fetches image sources from the server. So only the spreadsheet formats the pages link to are
 * accepted, not every writer the site has enabled.
 */
final class export_format {
    /** @var string[] Dataformat plugin names the export accepts. */
    const ALLOWED = ['csv', 'excel'];

    /**
     * Throws unless the requested format is one the export accepts.
     *
     * @param string $format Dataformat plugin name, as requested.
     * @throws \moodle_exception When the format is not allowed.
     */
    public static function require_allowed(string $format): void {
        if (!in_array($format, self::ALLOWED, true)) {
            throw new \moodle_exception('invalidformat', 'local_resourcestats');
        }
    }
}
