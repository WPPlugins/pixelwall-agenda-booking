=== Pixelwall Agenda – Appointment Booking ===
Contributors: pixelwall
Tags: appointments, booking, scheduling, calendar, reservations
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.0.3
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Manage appointments, staff availability and online bookings directly on your WordPress website.

== Description ==

Pixelwall Agenda – Appointment Booking is a self-hosted appointment scheduler developed by Pixelwall Sàrl in Switzerland. Manage your appointments, services, staff availability and online booking requests from your WordPress dashboard.

**Features**

* Day, week and month calendar views.
* Staff, services, customer records, working hours, breaks and absences.
* Configurable appointment durations and before/after buffers.
* Public booking form with automatic or manual approval, configurable fields, optional six-digit email verification and abuse-prevention controls.
* Appointment confirmation, change and cancellation messages, secure customer management links and optional reminders.
* Alternative appointment proposals, notification journal and journal CSV export.
* Individual Google Calendar, Outlook and iCalendar event links.
* Integration with the WordPress personal data export and erasure tools.

No paid key, account with Pixelwall, Elementor or external booking platform is required. There is no trial expiry. Data is stored on your own WordPress installation. Administration is restricted to site administrators. The administration interface is currently in French; the public booking form and customer booking emails support French, German and English. Privacy labels and notices use WordPress translation support; translations can be provided through translate.wordpress.org.

All PHP, JavaScript and CSS source files are included in this plugin. No build tools are required.

The plugin uses dedicated database tables for appointments, availability, staff, customers, proposals and notifications. Scheduling checks and database locks use current database state rather than cached results; dynamic SQL values use WordPress database APIs and prepared statements.

== Installation ==

1. Install and activate Pixelwall Agenda – Appointment Booking. This edition uses a new data namespace and shortcode. It does not automatically migrate earlier pre-directory Free installations; keep their data and backups. Deactivate the former Free plugin before activating this edition.
2. In Agenda Booking > Paramètres, configure your business name, contact email and time zone.
3. Create staff, services and working hours in Collaborateurs, Prestations and Disponibilités.
4. Test the site's mail delivery using Test de messagerie and verify that WordPress Cron runs before enabling automatic notifications.
5. In Paramètres > Réservations, select eligible services and staff, configure your public form and privacy policy, then enable online booking when ready. Public booking requires HTTPS, enabled notifications and a privacy policy URL.
6. Add the shortcode `[pixelwall_agenda_booking]` to a page. Optionally use `[pixelwall_agenda_booking lang="de"]` or `[pixelwall_agenda_booking lang="en"]` to select a language explicitly.
7. Exclude the booking page and private customer management, proposal and calendar URLs from page and CDN caches. A booking page left open for many hours may need to be refreshed before submitting. Test booking and cancellation with your own details before accepting live reservations.

== Screenshots ==

1. Weekly calendar showing available times, confirmed appointments, pending requests, buffer times and a training session. Demo data shown.
2. Admin appointment form with staff and service selection, duration, buffer times and customer details.
3. Service setup with appointment duration, buffer times and default location. Six example services are shown.
4. Weekly working hours for a staff member, including lunch breaks, days off and time blocked for training.
5. Customer booking form with service selection, staff preference and a calendar for choosing a date.
6. Customers can check availability for a selected date and choose from the available time slots.
7. Customers can review their selected time, enter their contact details and specify the address for an on-site appointment.

== Frequently Asked Questions ==

= Do I need a paid key or a Pixelwall account? =

No. The plugin uses your WordPress database and mail configuration.

= Does it work without Elementor? =

Yes. Embed the booking form with the provided shortcode.

= Which languages are available? =

The administration interface is currently in French. The public form, customer booking emails and privacy export labels and notices support French, German and English.

= How do emails and reminders work? =

Verification codes use the site's mail system immediately. Queued appointment notifications and reminders rely on WordPress Cron and the site's mail service. A message accepted by WordPress is not proof of receipt. Morning reminders are optional and disabled by default. Delivery at an exact time is not guaranteed. Test the configuration on your own installation before opening online bookings.

= Are Google Calendar and Outlook synchronized? =

No. The optional links and ICS downloads create individual events. They do not continuously synchronize changes or cancellations.

= Can I use the separate commercial edition alongside this plugin? =

The editions use independent tables, shortcodes and settings. They do not share availability. Do not expose both booking systems for the same staff. This plugin does not import or modify commercial edition data.

= What happens if I deactivate or delete the plugin? =

Deactivation clears the plugin's scheduled mail hooks. Plugin data is retained on deactivation and deletion. There is no automatic full-data removal option. Arrange secure removal of retained data if required, considering retention obligations and backups.

= How can I handle personal data requests? =

Use the WordPress Tools > Export Personal Data and Erase Personal Data screens. The plugin registers exporters and an eraser. Email-matched records can be exported; eligible cancelled or past appointments can be anonymized while retaining their scheduling records. Active appointments, linked records and pending mail may need to be retained for manual review. The site operator must review free-text notes, related records without matching email addresses, external services and backups separately.

== Privacy ==

The plugin stores appointment, contact, staff and related records in the site's WordPress database. Depending on use, records can include names, email addresses, phone numbers, addresses, appointment times, services, staff details, internal notes, proposal messages and decisions. The notification journal stores recipients, subject lines, delivery status, timestamps and notification metadata; change notices may contain a change summary.

Temporary email-verification data and abuse-prevention counters use WordPress transients. Verification codes are stored as keyed digests. Rate-limit identifiers are keyed hashes of IP addresses or email addresses. Expired transient records may remain in database storage until WordPress cleans them up.

The plugin sends transactional messages using the site's configured mail system. The hosting or mail provider may process message content and recipient addresses. Private management links contain signed access tokens; protect these links from disclosure and caching.

WordPress privacy integration exports email-matched customer, appointment, staff and notification records. Erasure may anonymize eligible appointments and remove orphaned customer records. It retains active appointments and records requiring manual review. Internal notes, proposals, records without a matching address, mail-provider logs, external calendars and backups must be considered separately. The site operator is responsible for privacy disclosures, lawful retention, access controls and processing personal data requests.

== External services ==

The plugin does not require a remote booking platform or licensing service. Optional calendar compose links open only when the user clicks them. They can send event titles, times, service, business contact and website information, staff name or office location to the chosen provider. An ICS download may also contain appointment location details. These features do not provide continuous synchronization.

* Google Calendar: https://policies.google.com/privacy and https://policies.google.com/terms
* Microsoft Outlook: https://privacy.microsoft.com/privacystatement and https://www.microsoft.com/servicesagreement

== Changelog ==

= 1.0.3 =
* Refine typography and row spacing of the notification journal.

= 1.0.2 =
* Sanitize submitted identifier arrays at the input boundary.
* Make administrator form dispatch and signed booking form verification more explicit.
* Consolidate read-only query parameter readers and shared cache interoperability handling.
* Preserve uncached availability checks and existing database storage.

= 1.0.1 =
* Adopted a new directory name, slug and consistent plugin-specific prefixes.
* Added request nonces for public booking and signed customer-management forms; strengthened administrative permission checks.
* Moved static inline assets to enqueued files and adopted WordPress.org translation delivery.
* Preserved independent data storage; no automatic migration from the former pre-directory edition.

= 1.0.0 =
* Initial directory release candidate based on the tested Free edition.
* Appointment calendar, online booking, approval, proposals, notification journal and optional reminders.
* WordPress personal data export and erasure integration.
* WordPress coding standards improvements and publication documentation.
