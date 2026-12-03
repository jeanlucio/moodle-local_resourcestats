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
 * PHPUnit tests for the table row sorter.
 *
 * @package    local_resourcestats
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_resourcestats\local;

use advanced_testcase;

/**
 * Tests for row_sorter.
 *
 * @package    local_resourcestats
 * @covers     \local_resourcestats\local\row_sorter
 */
final class row_sorter_test extends advanced_testcase {
    /**
     * Text sorts in language order: accented and lowercase initials sit with their letter
     * instead of after "Z", as a byte comparison would put them.
     */
    public function test_text_follows_language_order(): void {
        $rows = array_map(
            fn(string $name): array => ['name' => $name],
            ['Zoologia', 'Árvore de decisão', 'Ética', 'aula 1']
        );
        $expected = ['Árvore de decisão', 'aula 1', 'Ética', 'Zoologia'];

        $this->assertSame($expected, array_column(row_sorter::sort($rows, 'name', true), 'name'));
        $this->assertSame(array_reverse($expected), array_column(row_sorter::sort($rows, 'name', false), 'name'));
    }

    /**
     * Numbers compare as numbers (9 before 10), and rows with equal values keep their order in
     * both directions.
     */
    public function test_numbers_sort_numerically_and_keep_ties(): void {
        $rows = [
            ['id' => 'a', 'views' => 10],
            ['id' => 'b', 'views' => 9],
            ['id' => 'c', 'views' => 10],
        ];

        $this->assertSame(['b', 'a', 'c'], array_column(row_sorter::sort($rows, 'views', true), 'id'));
        $this->assertSame(['a', 'c', 'b'], array_column(row_sorter::sort($rows, 'views', false), 'id'));
    }

    /**
     * No rows give no rows, with no error.
     */
    public function test_empty_list(): void {
        $this->assertSame([], row_sorter::sort([], 'name', true));
    }
}
