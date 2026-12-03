# 🔐 Security & Compliance

* Its own read capability, `local/resourcestats:view` (marked as personal-data risk), held by
  editing teachers, non-editing teachers and managers by default, like core's read-only course
  reports; administrators can grant or withdraw it without touching who edits the course
* Only students are recorded: enrolled users holding `moodle/course:isincompletionreports`, the
  capability core's completion reports use. Teacher, manager and guest views are never recorded
* Exports accept only the CSV and Excel formats the pages link to
* `require_sesskey()` protection on all POST actions
* Labels and subsections are excluded (they never fire a view event)
* Group-aware: every display surface (course-view badges, the course overview, the
  per-activity table, and the CSV/Excel export) applies the same separate-groups
  restriction, scoped to the caller's own group whenever they lack
  `moodle/site:accessallgroups` — including when an individual activity overrides
  the course's own group mode
* Instance and course deletion are observed: deleting a course module, an entire course,
  or the contents of a course replaced by a restore removes their statistics rows
  immediately, and only that course's rows, so no student data is left behind out of
  reach of the Privacy API
* Backup and restore carry the statistics only with user data, like activity completion: a
  backup made to reuse a course without its users brings none, and the copy starts from zero

### 🗑️ GDPR / LGPD Erasure Design

A student's per-row access data (`local_resourcestats_user_views`) is **deleted**, not
anonymised in place, on right-to-erasure requests. Their `viewcount` is transferred into
the module's aggregate columns (`deletedviews`, `deletedcount`) before the row is removed,
so course-wide totals stay meaningful without retaining any identifying data. The `userid`
column is therefore NOT NULL and indexed, which keeps the Privacy API's lookups by user fast.

### 🔒 Privacy API

Full implementation: metadata declaration (both storage tables and all three per-user
display preferences), context discovery, data export, and deletion for both individual
and bulk requests. Every entry point that receives a context validates its context level
before touching any data.

### ⚠️ Course Format Compatibility

Resource Stats works with any course format that uses Moodle's standard activity rendering
(`[data-region="activity-card"]`), which includes the built-in **Topics**, **Weeks**, and
**Single Activity** formats.

Third-party formats that replace the standard module HTML with a custom layout (such as
visual trail or board formats) may not display the badges on the course page. The
statistics page and data collection are not affected — only the badge display.
