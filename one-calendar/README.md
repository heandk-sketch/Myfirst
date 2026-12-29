# One Calendar

One Calendar shows one shared one.com calendar to the Plugin Controller local
users who are granted Calendar access. It shows events for a selected month as
a day-by-day list, including weekdays, empty dates, recurring and all-day events.
Users explicitly granted creation permission can add events and edit or delete
non-recurring events that have not ended. It opens on the current month in
the WordPress site timezone. Use the month picker or the previous button above
the calendar and the next button below it to change months. If more than 50
events fall in the month, it shows the first 50 and a notice.
The selected month loads automatically when JavaScript is available.

Dates show the day number before the weekday; weekends have a subtle highlight.
Single-day events appear in two columns, even when a day has only one event.
On narrow screens, the event title has its own row for easier reading.
Multiple events on the same day appear side by side and wrap into more rows.
With JavaScript, each multi-day event appears as one card spanning its dates.
Its name and controls remain visible while scrolling through the card.
Overlapping events use separate lanes. When they do not fit, swipe sideways or
use the scroll bar on a date with three or more events; dates move together to
keep spanning events aligned.
On dates without spanning events, the two-column layout uses the visible
calendar width rather than stretching with the extra lanes on other dates.
Without JavaScript, multi-day events appear separately on each date.
Today is highlighted and labelled. When the displayed month includes today,
the calendar scrolls to it when JavaScript is available; earlier dates remain
above it. Event return links keep their selected event in view.

## Tests

Run `composer test` in the plugin directory. The test command requires Node.js 18+
as well as the PHP dependencies, and checks both calendar rendering and the
scroll-to-today behaviour.

## Install on Android

On the HTTPS site, open Calendar from the Plugin Controller app launcher in
Chrome, then use Chrome's menu to select **Install app** or **Add to Home
screen**. Pretty permalinks let Plugin Controller give Calendar its own app
address and scope. The installed app uses the same login and permissions as
the website. It requires internet access; calendar pages are not cached for
offline use.

## Setup

1. Activate Plugin Controller 1.0.7 or later and One Calendar. Renaming from Controller
   Calendar requires reactivating One Calendar in the WordPress Plugins page;
   the Calendar access grant and shortcode remain unchanged.
2. Use HTTPS for WordPress. PHP 8.2, sodium, DOM, XML and the Composer
   dependencies are required. If deploying from Git, run `composer install
   --no-dev` in the plugin directory.
3. Keep the existing `CM_MAIL_KEY` in `wp-config.php`. If it is not configured,
   generate a unique 32-byte key with `php -r "echo
   base64_encode(random_bytes(32)), PHP_EOL;"`, then add it to `wp-config.php`
   before WordPress loads:

   ```php
   define( 'CM_MAIL_KEY', 'PASTE_THE_GENERATED_KEY_HERE' );
   ```

   Never share or commit the key. Back it up separately from the database.
   If it is lost, the calendar password must be entered again.
4. Sign in to one.com Webmail. Open Calendar, select the gear next to the
   desired calendar, then select **Show CalDAV URL**. Copy that exact URL.
5. In WordPress go to **Plugin Controller > Calendar account**. Enter the
   one.com email address, copied CalDAV URL and its password, then save.
   A blank password keeps the existing one only when the email and URL are
   unchanged. The password is never shown again; the delete button removes it.
6. In **Plugin Controller > Local Access**, check **Calendar** and explicitly
   select the configured calendar account for each user who may see it, then
   save. To permit a user to add, edit and delete eligible events, also check
   **Allow creating, editing and deleting calendar events** for that user;
   existing users have read-only access by default.
   Both users can select the same account. Existing Calendar users must
   also be selected again. Open it through
   `[plugin_controller_apps]` or place `[controller_calendar]` on a page.
7. In **Plugin Controller > Calendar account**, choose and save the event-owner
   colours for your local users and **Everybody**.

Users with creation permission can tap the number-and-plus control on a date to
open **Add event** in a popup with the date selected. Close the popup to return
to the calendar; there is no separate Add event button above the calendar.
Without JavaScript, the form opens inside the selected day.
New events default to all-day, with no time fields
shown; uncheck **All day** to set times.
Enter a title, optional location and owner, and select **Create event**. Dates and
times use the WordPress site timezone. New events must end in the future, but
may already have started. For all-day events, the end date is
included and the time fields are ignored. Event times are displayed in 24-hour
format. Time entry controls may follow the device's regional settings. Set the
site timezone under **Settings > General** to a city such as Copenhagen so
daylight-saving changes are handled automatically. Times that do not exist or occur
twice during daylight-saving transitions are rejected; choose an unambiguous
time instead. Creation does not support recurring events.

Events are created on one.com, while the selected owner remains in WordPress
only. If creation cannot be confirmed, check the calendar before retrying:
one.com might have accepted the event even if the response was lost. If the
event was created but the owner could not be saved, edit the existing event
to assign the owner instead of creating it again.

Tap an event to view its title, dates, times, location and owner in a popup.
Without JavaScript or native dialog support, the details expand inside the event box.
Users with creation permission can edit the owner and other fields or delete
non-recurring events until they end. Open **Edit event** and select **Save
changes** to save changes, or **Cancel** to discard them. With JavaScript,
the event details change into editable fields in place. Without JavaScript,
the edit form expands below the details. Users without that permission see disabled
edit and delete controls and cannot change the owner.
Deletion requires confirmation. Reload the calendar if the event
was changed elsewhere; conditional requests prevent overwriting those changes.
Recurring events and resources without a usable version cannot be edited or
deleted, including their owner. The owner can be a local user, **Everybody**,
or **No owner**; the chosen colour appears on the event. Events without an
owner are light blue. A previously assigned recurring event owner applies to
its entire series. Owners and colours are saved in WordPress only; they do
not change the one.com events or appear in other calendar applications.
Replacing the calendar stops its old owner assignments from applying to the
new calendar; the old assignments remain in the WordPress database.
If an assigned user is removed from Local Access, their events show that the
owner is no longer available until a new owner is selected.
Without JavaScript, use the **Show month** button to change months.

If the calendar is replaced or deleted and recreated, select it again for
each user. If changing the user in a slot that already has a calendar selected,
first save that slot without Calendar access; then select the calendar for the
new user and save again. Updating the password for the same account does not
change its existing selections.

The password is encrypted in the WordPress database with a key stored
separately in `wp-config.php`. It may also grant access to the owner's email.
Anyone with Calendar access can see the shared calendar; only explicitly
permitted users can create, edit or delete events and change their owners. A
compromised server or administrator can expose the password. A dedicated
account reduces exposure to unrelated email. Connections use HTTPS to
`caldav.one.com` with certificate verification and redirects disabled. The
calendar URL is validated against that host.

Configure page caches, CDNs and proxies to bypass the launcher, standalone
shortcode page and `/pc-app/` routes, including requests without login cookies.
Purge any previously cached copies after configuring the bypass. The plugin
requests private, no-store responses and disables compatible WordPress page
caches for these pages, but cannot prevent an upstream cache from ignoring
headers or serving a response before WordPress runs. The plugin does
not store event contents, but cannot control logging, browser extensions or other
plugins. Large responses are rejected rather than displayed incompletely.

Old one.com Mail credentials are deleted from the active site's options when
an administrator next opens WordPress admin with this plugin active. Database
backups may retain them. If a Microsoft account was previously connected,
disconnect/revoke its application permissions through Microsoft; old Microsoft
tokens in the database are no longer used by this plugin. The old inbox is no
longer available.
