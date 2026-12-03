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
 * English strings for local_resourcestats.
 *
 * @package    local_resourcestats
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['badge_completed'] = 'Students who completed';
$string['badge_lastuser'] = 'Last student who accessed';
$string['badge_passed'] = 'Students who passed';
$string['badge_totalviews'] = 'Total accesses';
$string['badge_uniqueviews'] = 'Students who accessed';
$string['col_accesses'] = 'Accesses';
$string['col_activity'] = 'Activity';
$string['col_completed'] = 'Completed';
$string['col_engagement'] = 'Engagement';
$string['col_firstaccess'] = 'First access';
$string['col_lastaccess'] = 'Last access';
$string['col_passed'] = 'Passed';
$string['col_section'] = 'Section';
$string['col_student'] = 'Student';
$string['col_total'] = 'Total';
$string['col_type'] = 'Type';
$string['col_unique_students'] = 'Unique students';
$string['completion_note'] = 'Completed / Passed: students who met the activity\'s completion conditions, out of the students the course tracks for completion.';
$string['completion_state_completed'] = 'Completed';
$string['completion_state_inactive'] = 'Inactive enrolment';
$string['completion_state_passed'] = 'Passed';
$string['configure_display'] = 'Configure display';
$string['course_statistics'] = 'Course statistics';
$string['default'] = 'Default';
$string['deleted_students'] = '{$a} deleted student(s)';
$string['engagement_note'] = 'Engagement (%): percentage of enrolled students who accessed the activity at least once.';
$string['export_csv'] = 'Export CSV';
$string['export_excel'] = 'Export Excel';
$string['insight_low_completion'] = '1 activity with completion below {$a}%:';
$string['insight_low_completion_plural'] = '{$a->count} activities with completion below {$a->pct}%:';
$string['insight_low_engagement'] = '1 activity with engagement below {$a}%:';
$string['insight_low_engagement_plural'] = '{$a->count} activities with engagement below {$a->pct}%:';
$string['insight_no_alerts'] = 'No issues detected.';
$string['insight_nocompletion_activity'] = '1 activity nobody has completed:';
$string['insight_nocompletion_activity_plural'] = '{$a} activities nobody has completed:';
$string['insight_pct_suffix'] = '({$a}%)';
$string['insight_show_more_activity'] = 'Show 1 more activity';
$string['insight_show_more_activity_plural'] = 'Show {$a} more activities';
$string['insight_unviewed_activity'] = '1 activity not yet viewed by any student:';
$string['insight_unviewed_activity_plural'] = '{$a} activities not yet viewed by any student:';
$string['insight_zero_students'] = '1 enrolled student has not accessed any activity.';
$string['insight_zero_students_plural'] = '{$a} enrolled students have not accessed any activity.';
$string['insights'] = 'Engagement alerts';
$string['invalidformat'] = 'This export format is not available.';
$string['lastviewedby'] = 'Last viewed by';
$string['lastviewtime'] = 'Last view date';
$string['never'] = 'Never';
$string['neverviewed'] = 'Never viewed';
$string['noactivities'] = 'No trackable activities found in this course.';
$string['pluginname'] = 'Resource Statistics';
$string['preferences_desc'] = 'Choose which information to display below each resource or activity on the course page.';
$string['preferences_title'] = 'Resource statistics display';
$string['privacy:metadata:local_resourcestats_user_views'] = 'Stores per-student access counts and timestamps for each course module.';
$string['privacy:metadata:local_resourcestats_user_views:cmid'] = 'The course module ID.';
$string['privacy:metadata:local_resourcestats_user_views:courseid'] = 'The course ID, used to delete the course\'s rows once its modules are gone.';
$string['privacy:metadata:local_resourcestats_user_views:firstviewtime'] = 'The timestamp of the student\'s first access.';
$string['privacy:metadata:local_resourcestats_user_views:lastviewtime'] = 'The timestamp of the student\'s most recent access.';
$string['privacy:metadata:local_resourcestats_user_views:userid'] = 'The ID of the student who accessed the module.';
$string['privacy:metadata:local_resourcestats_user_views:viewcount'] = 'The number of times this student accessed the module.';
$string['privacy:metadata:local_resourcestats_views'] = 'Stores the total views and the last user who accessed a specific course module.';
$string['privacy:metadata:local_resourcestats_views:cmid'] = 'The course module ID.';
$string['privacy:metadata:local_resourcestats_views:courseid'] = 'The course ID, used to delete the course\'s rows once its modules are gone.';
$string['privacy:metadata:local_resourcestats_views:deletedcount'] = 'The number of distinct students whose view count was merged into this aggregate after they exercised their right to erasure.';
$string['privacy:metadata:local_resourcestats_views:deletedviews'] = 'The accumulated view count transferred from students who exercised their right to erasure.';
$string['privacy:metadata:local_resourcestats_views:lastuserid'] = 'The ID of the last user to view the module.';
$string['privacy:metadata:local_resourcestats_views:lastviewtime'] = 'The timestamp of the last view.';
$string['privacy:metadata:local_resourcestats_views:totalviews'] = 'The total number of views recorded for the module, including repeat views by the same student.';
$string['privacy:metadata:local_resourcestats_views:uniqueviews'] = 'The number of distinct students who have viewed the module.';
$string['privacy:metadata:preference:show_completed'] = 'Your choice of whether the completion badge is shown on course module items.';
$string['privacy:metadata:preference:show_lastuser'] = 'Your choice of whether the last-user badge is shown on course module items.';
$string['privacy:metadata:preference:show_passed'] = 'Your choice of whether the pass badge is shown on course module items.';
$string['privacy:metadata:preference:show_total'] = 'Your choice of whether the total access count is shown on course module items.';
$string['privacy:metadata:preference:show_unique'] = 'Your choice of whether the unique student count is shown on course module items.';
$string['resourcestats:view'] = 'View resource statistics';
$string['setting_insight_lowcompletion_pct'] = 'Low completion threshold (%)';
$string['setting_insight_lowcompletion_pct_desc'] = 'Activities completed by fewer than this percentage of the students tracked for completion are flagged in the course statistics highlights panel. Activities without completion tracking are never flagged. Accepts 0 to 100; 0 turns this alert off.';
$string['setting_insight_loweng_pct'] = 'Low engagement threshold (%)';
$string['setting_insight_loweng_pct_desc'] = 'Activities with fewer than this percentage of enrolled students having accessed them are flagged as low engagement in the course statistics highlights panel. Accepts 0 to 100; 0 turns this alert off.';
$string['setting_show_completed'] = 'Show completion badge';
$string['setting_show_completed_desc'] = 'When enabled, the completion badge will appear for all teachers on course module items. Saving this setting immediately resets all personal teacher preferences; each teacher may then customise their own view afterwards.';
$string['setting_show_lastuser'] = 'Show last user badge';
$string['setting_show_lastuser_desc'] = 'When enabled, the last-user badge will appear for all teachers on course module items. Saving this setting immediately resets all personal teacher preferences; each teacher may then customise their own view afterwards.';
$string['setting_show_passed'] = 'Show pass badge';
$string['setting_show_passed_desc'] = 'When enabled, the pass badge will appear for all teachers on course module items. Saving this setting immediately resets all personal teacher preferences; each teacher may then customise their own view afterwards.';
$string['setting_show_total'] = 'Show total accesses badge';
$string['setting_show_total_desc'] = 'When enabled, the total-accesses badge will appear for all teachers on course module items. Saving this setting immediately resets all personal teacher preferences; each teacher may then customise their own view afterwards.';
$string['setting_show_unique'] = 'Show unique students badge';
$string['setting_show_unique_desc'] = 'When enabled, the unique-students badge will appear for all teachers on course module items. Saving this setting immediately resets all personal teacher preferences; each teacher may then customise their own view afterwards.';
$string['statistics'] = 'Statistics';
$string['total_enrolled_students'] = '{$a} enrolled student(s)';
$string['total_group_students'] = '{$a} of them in your own group';
$string['unique_students'] = '{$a} unique student(s)';
$string['view_details'] = 'View details';
$string['views'] = 'Views';
