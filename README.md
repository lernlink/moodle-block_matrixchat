# Course chat block for Matrix (block_matrixchat)

[![Moodle Plugin CI](https://github.com/lernlink/moodle-block_matrixchat/actions/workflows/moodle-plugin-ci.yml/badge.svg?branch=MOODLE_503_STABLE)](https://github.com/lernlink/moodle-block_matrixchat/actions?query=workflow%3A%22Moodle+Plugin+CI%22+branch%3AMOODLE_503_STABLE)

A course page block that shows the Matrix room of the course inside Moodle:
read the history, scroll back, send text messages, see new messages arrive.
It builds on Moodle's core communication subsystem with the Matrix provider
(`communication_matrix`), which already creates one room per course and keeps
the members in sync. No second chat infrastructure, no Element iframe.

**The block needs a [Synapse](https://github.com/element-hq/synapse)
homeserver.** It is not a chat server of its own: without a Synapse server
that the Matrix provider of Moodle is connected to, the block shows a notice
and nothing else. Other Matrix homeservers (Dendrite, Conduit and others) do
not work, because the block relies on the admin API of Synapse. See
"Requirements" below.

Inside a course a user sees only the room of that course. The browser never
learns the room id or any Matrix token; it talks to Moodle web services, and
Moodle talks to the homeserver on the user's behalf.

## Requirements

- Moodle 5.3 LTS (branch `MOODLE_503_STABLE`), PHP 8.3 or 8.4. For Moodle 4.5
  LTS use the branch `MOODLE_405_STABLE`.
- The communication subsystem enabled (*Site administration > Development >
  Experimental > Enable communication providers*) and the Matrix provider
  configured (homeserver URL, admin access token, Element URL). Two things
  the core provider needs, which are easy to miss: Moodle builds the Matrix
  IDs from the provider's homeserver name, or from the host in the
  homeserver URL when the name is empty, so one of them must be the server
  name of the homeserver; and a homeserver with a private IP address or a
  port other than 80 and 443 must be allowed in *Site administration >
  General > Security > HTTP security*.
- A **Synapse** homeserver that Moodle can reach, and an access token of a
  Synapse server admin in the settings of the Matrix provider. The block
  obtains per-user access tokens through the Synapse admin API
  (`POST /_synapse/admin/v1/users/{id}/login`), which other homeservers do
  not provide. Checked with Synapse 1.164.
- Course rooms must not be end-to-end encrypted. The core provider does not
  encrypt them, but a homeserver setting
  (`encryption_enabled_by_default_for_room_type`) can. The block detects an
  encrypted room and shows a notice instead of the chat.
- Courses in group mode "No groups". With "Separate groups" or "Visible
  groups" at course level, Moodle creates one room per group and removes
  all participants from the course room, so the block has no chat to show
  (participants get a "not a member of the room" error). Groups used only
  inside single activities are not affected.
- Recommended: exempt the Matrix admin account that Moodle uses from the
  homeserver's rate limits (Synapse admin API `override_ratelimit`). Moodle
  invites all participants of a course with this account, which can exceed
  the default limits when many users are enrolled at once.
- Recommended: `default_room_version: "11"` in the Synapse configuration.
  In rooms of version 12 the Matrix provider of Moodle 5.3 (checked with
  5.3.2) fails to remove the last moderator of a room: the teacher who is
  unenrolled, or everybody when the communication of a course is switched
  off, stays a member of the room and the ad hoc task fails again and again
  (`"users": [] is not of type 'object'`). The block itself works with both
  room versions.

## Installation

1. Copy or clone the plugin to `public/blocks/matrixchat` (or add it as a
   git submodule).
2. Visit *Site administration > Notifications* or run
   `php admin/cli/upgrade.php`.
3. Check *Site administration > Plugins > Blocks > Course chat (Matrix)* for
   the poll interval, page size, maximum message length, the position of own
   messages, room for pinned page buttons, upload limits, notifications and
   token lifetime.
4. In a course that uses the Matrix provider, turn editing on and add the
   block "Course chat (Matrix)". One instance per course.

Per instance you can set the block title (default "My chat") and the height
of the message area (default 520px in side regions, 70vh in content regions).

Every user can also drag the message area taller or shorter with the resize
handle in its lower corner, like a text area. The browser remembers that
height per user and course, on that device only. It applies until the height
in the block settings is changed, then everybody starts from the new height.
Touch screens have no such handle and keep the height from the settings.

### Giving a course a chat room

The room comes from Moodle core, not from this block. In the course open
*More > Communication*, choose the provider "Matrix" and save. Moodle's cron
then creates the room and, for every enrolled user, a Matrix account named
after the Moodle username; this takes one or two cron runs. Users without an
e-mail address get no account. To make Matrix the preselected provider of new
courses, set it under *Site administration > Courses > Course default
settings*.

Course backup, restore and copy (course templates) carry the block along but
not the communication setting: switch on the room in every new course. Until
then the block is hidden from participants.

### Replacing or renaming the homeserver

A Synapse server cannot change its server name; a new name means a new, empty
server. Moodle does not notice this by itself:

- User accounts recover: when a user is added to a room, Moodle does not find
  the stored Matrix ID on the new server and creates the account again, named
  after the Moodle username at that moment.
- Course rooms do not recover. Moodle keeps the room ID of the old server;
  saving the communication settings again, or switching the communication off
  and on, fails with "Room not found", and the ad hoc tasks of these courses
  fail on every cron run. New courses work.

For courses that already had a room, open *Site administration > Plugins >
Blocks > Matrix course chat: recreate missing rooms* (also linked at the
bottom of the plugin settings) after you have entered the new server URL and
admin token in the Matrix provider settings. The page asks the homeserver
which of the stored course rooms it knows and lists the courses whose room is
missing. After a confirmation Moodle forgets these room IDs, drops the failing
ad hoc tasks of these courses and, on the next cron runs, creates new rooms
and invites all enrolled participants. Rooms that exist on the homeserver are
never touched, and nothing is changed when the homeserver cannot be asked, so
the page is safe to open at any time. The messages of the old rooms are not
transferred. Only course rooms are handled, not group rooms.

A Matrix ID is built once from the Moodle username and is not changed when
the username changes later; the chat keeps working with the old ID.

## What users see

| Situation | Block |
|-----------|-------|
| Course has a Matrix room, user is enrolled with a Matrix account | The chat. |
| Communication disabled, no Matrix provider, or no room yet | Hint for people who may add the block; hidden for everyone else. |
| User may view but is not enrolled (e.g. site admin) | Note that the chat is for enrolled participants only. Room content is never shown. |
| User enrolled but the provider has not created the Matrix account yet | "The chat is being set up. Please try again later." |
| Homeserver unreachable | Error with a "Try again" button; polling backs off up to five minutes. |
| The room is end-to-end encrypted | Notice that the room cannot be shown here; nothing is read or sent. |

The composer is one row, as in Element: the input, the emoji picker, one
attach button for images and files (capability `block/matrixchat:upload`, size
and type limits in the settings) and a round send button with a paper plane.
The input grows with the text; the buttons stay on its last line.

Images show as thumbnails, files as download links. A click on an image opens
a full screen viewer: sender and date, download, open in a new tab, file name
and size. Previous and next (buttons, arrow keys, swipe) move through the
images of the loaded history; Escape or a click beside the image closes it and
returns the focus to the image in the chat. Ctrl/Cmd+click opens the original
in a new tab as before.

Hovering (or focusing) a message shows a small bar above its text with the
actions: react with an emoji, reply with a quote, and for own messages edit
(capability `block/matrixchat:editown`) and delete
(capability `block/matrixchat:deleteown`). Editing puts the text back into the
input: Enter saves, Escape cancels, and the message is marked "(edited)" for
everybody. Only own plain text messages can be edited; a message formatted in
a Matrix app (bold, lists, mentions) is edited in that app, because an edit
from the block would drop the formatting. Course instructors can delete the
messages of other participants too (capability `block/matrixchat:deleteany`,
see "Moderation"). Reactions are shown as pills under the message; clicking
your own removes it. The chat always opens at the end of the newest message and stays there while
images load; scrolling up releases it. An "Unread messages" line marks where
the messages of others start that you have not seen yet; it disappears ten
seconds after it has been on screen. The messages count as read once the
newest message has been on screen, with the block itself in view; your own
messages are never unread.

A scheduled task (every 10 minutes) notifies participants about new messages
in course chats: one Moodle notification per course and run, never to the
authors. Admins can switch it off in the plugin settings. Every participant
can turn the notifications of a single course chat off and on with the bell in
the chat header, and chooses the channels (web, mobile app, e-mail) under
*Preferences > Notification preferences > New messages in a course chat*.

Every message shows the avatar and name of its sender, own messages included;
consecutive messages of the same sender within five minutes are grouped. An
admin setting places own messages on the right instead. Days are separated by
a date line ("Today", "Yesterday", then the date). Enter sends, Shift+Enter adds
a line break. Messages appear immediately while sending and can be retried
when sending fails. New messages are polled every 10 seconds (configurable)
while the tab is visible; if you have scrolled up, a "New messages" pill
appears instead of jumping.

## Other Matrix clients

Participants who also use a Matrix app (Element, Element X, FluffyChat) with
the same account see the course rooms there, and what they write in the app
appears in the block: text, images, files, replies, reactions, deletions and
edited messages. Edits made in the block appear in the apps as edits too.
Audio and video arrive as files to download. Stickers and
polls are not shown; other message types show as "[Unsupported message type]".
Someone who leaves the course room in an app loses the chat in Moodle until
Moodle invites them again.

## Layout and theming

The block is a CSS container: below 600 px of block width it uses the narrow
layout (side regions), above that the wide layout (content regions, e.g.
Boost Union "content upper/lower" or "outside" regions). The Boost Union
course header region is not supported.

Moodle and themes pin buttons to the bottom corner of the window (footer
help, the link to the communication room, "back to top"). Where the content
reaches the edge of the window, such a button can lie on top of the send
button of the chat. With the admin setting "Make room for pinned page
buttons" the block ends before these buttons instead: it gets a margin as
wide as the overlap, on any theme and window width, and none when there is
no overlap or when the block drawer covers the buttons. The setting is off
by default, so the block is as wide as every other block.

Colours come from the Bootstrap CSS variables of the theme (`--bs-primary`,
`--bs-border-color`, `--bs-body-bg`, ...), so theme branding and the colour
modes of Boost (light and dark) apply. Only the full screen image viewer is
dark in both modes, like every photo viewer. All elements carry stable
`block_matrixchat-*` classes for SCSS overrides.

## Capabilities

| Capability | Default roles |
|------------|---------------|
| `block/matrixchat:addinstance` | editingteacher, manager |
| `block/matrixchat:view` | student, teacher, editingteacher, manager |
| `block/matrixchat:post` | student, teacher, editingteacher, manager |
| `block/matrixchat:upload` | student, teacher, editingteacher, manager |
| `block/matrixchat:editown` | student, teacher, editingteacher, manager |
| `block/matrixchat:deleteown` | student, teacher, editingteacher, manager |
| `block/matrixchat:deleteany` | teacher, editingteacher, manager |

Viewing additionally requires an active enrolment in the course; the
capability alone (e.g. for site administrators) is not enough.

## Moderation

Users with `block/matrixchat:deleteany` see the delete action on every message
and attachment, not only their own; reactions of others cannot be deleted.
The deletion runs with the moderator's own Matrix account, so Matrix clients
show who removed the message. The homeserver must allow it: the core Matrix
provider gives users with `communication/matrix:moderator` (teachers, editing
teachers and managers by default) a room power level of 51, enough for
redactions. If a role has `deleteany` but not the Matrix moderator capability,
the homeserver refuses and the user gets an explanatory error. Every deletion
is logged with the event `\block_matrixchat\event\message_deleted`.

## Web services

All functions are AJAX-only, require login and take a course id. The room is
resolved on the server from the course; cursors are opaque pagination tokens.

- `block_matrixchat_get_messages(courseid, before, limit)`
- `block_matrixchat_get_updates(courseid, since)`
- `block_matrixchat_send_message(courseid, body, txnid)`
- `block_matrixchat_mark_read(courseid, eventid)`
- `block_matrixchat_edit_message(courseid, eventid, body, txnid)` (own plain
  text messages)
- `block_matrixchat_react(courseid, eventid, key, txnid)`
- `block_matrixchat_redact_event(courseid, eventid, txnid)` (own events, or
  messages of others for moderators)
- `block_matrixchat_set_notifications(courseid, enabled)`

Two plain endpoints complement them: `upload.php` (multipart POST with
sesskey, answers JSON like a web service) and `media.php` (streams an
attachment after verifying that the given event of the course room references
it).

## Privacy

Moodle stores no messages. Matrix is the source of truth; export and deletion
of message content happen on the homeserver. The table
`block_matrixchat_cursors` holds only the position up to which the
notification task has read each course room. Users who turn the notifications
of a course chat off get the user preference `block_matrixchat_notify_<courseid>`;
the privacy provider exports it, and deleting the course removes it. The block
keeps only short-lived
caches: encrypted per-user access tokens (application cache, lifetime from
the setting), the joined member list of a room (five minutes), the
homeserver upload limit and, per session, which attachments were verified.
Uploaded files go straight to the Matrix media repository. The privacy
provider declares the homeserver as an external location. The height a user
drags the message area to stays in the local storage of the browser and is
not sent to the server. Course backup and
restore do not include chat content.

## Security notes

- Room ids never leave the server; the only client input is the course id,
  a cursor matching `[A-Za-z0-9._~:-]{1,512}`, the message text and an
  alphanumeric transaction id.
- Every web service call runs `validate_context()` (which includes
  `require_login`), checks the capability and the active enrolment, and
  verifies the user is a member of the room (accepting a pending invitation
  if needed).
- Message HTML from the homeserver is sanitised with `clean_text()`; plain
  text is escaped and auto-linked on the server. Templates escape everything
  else.
- Attachments are fetched with the user's token after `media.php` has
  confirmed that the event referencing the media belongs to the course room.
  Only real images (checked with `getimagesize` on upload, known image types
  on download) are shown inline; everything else is served as a download with
  a generic content type and `nosniff`.
- User tokens are encrypted with `\core\encryption` before caching and are
  requested with a limited `valid_until_ms`.
- Editing needs `block/matrixchat:post` and `block/matrixchat:editown`; the
  server fetches the event and refuses anything that is not a plain text
  message sent by the user. Nobody can edit the messages of others, not even
  moderators (Matrix itself ignores such edits).
- The maintenance page `repair.php` needs `moodle/site:config`; the reset
  itself needs the session key and a confirmation, asks the homeserver again
  and only resets rooms that the homeserver reports as unknown.
- Deleting a message of somebody else needs `block/matrixchat:deleteany` in
  Moodle and a sufficient power level in the Matrix room; the server checks
  the sender of the event, the browser only decides which buttons to show.
- An end-to-end encrypted room is refused before anything is read or sent, so
  no plain text is ever posted into an encrypted room.

## Development

```
# Code style
phpcs --standard=moodle public/blocks/matrixchat

# JavaScript (from the Moodle root)
grunt amd --root=public/blocks/matrixchat

# Unit tests
vendor/bin/phpunit --testsuite block_matrixchat_testsuite

# Behat
vendor/bin/behat --config <behat.yml> --tags @block_matrixchat
```

Unit tests mock the homeserver with Guzzle's `MockHandler`; see
`tests/matrix_test_helper_trait.php`.

## Not implemented

- Threads.
- End-to-end encrypted rooms: detected and refused, not supported.
- Group rooms: not supported. The block needs the course room, which exists
  only without group mode (see "Requirements").

## Plugin repositories

The plugin is published in the Moodle Marketplace:
https://marketplace.moodle.com/plugins/block_matrixchat

The latest development version is on GitHub:
https://github.com/lernlink/moodle-block_matrixchat

## Bug and problem reports

Please report bugs and problems on GitHub:
https://github.com/lernlink/moodle-block_matrixchat/issues

Feature proposals and pull requests are welcome there as well:
https://github.com/lernlink/moodle-block_matrixchat/pulls

## Credits

Developed at lern.link GmbH. Funded by Bundesministerium für Bildung,
Familie, Senioren, Frauen und Jugend as part of the joint federal-state
initiative "Leistung macht Schule".

## License

GNU GPL v3 or later, see `COPYING.txt`. Copyright 2026 lern.link GmbH.
