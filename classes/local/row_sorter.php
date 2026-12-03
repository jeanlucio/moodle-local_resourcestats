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
 * Sorting of the statistics table rows.
 *
 * @package    local_resourcestats
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_resourcestats\local;

/**
 * Sorts table rows by one column, text in the user's language order.
 *
 * A byte comparison such as strcmp() puts accented and lowercase initials after "Z"
 * ("Árvore", "Ética" and "aula 1" after "Zoologia"), so text columns go through
 * \core_collator, as core's own tables do; numbers compare as numbers.
 *
 * @package    local_resourcestats
 */
final class row_sorter {
    /**
     * Returns the rows sorted by one column.
     *
     * A column holds either text or numbers in every row, so the first row decides how it is
     * compared. Numbers keep the rows' current order on a tie, in both directions.
     *
     * @param array[] $rows      Rows to sort, each an array holding $key.
     * @param string  $key       The column to sort by.
     * @param bool    $ascending True for ascending order, false for descending.
     * @return array[] The sorted rows, with keys from 0.
     */
    public static function sort(array $rows, string $key, bool $ascending): array {
        $first = reset($rows);
        if ($first !== false && is_string($first[$key] ?? null)) {
            \core_collator::asort_array_of_arrays_by_key($rows, $key, \core_collator::SORT_STRING);
            $rows = array_values($rows);

            return $ascending ? $rows : array_reverse($rows);
        }

        $direction = $ascending ? 1 : -1;
        usort($rows, fn(array $a, array $b): int => (($a[$key] ?? 0) <=> ($b[$key] ?? 0)) * $direction);

        return $rows;
    }
}
