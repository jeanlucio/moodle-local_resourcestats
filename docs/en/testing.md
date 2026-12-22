# 🧪 Automated Tests

Resource Stats ships with **196 PHPUnit test cases** and an **11-scenario Behat suite**, run on every CI push across the full matrix (Moodle 4.5 → 5.x, PostgreSQL & MariaDB).

### PHPUnit — Unit & Integration Tests

| Test file | Cases | What is covered |
|-----------|------:|----------------|
| `admin/setting_configcheckbox_reset_pref_test.php` | 3 | Admin setting write behaviour: saving an unrelated field leaves every teacher's preference untouched; a genuinely changed site default clears every teacher's preference override so the new default takes effect immediately; a preference under a different key is never touched |
| `backup/restore_test.php` | 4 | Backup and restore of a course with views recorded through the real event: with user data in both the backup and the restore, both tables come back under the restored module and course with the same counts, times, students and last viewer, and the source keeps its rows; the backup's own XML holds the statistics only when it includes user data; a backup without user data, and a backup with user data restored without it, restore no statistics |
| `course_stats/controller_test.php` | 36 | Course overview controller: empty state for no trackable activities; unviewed-activity flag and engagement-percentage calculation; zero-enrolled-students division-by-zero guard; editing and non-editing teachers excluded from totals and from the engaged viewers, even with a view recorded before students-only tracking; `get_students()`'s query count stays flat as enrolment grows; section name derivation from the course format; sort by activity name asc/desc and by totalviews desc, with an invalid-sort fallback; a group-restricted teacher sees only their own group's course-level totals and per-activity totals (both course-wide and activity-overriding-course-groupmode scenarios), a teacher in no group sees zeroed activity totals, a teacher holding `moodle/site:accessallgroups` always sees everyone; the CSV/Excel export respects the same group restriction (course-level and per-activity override) and carries each student's real view data (viewcount, formatted first/last access), not just their name, and an inactive enrolment's completion cell; the export lists students only and hands its rows over as a generator, so the download streams them; export with no trackable activities returns a well-formed empty file; the course export scopes each activity by its own group mode, listing every student of an activity set to "No groups" and only the teacher's group in a separate-groups one, for a teacher in a group and in none; an export with more activities than one read batch (51) gets the views and completion of the first and the second batch right; pagination renders once activities exceed one page (50); in a course without separate groups, another group's access to a separate-groups activity does not lower the "no activity" alert count |
| `course_stats/insights_test.php` | 22 | Engagement alerts engine: no alerts for an empty activity list or when every activity is well-engaged; a single unviewed activity produces a singular alert, multiple unviewed activities are grouped into one plural alert; an unviewed activity is never also flagged as low-engagement (the two categories are mutually exclusive); an activity strictly below the configured threshold triggers a warning, one exactly at the threshold does not; singular/plural wording for students with zero access; a group-restricted caller's zero-access count only ever considers their own visible students, never leaking another group's activity into it; an activity list at the maximum-visible threshold shows every item with nothing collapsed, one activity beyond it uses the singular "show 1 more" disclosure, and several beyond it use the plural form |
| `db_upgrade_test.php` | 6 | The upgrade steps: the frozen orphan purge deletes rows of missing modules and keeps the others; crossing the 2026090700 savepoint purges and runs every later step on the way; an `$oldversion` already past every savepoint is a no-op; the 2026120301 step, run on a rebuilt copy of the schema it was written for, removes a `NULL` userid row, makes `userid` NOT NULL and leaves the unique key and the `userid`/`lastuserid` indexes in place; the 2026120302 step, on the schema before it, fills `courseid` in both tables from `course_modules`, deletes the rows of modules that no longer exist and leaves the column NOT NULL and indexed; that step, interrupted after adding the column and run twice, ends with the same rows and schema |
| `hook_listener_test.php` | 15 | Course-view badge injection: a teacher holding `moodle/site:accessallgroups` sees the combined course-wide totals and the true last viewer's name; a group-restricted teacher sees only their own group's totals and never the other group's student name; a teacher in no group sees a zeroed-out badge; badges render correctly across multiple activities sharing the same grouping (the shared memoisation cache); six no-op guards — a page that is not a course-view page, the site course itself, a caller without `local/resourcestats:view`, all three display preferences left disabled, and a course with no trackable activities — plus labels/subsections being excluded from badge tracking while still appearing in the `excludedcmids` array handed to the AMD module |
| `lib_test.php` | 7 | The two navigation-extension callbacks: `extend_navigation_course()` adds a "Course statistics" link for an editing and for a non-editing teacher (both hold `local/resourcestats:view` by default) and skips a student; `extend_settings_navigation()` adds a "Statistics" tab nested under a module's own settings node for a manager, skips a student, skips a label (no dedicated view page), and is a no-op for a non-module context — exercised through a real `settings_navigation` tree, the only way core actually calls this hook |
| `local/completion_stats_test.php` | 17 | The completion helper: which states count as completed for each way an activity can be configured — manual completion counts only "complete", automatic completion requiring a passing grade excludes the failing state, automatic completion accepting any grade includes it, and an activity with its own custom completion rules excludes it again — each mirroring core's own rule, with one case asserting the aggregate agrees student by student with `cm_completion_details::is_overall_complete()`; the denominator counts the students the course tracks for completion and not the teacher; an activity without completion tracking is absent from the result rather than reported as zero; completion switched off for the course hides the figures even though the activities keep their own setting; a group-restricted teacher's counts and denominator cover their own group only; the per-user lookup (limited, given a course context, to the course's students and to the given groups, so a teacher's row and another group's rows are never read), the tracked-user set (course-wide and group-scoped, leaving out suspended, expired and disabled-method enrolments like core does) and the per-student completed and passed cells for every situation, including a student whose enrolment is inactive |
| `local/export_format_test.php` | 2 | The export format allow-list: CSV and Excel are accepted; PDF, HTML, JSON and ODS are refused although the site has them enabled, since the decoded activity names would become live markup and TCPDF would fetch image sources from the server |
| `local/group_visibility_test.php` | 3 | The shared group-restriction helper's memoisation: a caller-supplied cache is reused across two activities sharing the same grouping (the second lookup costs zero extra queries), the same two calls made *without* a shared cache each query independently (the pre-fix baseline behaviour, kept working for a single-activity caller); the group-scoped enrolment query itself is likewise reused across activities that resolve to the same group IDs |
| `local/text_test.php` | 6 | The plain-text helper returns a stored name as typed (markup stripped, entities decoded), and the course and activity pages escape names exactly once, each under both values of `formatstringstriptags` |
| `local/row_sorter_test.php` | 3 | The table row sorter: text sorts in language order through `core_collator`, so accented and lowercase initials ("Árvore", "Ética", "aula 1") sit with their letter instead of after "Z", in both directions; numbers compare as numbers and keep the order of equal rows; an empty list is returned as is. The course overview (activity names) and the per-activity page (student names) each have a case through the real controller |
| `observer_test.php` | 22 | View-tracking event logic: only students are tracked: guests, editing and non-editing teachers, an administrator enrolled as a teacher (no implicit "do anything") and a user holding the student role at category level without an enrolment are all skipped; a student's first access creates both statistics rows with equal, non-zero first/last timestamps; each repeat access increments `viewcount`/`totalviews`, updates `lastviewtime`, and never touches `firstviewtime`; `uniqueviews` only increases on a student's first view; two students are tracked independently without interfering with each other; deleting a course module through the real `course_delete_module()` API removes only that module's statistics rows, leaving every other module untouched; deleting an entire course through the real `delete_course()` API removes statistics rows for every module it contained, and leaves another course's rows and unrelated rows alone; a restore that deletes the existing course contents (`restore_dbops::delete_course_content()`, which fires no per-module event and no hook) removes that course's rows too, found through the stored course ID once the modules are gone |
| `preferences/controller_test.php` | 4 | The display-preferences form controller: submitting all three checkboxes saves all three as enabled; submitting with a checkbox absent from the request (a real unchecked checkbox) saves it as disabled rather than leaving it untouched; the template context reflects the saved preferences plus the correct action/return URLs and a valid sesskey; the page URL carries the given return URL |
| `privacy/provider_test.php` | 19 | Full Privacy API coverage: context discovery for a user and the reverse per-context user listing; data export for a single approved context and correctly across every approved context at once, with a query-count regression guard proving the batched approach does not scale with the number of contexts; per-user deletion transfers the erased viewcount into the module's aggregate columns, leaves other students' rows untouched, and updates every affected module's own aggregate when a student accessed more than one; bulk deletion touches only the approved users, accumulating their combined viewcount; export of the three per-user display preferences; `get_metadata()` declares every real column of both storage tables (verified against `$DB->get_columns()`, not a hand-picked subset) plus all three preferences; five separate "non-module context" guards across `get_users_in_context`, `export_user_data`, `delete_data_for_all_users_in_context`, `delete_data_for_user`, and `delete_data_for_users` are each proven to be a no-op |
| `uninstall_test.php` | 2 | The pre-uninstallation hook (`xmldb_local_resourcestats_uninstall()`) deletes only this plugin's own `local_resourcestats_*`-prefixed user preferences, leaving an unrelated preference and another plugin's identically-shaped preference key untouched; running it with nothing to match is a harmless no-op |
| `view_stats/controller_test.php` | 27 | Per-activity statistics page: empty state with no access records; students ordered by viewcount descending; totals sum correctly across all students; GDPR-erased views, a Moodle soft-deleted (`user.deleted = 1`) student and an unenrolled user are each detected and combined into a single deleted-row; a user enrolled without the student capability is not listed, and a non-editing teacher's old views are neither listed nor counted as deleted; a suspended or expired enrolment stays listed with "Inactive enrolment" as its completion cell; sort by fullname asc/desc and by lastviewtime desc, with an invalid-sort fallback to the default; `build_student_rows()`'s query count stays flat as enrolment grows; pagination renders once enrolled students exceed one page (50); the CSV/Excel export carries each student's real view data (viewcount, formatted first/last access), not just their name, and returns a well-formed empty file for an activity with no enrolled students; a group-restricted teacher sees only their own group (never miscounting the other group as a deleted/erased row), a teacher in no group sees no students at all, a teacher without `accessallgroups` never sees the course-wide GDPR-erased totals (which cannot be attributed to any one group), and a teacher holding `accessallgroups` always sees everyone unaffected; a group-restricted teacher gets no deleted row for an unenrolled student's views |
| **Grand Total** | **198** | |

```bash
vendor/bin/phpunit --testsuite local_resourcestats
```

**Line coverage by class** (`moodle-coverage`, PHPUnit + Xdebug):

| Class | Line coverage |
|-------|:-------------:|
| `admin\setting_configcheckbox_reset_pref` | 100% |
| `course_stats\controller` | 97% |
| `course_stats\insights` | 99% |
| `hook_listener` | 99% |
| `local\completion_stats` | 97% |
| `local\group_visibility` | 100% |
| `observer` | 98% |
| `preferences\controller` | 100% |
| `privacy\provider` | 100% |
| `view_stats\controller` | 99% |
| **Overall** | **98%** |

### Global-Function Files

`lib.php` and `db/upgrade.php` define only global functions, not classes, so the
per-class breakdown above has nothing to attribute them to. Both are still instrumented
and folded into the **Overall** figure; measured on their own instead:

| File | Lines coverage |
|------|:--------------:|
| `lib.php` | 97% (30/31) |
| `db/upgrade.php` | 100% (4/4) |

`lib.php`'s one uncovered line is the top-level `$settingsnav->add_node($node)` fallback
used only when a module's own `modulesettings` node is missing from the settings navigation
tree — Moodle's `settings_navigation::load_module_settings()` always creates that node for a
real course module context, so this branch is defensive and not reachable through the public
navigation API in a test.

### Behat — Acceptance Tests

PHPUnit covers the plugin's business logic; these scenarios exercise the actual rendered UI
end to end — things a unit test cannot see, like the AMD-injected course-page badges, a real
preferences form submission, and the native `<details>`/`<summary>` disclosure.

| Feature file | Scenarios | What is covered |
|---------------|----------:|----------------|
| `local_resourcestats_teacher.feature` | 5 | A teacher turns on the display badges through the real preferences form and sees them rendered next to the right activity on the course page; the course statistics overview shows the activity name, enrolled student count, and engagement percentage; the completion badge counts only the students who completed and appears only on the activity that tracks completion; the course statistics page reports the same completion figure per activity; the last-viewer badge, the only one whose width varies, is rendered after the numeric ones |
| `local_resourcestats_insights.feature` | 1 | More than five unviewed activities collapse behind the "show more" disclosure, and clicking it reveals the rest — the JS-free wall-of-text fix, proven live in a browser rather than only at the PHPUnit level |
| `local_resourcestats_export.feature` | 2 | The CSV/Excel export links are present on both the course overview and the per-activity detail page |
| `local_resourcestats_access.feature` | 3 | The "Course statistics" course navigation link is visible to an editing and a non-editing teacher and absent for a student |
| **Total** | **11** | |

```bash
php admin/tool/behat/cli/init.php
vendor/bin/behat --tags=@local_resourcestats --profile=chrome
```
