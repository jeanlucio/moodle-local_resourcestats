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
 * PSR-14 Hooks registration for the plugin.
 *
 * @package    local_resourcestats
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$callbacks = [
    [
        'hook'      => \core\hook\output\before_standard_footer_html_generation::class,
        'callback'  => [\local_resourcestats\hook_listener::class, 'inject_course_badges'],
        'priority'  => 100,
    ],
    [
        'hook'      => \core_course\hook\before_course_deleted::class,
        'callback'  => [\local_resourcestats\observer::class, 'before_course_deleted'],
    ],
];
