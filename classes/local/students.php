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
 * Who counts as a student in the statistics.
 *
 * @package    local_resourcestats
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_resourcestats\local;

use context_course;

/**
 * The single definition of the population the plugin tracks and reports on.
 *
 * A student is an enrolled user who holds moodle/course:isincompletionreports, the capability
 * core uses to decide whose progress its completion reports list (student archetype only). The
 * observer records only these users, and every page, badge and export counts only these users,
 * so the totals and the per-student lists describe the same people.
 *
 * Excluding "whoever can edit the course" instead would count non-editing teachers and users
 * reaching the course through guest access, and would tie who is counted to who can see the
 * report.
 */
final class students {
    /** @var string Capability that makes an enrolled user a student. */
    const CAPABILITY = 'moodle/course:isincompletionreports';

    /** @var string User fields fullname() needs, for lists that show the student's name. */
    const NAME_FIELDS = 'u.id, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic, '
        . 'u.middlename, u.alternatename';

    /**
     * Returns the course's students, enrolment active or not.
     *
     * @param context_course $context The course context.
     * @param string $fields User fields to fetch, prefixed with "u.".
     * @param int[]|int $groupids Group IDs to restrict to, or 0 for no restriction.
     * @param string $orderby SQL ORDER BY clause, or empty for none.
     * @return \stdClass[] Indexed by user ID.
     * @throws \coding_exception
     * @throws \dml_exception
     */
    public static function get_all(
        context_course $context,
        string $fields = 'u.id',
        int|array $groupids = 0,
        string $orderby = ''
    ): array {
        return get_enrolled_users($context, self::CAPABILITY, $groupids, $fields, $orderby);
    }

    /**
     * Returns the SQL selecting the IDs of the course's students, for a JOIN or an IN.
     *
     * Each call returns its own parameter names, so the SQL can appear more than once in a query.
     *
     * @param context_course $context The course context.
     * @param int[]|int $groupids Group IDs to restrict to, or 0 for no restriction.
     * @return array Two-element array: [sql, params].
     * @throws \coding_exception
     */
    public static function get_sql(context_course $context, int|array $groupids = 0): array {
        return get_enrolled_sql($context, self::CAPABILITY, $groupids);
    }

    /**
     * Returns whether one user is a student of the course.
     *
     * The capability is checked without the site administrator's implicit "can do anything",
     * which would make an administrator enrolled as a teacher count as a student; this matches
     * get_all(), whose role-based query never includes administrators either.
     *
     * @param context_course $context The course context.
     * @param int $userid The user ID.
     * @return bool
     * @throws \coding_exception
     */
    public static function is_student(context_course $context, int $userid): bool {
        return is_enrolled($context, $userid) && has_capability(self::CAPABILITY, $context, $userid, false);
    }
}
