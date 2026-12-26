=== LMS Gearbox Core ===
Contributors: lmsgearbox
Tags: learndash, lms, bulk edit, courses, admin
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.txt

Bulk edit LearnDash course settings with a preview of every change. Free: activity log, structure viewer, orphan list and curriculum search.

== Description ==

Changing one setting on fifty LearnDash courses means opening fifty courses. LMS Gearbox Core lets you bulk edit LearnDash course settings in one pass, and shows a preview of every change before anything is saved.

LMS Gearbox Core adds an **LMS Gearbox** menu with free tools for LearnDash LMS site owners:

* **Bulk Settings → Courses**: change Enrollment, Display & Content and Completion settings on many courses at once. Preview first, and watch progress for large batches (they run in the background through LearnDash's bundled Action Scheduler). A "Recent background updates" list on the editor shows each update's real status (finished, finished with problems, or not finished yet), so it can be checked after a reload or a lost connection.
* **Structure Viewer**: a course-level list with basic audit flags.
* **Orphan Detector**: lists the lessons, topics, quizzes and questions that are not attached to a course. Read-only: title, type, status, last modified and an Edit link, 25 per page, with a type filter.
* **Curriculum Search (course level)**: find text across your courses. Results are paged, with no limit on the number of matches.
* **Activity Log**: who changed which LearnDash course, lesson, topic, quiz or question, and when. For an edit saved in LearnDash's editor it lists the settings that changed (before and after); a bulk change is one entry with the number of items changed. Filter by action, user and date. Administrators see every entry; other users granted the page see their own. It can be turned off, and entries are deleted after the number of days you choose.
* **Permissions**: let chosen roles use individual tools. Users still need LearnDash's own permission to edit each item; global settings stay administrator-only.

Everything above is free and works on its own. Separate add-on plugins exist for people who want more. They are sold on [lmsgearbox.com](https://lmsgearbox.com/?utm_source=wordpress.org&utm_medium=readme), are not hosted on WordPress.org, and each adds its own screens when installed:

* **[LMS Gearbox – Curriculum Controls](https://lmsgearbox.com/curriculum-controls/?utm_source=wordpress.org&utm_medium=readme)**: Lessons, Topics and Quizzes bulk editors, more course settings, templates and email notifications.
* **[LMS Gearbox – Curriculum Inspector](https://lmsgearbox.com/curriculum-inspector/?utm_source=wordpress.org&utm_medium=readme)**: full structure audit, trash and restore for orphans, curriculum search & replace with undo, exports.
* **[LMS Gearbox – Activity & Recovery](https://lmsgearbox.com/activity-recovery/?utm_source=wordpress.org&utm_medium=readme)**: a change history with undo for bulk changes, and Activity Log extras (CSV export, IP address and browser of each change).

**Requires LearnDash LMS 4.20 or newer** (a commercial plugin, installed separately). Tested with LearnDash 4.20, 4.25 and 5.1. Without LearnDash the LMS Gearbox tools stay switched off and a notice explains why.

== External services ==

This plugin includes the Freemius SDK for an **optional** opt-in. On activation an opt-in screen offers **Allow & Continue** or **Skip**. Every free feature works either way.

**If you click Skip (or make no choice):** LMS Gearbox Core sends nothing to Freemius. The deactivation feedback form is turned off, and the SDK's hidden pricing and contact pages are blocked unless an LMS Gearbox add-on is active (see the last paragraph below). The SDK's other background actions for this plugin are refused, and nothing is sent to Freemius when the plugin is deleted. A link cannot bring the opt-in screen back; only an administrator can, from the Plugins screen.

**If you click Allow & Continue:** the Freemius SDK sends the following to Freemius, Inc. (freemius.com), which provides the account and licensing service:

* your WordPress user's first and last name and email address;
* the site URL (homepage), site title, WordPress and PHP versions, and site language;
* the plugin version and SDK version, and whether the plugin is active or uninstalled;
* the names, slugs and versions of all installed plugins and themes, and whether each one is active;
* later plugin activation, deactivation and uninstall events.

The email address is also used by Freemius for security and feature update notices, educational content and occasional offers. You can end the opt-in at any time with the **Opt Out** link under LMS Gearbox Core on the Plugins screen. After you opt out, nothing further is sent (also on deactivation and deletion) unless you opt in again or an LMS Gearbox add-on is active.

* Freemius terms of service: https://freemius.com/terms/
* Freemius privacy policy: https://freemius.com/privacy/

The **LMS Gearbox → Add-ons** screen is static: it describes the optional add-ons with local text and links to lmsgearbox.com, and loads nothing from outside the site.

The optional add-ons are separate plugins. If you install and activate one, that add-on's licensing and update checks contact Freemius, as described in the add-on's own readme. Only while an add-on is active can its purchase and renewal pages use the SDK's pricing and contact screens.

== Privacy ==

The Activity Log stores, for each change: the WordPress user ID and display name of the person who made it, the item changed, what changed, and the date. LMS Gearbox Core records no IP address and no browser details. Bulk changes in progress keep the user ID of whoever started them, to show their progress. Entries are deleted automatically after the number of days set in LMS Gearbox → Settings (30 by default), and the Activity Log can be turned off there. All LMS Gearbox records are included in WordPress's personal-data export and erase tools (erasing removes the person from the records and keeps what changed).

== Installation ==

1. Install and activate **LearnDash LMS**.
2. Upload the `lms-gearbox` folder to `/wp-content/plugins/` (or install from Plugins → Add New).
3. Activate **LMS Gearbox Core**, then choose **Allow & Continue** or **Skip** on the opt-in screen.
4. Open **LMS Gearbox** in the admin menu.

== Frequently Asked Questions ==

= Can I see who changed what? =
Yes. LMS Gearbox → Activity Log lists who changed which LearnDash course, lesson, topic, quiz or question, and when. For an edit saved in LearnDash's editor it shows each setting that changed, before and after. A bulk change is listed as one entry with the number of items changed.

= Can I undo a bulk change? =
Core does not keep an undo history. Undo is part of the optional Activity & Recovery add-on, which records bulk changes so they can be restored.

= What happens to my data when I delete the plugin? =
Nothing, unless you turn on **Settings → Delete data on uninstall**. With that on, when LMS Gearbox is deleted it also deletes its data: the activity log, the records of bulk updates, its settings and its scheduled tasks. LearnDash content is never deleted. Data that LMS Gearbox add-ons leave behind is deleted too; each add-on describes its own data.

= Does this plugin need a license? =
No. LMS Gearbox Core is free. The optional add-ons have their own licenses, managed in those add-ons.

== Screenshots ==

1. Preview Changes: the current and new value for every course, before anything is saved.
2. Bulk Settings → Courses: pick the courses, tick the settings to change, then Preview & Apply.
3. Structure Viewer: every course with its step count, status and audit flags.
4. Orphan Detector: lessons, topics, quizzes and questions that are not attached to a course. Read-only.
5. Curriculum Search: find text across your courses.
6. Activity Log: who changed what and when, with before and after values for an edit.
7. Settings → Permissions: choose which roles can use each tool.

== Changelog ==

= 1.1.0 =
New:
* Free Activity Log (LMS Gearbox → Activity Log): who changed which LearnDash item, when and what changed. On by default; can be turned off in Settings. No IP address or browser is recorded.
* Static Add-ons page with local information. The plugin no longer loads an add-on catalogue from outside the site.
* Add-ons now add their own settings and license screens. Core no longer shows settings of add-ons that are not installed.
* Orphan Detector lists orphaned lessons, topics, quizzes and questions (read-only, 25 per page, type filter). Curriculum Search has real paging with no result limit.

Fixed:
* A course price is no longer written to a course whose price type does not match (clearing "Closed" price no longer empties the price of Buy Now courses).
* The subscription billing interval is checked, so a changed period can no longer keep an old number that LearnDash does not allow.
* A number setting set to 0 while its switch is on is refused with a clear message.
* Items that were updated but whose History record is incomplete are reported as updated, with a note, not as failed.
* Double-clicking Apply can no longer start two updates.
* A late answer to an earlier Preview is ignored, so the preview you confirm is the one that is applied.
* Progress checking no longer overlaps between batches.
* Role names with capital letters keep their permissions when Settings are saved.
* The course list filter and Select All work with courses and categories that have numbers as titles or slugs.
* An Activity & Recovery add-on older than 1.1.0 is paused with a notice, instead of failing with errors.
* Old history records are removed after the retention period even when Activity & Recovery is not active.
* Free Orphan Detector and Curriculum Search show their pages faster (one scan per Scan click).
* A bulk update no longer writes to an item that is in the Trash. It is left unchanged with a reason, and Preview lists it under "Left unchanged". A deleted item is reported as no longer existing.
* The Activity Log shows a message and a "Try again" button when it cannot load, and ignores late answers to an older request.
* On multisite, network deactivation stops scheduled tasks on every site, and deleting the plugin cleans each site according to that site's own "Delete data on uninstall" setting.
* For users who may not post unfiltered HTML, a Video URL set through bulk edit must be a plain web address. Disguised embed code is refused.
* For the same users, text entered in Materials through bulk edit is filtered the way WordPress filters post content, including HTML written as entities.

Improved:
* The Settings link on the Plugins screen is shown only after you have chosen Allow or Skip on the opt-in screen.
* Editor addresses of add-ons that are not active show WordPress's normal "not allowed" page.
* Clearer wording for the delete-data setting.
* The "Please update" notice for add-ons older than 1.1.0 links to the Plugins screen and says the Licenses page returns after the update.

Privacy:
* After Skip, Core makes no contact with Freemius: the deactivation feedback form is turned off and the hidden Freemius pricing and contact pages are blocked unless an LMS Gearbox add-on is active.
* While you have not opted in and no LMS Gearbox add-on is active, every other Freemius background action for this plugin is refused, and nothing is sent when the plugin is deleted.
* A link that tries to connect the site to Freemius without the security token from the opt-in screen is ignored.
* After you opt out, the plugin stops contacting Freemius (also on deactivation and deletion) until you opt in again, unless an LMS Gearbox add-on is active.
* A link can no longer bring the opt-in screen back for a site that chose Skip unless an administrator follows it from the Plugins screen.
* The External services section of this readme lists everything the opt-in sends.

= 1.0.1 =
* Fixes to bulk-edit validation, previews, Restore messages, accessibility and privacy export/erase.
* Activity Log and background update fixes.
* Draft and scheduled courses are listed in the bulk editors.

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.1.0 =
Adds a free Activity Log. If you use LMS Gearbox add-ons, update them to 1.1.0 as well. Activity & Recovery older than 1.1.0 is paused until it is updated.
