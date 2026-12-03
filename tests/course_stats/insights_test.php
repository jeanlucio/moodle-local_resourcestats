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
 * PHPUnit tests for the course_stats engagement insights engine.
 *
 * @package    local_resourcestats
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_resourcestats\course_stats;

use advanced_testcase;

/**
 * Test cases for local_resourcestats\course_stats\insights.
 *
 * @package    local_resourcestats
 * @covers     \local_resourcestats\course_stats\insights
 */
final class insights_test extends advanced_testcase {
    /** @var \stdClass Test course. */
    private \stdClass $course;

    /** @var int[] IDs of two page-module course modules created in setUp. */
    private array $cmids;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();

        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course();

        $this->cmids = [];
        for ($i = 0; $i < 2; $i++) {
            $page = $gen->create_module('page', ['course' => $this->course->id]);
            $cm = get_coursemodule_from_instance('page', $page->id, $this->course->id, false, MUST_EXIST);
            $this->cmids[] = (int)$cm->id;
        }
    }

    /**
     * Records one access in local_resourcestats_user_views for the given (cmid, userid) pair.
     *
     * @param int $cmid   Course module ID.
     * @param int $userid Student user ID.
     */
    private function record_access(int $cmid, int $userid): void {
        global $DB;
        $courseid = (int)$DB->get_field('course_modules', 'course', ['id' => $cmid]);
        $DB->insert_record('local_resourcestats_user_views', (object)[
            'cmid'          => $cmid,
            'courseid'        => $courseid,
            'userid'        => $userid,
            'viewcount'     => 1,
            'firstviewtime' => time(),
            'lastviewtime'  => time(),
        ]);
    }

    /**
     * Builds a minimal activity row as produced by controller::get_template_context().
     *
     * @param int    $cmid        Course module ID.
     * @param string $name        Activity name.
     * @param int    $uniqueviews Number of distinct students who accessed the activity.
     * @param int    $engpct      Engagement percentage (0–100).
     * @param array  $completion  Optional completion fields: hascompletion, completed,
     *                            trackedtotal. Omitted means the activity does not track
     *                            completion at all.
     * @param int    $engagementbase Denominator $engpct was computed against.
     * @return array
     */
    private function make_row(
        int $cmid,
        string $name,
        int $uniqueviews,
        int $engpct,
        array $completion = [],
        int $engagementbase = 1
    ): array {
        return array_merge([
            'cmid'          => $cmid,
            'activityname'  => $name,
            'uniqueviews'   => $uniqueviews,
            'engagementpct' => $engpct,
            '_engagementbase' => $engagementbase,
            'detailurl'     => '/local/resourcestats/view_stats.php?id=' . $cmid,
            'hascompletion' => false,
            'completed'     => 0,
            'trackedtotal'  => 0,
        ], $completion);
    }

    /**
     * Returns the activity names present in an alert's visible and hidden pill items.
     *
     * @param array $alert One alert as returned by insights::get_alerts().
     * @return string[]
     */
    private function item_names(array $alert): array {
        return array_column(array_merge($alert['visibleitems'], $alert['hiddenitems']), 'name');
    }

    /**
     * An empty activity list produces no alerts regardless of student count.
     */
    public function test_no_activities_returns_no_alerts(): void {
        $alerts = (new insights([], 0, []))->get_alerts();
        $this->assertEmpty($alerts);
    }

    /**
     * All activities well above threshold and all students with access produce no alerts.
     */
    public function test_all_well_engaged_returns_no_alerts(): void {
        $gen = $this->getDataGenerator();
        $student = $gen->create_user();
        $gen->enrol_user($student->id, $this->course->id, 'student');
        $this->record_access($this->cmids[0], $student->id);
        $this->record_access($this->cmids[1], $student->id);

        $activities = [
            $this->make_row($this->cmids[0], 'Activity A', 1, 100),
            $this->make_row($this->cmids[1], 'Activity B', 1, 100),
        ];

        $alerts = (new insights($activities, 1, [$student->id]))->get_alerts();
        $this->assertEmpty($alerts);
    }

    /**
     * A single unviewed activity produces exactly one danger alert using the singular
     * string. When another activity covers all enrolled students there is no zero-access
     * alert.
     */
    public function test_single_unviewed_activity_produces_singular_danger_alert(): void {
        $gen = $this->getDataGenerator();
        $student = $gen->create_user();
        $gen->enrol_user($student->id, $this->course->id, 'student');
        $this->record_access($this->cmids[0], $student->id);

        $activities = [
            $this->make_row($this->cmids[0], 'Lecture slides', 1, 100),
            $this->make_row($this->cmids[1], 'Bonus reading', 0, 0),
        ];

        $alerts = (new insights($activities, 1, [$student->id]))->get_alerts();
        $this->assertCount(1, $alerts);
        $this->assertEquals('danger', $alerts[0]['type']);
        $this->assertEquals('fa-eye-slash', $alerts[0]['icon']);
        $this->assertTrue($alerts[0]['hasitems']);
        $this->assertEquals(['Bonus reading'], $this->item_names($alerts[0]));
        $this->assertFalse($alerts[0]['hashidden']);
        // Singular form must not start with "Activities".
        $this->assertStringNotContainsString('Activities not yet viewed', $alerts[0]['message']);
    }

    /**
     * Multiple unviewed activities are combined into a single plural danger alert whose
     * message contains all activity names.
     */
    public function test_multiple_unviewed_activities_grouped_into_one_alert(): void {
        $activities = [
            $this->make_row($this->cmids[0], 'Week 1', 0, 0),
            $this->make_row($this->cmids[1], 'Week 2', 0, 0),
        ];

        // Zero total students isolates the unviewed check (no zero-access or low-eng alerts).
        $alerts = (new insights($activities, 0, []))->get_alerts();

        $unviewed = array_values(array_filter($alerts, fn ($a) => $a['icon'] === 'fa-eye-slash'));
        $this->assertCount(1, $unviewed, 'Multiple unviewed activities must be grouped into one alert.');
        $this->assertEquals(['Week 1', 'Week 2'], $this->item_names($unviewed[0]));
        $this->assertStringContainsString('activities not yet viewed', $unviewed[0]['message']);
    }

    /**
     * An activity with zero unique views is not also reported as low-engagement — the two
     * categories are mutually exclusive in the insights engine.
     */
    public function test_unviewed_activity_does_not_also_fire_low_engagement(): void {
        $activities = [
            $this->make_row($this->cmids[0], 'Empty lecture', 0, 0),
        ];

        // Zero total students keeps the scenario isolated.
        $alerts = (new insights($activities, 0, []))->get_alerts();

        $warnings = array_filter($alerts, fn ($a) => $a['type'] === 'warning');
        $this->assertEmpty($warnings, 'An unviewed activity must not also generate a low-engagement warning.');
    }

    /**
     * An activity whose engagement percentage is strictly below the configured threshold
     * triggers a warning alert containing the activity name.
     */
    public function test_activity_below_threshold_triggers_low_engagement_warning(): void {
        set_config('insight_loweng_pct', '50', 'local_resourcestats');

        $gen = $this->getDataGenerator();
        $s1 = $gen->create_user();
        $s2 = $gen->create_user();
        $gen->enrol_user($s1->id, $this->course->id, 'student');
        $gen->enrol_user($s2->id, $this->course->id, 'student');

        // Both students have accessed cmids[0]; only s1 accessed cmids[1].
        // This ensures zerostudents = 0 (both users appear in the query).
        $this->record_access($this->cmids[0], $s1->id);
        $this->record_access($this->cmids[0], $s2->id);
        $this->record_access($this->cmids[1], $s1->id);

        $activities = [
            $this->make_row($this->cmids[0], 'Core material', 2, 100),
            $this->make_row($this->cmids[1], 'Optional reading', 1, 33),
        ];

        $alerts = (new insights($activities, 2, [$s1->id, $s2->id]))->get_alerts();
        $warnings = array_values(array_filter($alerts, fn ($a) => $a['type'] === 'warning'));
        $this->assertCount(1, $warnings);
        $this->assertEquals(['Optional reading'], $this->item_names($warnings[0]));
        $this->assertStringContainsString('(33%)', $warnings[0]['visibleitems'][0]['suffix']);
        $this->assertStringContainsString('engagement below', $warnings[0]['message']);
    }

    /**
     * An activity exactly at the threshold (not strictly below) must not trigger a warning.
     */
    public function test_activity_at_threshold_does_not_trigger_warning(): void {
        set_config('insight_loweng_pct', '50', 'local_resourcestats');

        $gen = $this->getDataGenerator();
        $s1 = $gen->create_user();
        $s2 = $gen->create_user();
        $gen->enrol_user($s1->id, $this->course->id, 'student');
        $gen->enrol_user($s2->id, $this->course->id, 'student');
        $this->record_access($this->cmids[0], $s1->id);
        $this->record_access($this->cmids[0], $s2->id);

        $activities = [
            $this->make_row($this->cmids[0], 'Borderline activity', 1, 50),
        ];

        $alerts = (new insights($activities, 2, [$s1->id, $s2->id]))->get_alerts();
        $warnings = array_filter($alerts, fn ($a) => $a['type'] === 'warning');
        $this->assertEmpty($warnings);
    }

    /**
     * The low-engagement guard reads each row's own denominator, not the course-level
     * visible total: a course-wide row is still measured against every student of the
     * course when the caller's own group is empty.
     */
    public function test_low_engagement_uses_the_row_denominator(): void {
        set_config('insight_loweng_pct', '50', 'local_resourcestats');

        $activities = [
            $this->make_row($this->cmids[0], 'Course-wide reading', 3, 10, [], 30),
        ];

        $alerts = (new insights($activities, 0, []))->get_alerts();
        $warnings = array_values(array_filter($alerts, fn ($a) => $a['type'] === 'warning'));
        $this->assertCount(1, $warnings);
        $this->assertEquals(['Course-wide reading'], $this->item_names($warnings[0]));
    }

    /**
     * A row with no denominator has no meaningful percentage and never raises the
     * low-engagement alert, even when the course-level total is positive.
     */
    public function test_low_engagement_skips_a_row_without_denominator(): void {
        set_config('insight_loweng_pct', '50', 'local_resourcestats');

        $gen = $this->getDataGenerator();
        $student = $gen->create_user();
        $gen->enrol_user($student->id, $this->course->id, 'student');
        $this->record_access($this->cmids[0], $student->id);

        $activities = [
            $this->make_row($this->cmids[0], 'Orphan views', 2, 0, [], 0),
        ];

        $alerts = (new insights($activities, 1, [$student->id]))->get_alerts();
        $this->assertEmpty(array_filter($alerts, fn ($a) => $a['type'] === 'warning'));
    }

    /**
     * When exactly one student has not accessed any activity the singular alert message
     * is used.
     */
    public function test_single_student_with_no_access_uses_singular_message(): void {
        $gen = $this->getDataGenerator();
        $s1 = $gen->create_user();
        $s2 = $gen->create_user();
        $gen->enrol_user($s1->id, $this->course->id, 'student');
        $gen->enrol_user($s2->id, $this->course->id, 'student');

        // Only s1 has a view record — s2 has never accessed anything.
        $this->record_access($this->cmids[0], $s1->id);

        $activities = [
            $this->make_row($this->cmids[0], 'Activity A', 1, 50),
        ];

        // 2 total students, 1 with access → zerostudents=1.
        $alerts = (new insights($activities, 2, [$s1->id, $s2->id]))->get_alerts();
        $zeroaccess = array_values(array_filter($alerts, fn ($a) => $a['icon'] === 'fa-user-times'));
        $this->assertCount(1, $zeroaccess);
        $this->assertStringContainsString('1 enrolled student', $zeroaccess[0]['message']);
    }

    /**
     * When two or more students have not accessed any activity the plural alert message
     * is used and the count is embedded in the message.
     */
    public function test_multiple_students_with_no_access_uses_plural_message(): void {
        $gen = $this->getDataGenerator();
        $s1 = $gen->create_user();
        $s2 = $gen->create_user();
        $s3 = $gen->create_user();
        $gen->enrol_user($s1->id, $this->course->id, 'student');
        $gen->enrol_user($s2->id, $this->course->id, 'student');
        $gen->enrol_user($s3->id, $this->course->id, 'student');

        // Only s1 has a view record — s2 and s3 have never accessed anything.
        $this->record_access($this->cmids[0], $s1->id);

        $activities = [
            $this->make_row($this->cmids[0], 'Activity A', 1, 33),
        ];

        // 3 total students, 1 with access → zerostudents=2.
        $alerts = (new insights($activities, 3, [$s1->id, $s2->id, $s3->id]))->get_alerts();
        $zeroaccess = array_values(array_filter($alerts, fn ($a) => $a['icon'] === 'fa-user-times'));
        $this->assertCount(1, $zeroaccess);
        $this->assertStringContainsString('2 enrolled students', $zeroaccess[0]['message']);
    }

    /**
     * A student outside the caller's visible population must not count as "having
     * access", even though a real row exists for them — otherwise a group-restricted
     * caller's zero-access alert would be reduced by another group's activity.
     */
    public function test_access_outside_visible_userids_does_not_count(): void {
        $gen = $this->getDataGenerator();
        $s1 = $gen->create_user();
        $s2 = $gen->create_user();
        $outsider = $gen->create_user();
        $gen->enrol_user($s1->id, $this->course->id, 'student');
        $gen->enrol_user($s2->id, $this->course->id, 'student');
        $gen->enrol_user($outsider->id, $this->course->id, 'student');

        // Student s1 accessed; s2 did not; outsider (not in visibleuserids) also accessed,
        // but must not be counted towards "has access" for this caller's population.
        $this->record_access($this->cmids[0], $s1->id);
        $this->record_access($this->cmids[0], $outsider->id);

        $activities = [
            $this->make_row($this->cmids[0], 'Activity A', 1, 50),
        ];

        // 2 visible students, 1 with access (s1) → zerostudents=1, singular message.
        $alerts = (new insights($activities, 2, [$s1->id, $s2->id]))->get_alerts();
        $zeroaccess = array_values(array_filter($alerts, fn ($a) => $a['icon'] === 'fa-user-times'));
        $this->assertCount(1, $zeroaccess);
        $this->assertStringContainsString('1 enrolled student', $zeroaccess[0]['message']);
    }

    /**
     * An alert listing at most the configured maximum number of activities shows every
     * item immediately, with nothing collapsed behind the disclosure.
     */
    public function test_activity_list_at_max_visible_has_no_hidden_items(): void {
        $activities = [];
        for ($i = 1; $i <= 5; $i++) {
            $activities[] = $this->make_row($i, "Week $i", 0, 0);
        }

        $alerts = (new insights($activities, 0, []))->get_alerts();

        $this->assertCount(1, $alerts);
        $this->assertCount(5, $alerts[0]['visibleitems']);
        $this->assertEmpty($alerts[0]['hiddenitems']);
        $this->assertFalse($alerts[0]['hashidden']);
        $this->assertSame('', $alerts[0]['morelabel']);
    }

    /**
     * An alert listing more than the configured maximum splits the extra activities into
     * hiddenitems, behind a disclosure whose label is pluralised to the hidden count.
     */
    public function test_activity_list_beyond_max_visible_collapses_the_rest(): void {
        $activities = [];
        for ($i = 1; $i <= 7; $i++) {
            $activities[] = $this->make_row($i, "Week $i", 0, 0);
        }

        $alerts = (new insights($activities, 0, []))->get_alerts();

        $this->assertCount(1, $alerts);
        $this->assertCount(5, $alerts[0]['visibleitems']);
        $this->assertCount(2, $alerts[0]['hiddenitems']);
        $this->assertTrue($alerts[0]['hashidden']);
        $this->assertStringContainsString('2 more activities', $alerts[0]['morelabel']);
        $this->assertEquals(
            ['Week 1', 'Week 2', 'Week 3', 'Week 4', 'Week 5', 'Week 6', 'Week 7'],
            $this->item_names($alerts[0])
        );
    }

    /**
     * Exactly one activity beyond the visible maximum uses the singular disclosure label.
     */
    public function test_single_hidden_activity_uses_singular_more_label(): void {
        $activities = [];
        for ($i = 1; $i <= 6; $i++) {
            $activities[] = $this->make_row($i, "Week $i", 0, 0);
        }

        $alerts = (new insights($activities, 0, []))->get_alerts();

        $this->assertCount(1, $alerts[0]['hiddenitems']);
        $this->assertStringContainsString('1 more activity', $alerts[0]['morelabel']);
        $this->assertStringNotContainsString('more activities', $alerts[0]['morelabel']);
    }

    /**
     * An activity nobody has completed raises the danger alert.
     */
    public function test_activity_with_no_completions_triggers_danger_alert(): void {
        $activities = [
            $this->make_row(1, 'Nobody finished this', 5, 100, [
                'hascompletion' => true,
                'completed'     => 0,
                'trackedtotal'  => 4,
            ]),
        ];

        $alerts = (new insights($activities, 0, []))->get_alerts();
        $completionalerts = array_values(array_filter($alerts, fn($a) => $a['icon'] === 'fa-times-circle'));

        $this->assertCount(1, $completionalerts);
        $this->assertSame('danger', $completionalerts[0]['type']);
        $this->assertSame(['Nobody finished this'], $this->item_names($completionalerts[0]));
    }

    /**
     * Completion below the configured threshold raises the warning alert, and completion
     * above it raises nothing.
     */
    public function test_low_completion_threshold_is_respected(): void {
        set_config('insight_lowcompletion_pct', 50, 'local_resourcestats');

        $activities = [
            // 1 of 4 = 25%, below the threshold.
            $this->make_row(1, 'Barely completed', 4, 100, [
                'hascompletion' => true,
                'completed'     => 1,
                'trackedtotal'  => 4,
            ]),
            // 3 of 4 = 75%, above it.
            $this->make_row(2, 'Mostly completed', 4, 100, [
                'hascompletion' => true,
                'completed'     => 3,
                'trackedtotal'  => 4,
            ]),
        ];

        $alerts = (new insights($activities, 0, []))->get_alerts();
        $lowalerts = array_values(array_filter(
            $alerts,
            fn($a) => $a['type'] === 'warning' && str_contains($a['message'], '50')
        ));

        $this->assertCount(1, $lowalerts);
        $this->assertSame(['Barely completed'], $this->item_names($lowalerts[0]));
    }

    /**
     * An activity that does not track completion never raises a completion alert: it has no
     * completion rate to be low, and reporting it as 0% would flood the panel in any course
     * that uses completion on only part of its activities.
     */
    public function test_activity_without_completion_tracking_raises_no_completion_alert(): void {
        $activities = [
            $this->make_row(1, 'No completion here', 5, 100),
            $this->make_row(2, 'Also no completion', 5, 100),
        ];

        $alerts = (new insights($activities, 0, []))->get_alerts();

        $names = [];
        foreach ($alerts as $alert) {
            if (!empty($alert['hasitems'])) {
                $names = array_merge($names, $this->item_names($alert));
            }
        }

        $this->assertSame([], array_values(array_filter($alerts, fn($a) => $a['icon'] === 'fa-times-circle')));
        $this->assertNotContains('No completion here', $names);
        $this->assertNotContains('Also no completion', $names);
    }

    /**
     * Returns the activity rows used by the threshold tests: one at 5% engagement and one
     * at 5% completion (1 of 20), with nobody's completion at zero.
     *
     * @return array[]
     */
    private function make_threshold_rows(): array {
        return [
            $this->make_row(1, 'Rarely opened', 1, 5, [], 20),
            $this->make_row(2, 'Rarely completed', 20, 100, [
                'hascompletion' => true,
                'completed'     => 1,
                'trackedtotal'  => 20,
            ], 20),
        ];
    }

    /**
     * Returns the warning alerts raised for the given activity rows.
     *
     * @param array[] $activities Activity rows.
     * @return array[]
     */
    private function get_warnings(array $activities): array {
        $alerts = (new insights($activities, 0, []))->get_alerts();
        return array_values(array_filter($alerts, fn($a) => $a['type'] === 'warning'));
    }

    /**
     * A threshold saved as 0 turns its alert off instead of falling back to the default.
     */
    public function test_threshold_zero_turns_the_alerts_off(): void {
        set_config('insight_loweng_pct', '0', 'local_resourcestats');
        set_config('insight_lowcompletion_pct', '0', 'local_resourcestats');

        $this->assertSame([], $this->get_warnings($this->make_threshold_rows()));
    }

    /**
     * A threshold that was never saved falls back to its default (20% and 40%).
     */
    public function test_missing_threshold_uses_the_default(): void {
        unset_config('insight_loweng_pct', 'local_resourcestats');
        unset_config('insight_lowcompletion_pct', 'local_resourcestats');

        $warnings = $this->get_warnings($this->make_threshold_rows());

        $this->assertCount(2, $warnings);
        $this->assertStringContainsString('20%', $warnings[0]['message']);
        $this->assertStringContainsString('40%', $warnings[1]['message']);
    }

    /**
     * A value saved before the 0-100 validation existed is clamped into that range: a
     * negative threshold behaves as 0 and one above 100 as 100.
     */
    public function test_out_of_range_threshold_is_clamped(): void {
        set_config('insight_loweng_pct', '-10', 'local_resourcestats');
        set_config('insight_lowcompletion_pct', '-10', 'local_resourcestats');
        $this->assertSame([], $this->get_warnings($this->make_threshold_rows()));

        set_config('insight_loweng_pct', '150', 'local_resourcestats');
        $activities = [$this->make_row(1, 'Fully opened', 20, 100, [], 20)];
        $this->assertSame([], $this->get_warnings($activities));
    }

    /**
     * The admin form accepts only whole percentages from 0 to 100 for both thresholds.
     */
    public function test_threshold_settings_accept_only_zero_to_one_hundred(): void {
        global $CFG;
        // Moodle 4.5 does not load the admin library in the PHPUnit bootstrap.
        require_once($CFG->libdir . '/adminlib.php');

        $this->setAdminUser();
        $page = admin_get_root(true, true)->locate('local_resourcestats');

        foreach (['insight_loweng_pct', 'insight_lowcompletion_pct'] as $name) {
            $setting = $page->settings->{"local_resourcestats$name"};
            foreach (['0', '20', '100'] as $valid) {
                $this->assertTrue($setting->validate($valid), "$name should accept $valid");
            }
            foreach (['-1', '101', '150', '1.5', 'abc', ''] as $invalid) {
                $this->assertIsString($setting->validate($invalid), "$name should reject '$invalid'");
            }
        }
    }
}
