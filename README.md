# Course chat block for Matrix (block_matrixchat)

A course page block that shows the Matrix room of the course inside Moodle:
read the history, scroll back, send text messages, see new messages arrive.
It builds on Moodle's core communication subsystem with the Matrix provider
(`communication_matrix`), which already creates one room per course and keeps
the members in sync. No second chat infrastructure, no Element iframe.

Inside a course a user sees only the room of that course. The browser never
learns the room id or any Matrix token; it talks to Moodle web services, and
Moodle talks to the homeserver on the user's behalf.

## Requirements

- Moodle 4.5 or later (tested on 4.5, CI on 4.5, 5.1 and 5.3), PHP 8.1 to 8.4.
- The communication subsystem enabled (*Site administration > Development >
  Experimental > Enable communication subsystem*) and the Matrix provider
  configured (homeserver URL, admin access token, Element URL).
- A **Synapse** homeserver. The block obtains per-user access tokens through
  the Synapse admin API (`POST /_synapse/admin/v1/users/{id}/login`), which
  other homeservers do not provide.
- Course rooms must not be end-to-end encrypted (the core provider does not
  encrypt them; check `encryption_enabled_by_default_for_room_type` on the
  homeserver).

## Installation

1. Copy or clone the plugin to `blocks/matrixchat` (or add it as a git
   submodule).
2. Visit *Site administration > Notifications* or run
   `php admin/cli/upgrade.php`.
3. Check *Site administration > Plugins > Blocks > Course chat (Matrix)* for
   the poll interval, page size, maximum message length and token lifetime.
4. In a course that uses the Matrix provider, turn editing on and add the
   block "Course chat (Matrix)". One instance per course.

Per instance you can set the block title (default "My chat") and the height
of the message area (default 520px in side regions, 70vh in content regions).

## What users see

| Situation | Block |
|-----------|-------|
| Course has a Matrix room, user is enrolled with a Matrix account | The chat. |
| Communication disabled, no Matrix provider, or no room yet | Hint for people who may add the block; hidden for everyone else. |
| User may view but is not enrolled (e.g. site admin) | Note that the chat is for enrolled participants only. Room content is never shown. |
| User enrolled but the provider has not created the Matrix account yet | "The chat is being set up. Please try again later." |
| Homeserver unreachable | Error with a "Try again" button; polling backs off up to five minutes. |

Participants can attach images and files (capability
`block/matrixchat:upload`, size and type limits in the settings); images show
as thumbnails that open in a lightbox, files as download links. An emoji
picker sits next to the composer. Hovering (or focusing) a message shows
actions: react with an emoji, reply with a quote, and delete own messages
(capability `block/matrixchat:deleteown`). Reactions are shown as pills under
the message; clicking your own removes it. On opening the chat an "Unread
messages" line marks where you left off, and a read receipt is sent once the
newest message is on screen.

A scheduled task (every 10 minutes) notifies participants about new messages
in course chats: one Moodle notification per course and run, never to the
authors. Admins can switch it off in the plugin settings; users choose the
channels under *Preferences > Notification preferences > New messages in a
course chat*.

Messages of other participants show avatar and name; consecutive messages of
the same sender within five minutes are grouped. Own messages have a muted
background. Days are separated by a date line. Enter sends, Shift+Enter adds
a line break. Messages appear immediately while sending and can be retried
when sending fails. New messages are polled every 10 seconds (configurable)
while the tab is visible; if you have scrolled up, a "New messages" pill
appears instead of jumping.

## Layout and theming

The block is a CSS container: below 600 px of block width it uses the narrow
layout (side regions), above that the wide layout (content regions, e.g.
Boost Union "content upper/lower" or "outside" regions). The Boost Union
course header region is not supported.

Colours come from Bootstrap CSS variables (`--bs-primary`,
`--bs-border-color`, `--bs-body-bg`, with Bootstrap 4 fallbacks), so theme
branding and the Boost dark mode apply. All elements carry stable
`block_matrixchat-*` classes for SCSS overrides.

## Capabilities

| Capability | Default roles |
|------------|---------------|
| `block/matrixchat:addinstance` | editingteacher, manager |
| `block/matrixchat:view` | student, teacher, editingteacher, manager |
| `block/matrixchat:post` | student, teacher, editingteacher, manager |
| `block/matrixchat:upload` | student, teacher, editingteacher, manager |
| `block/matrixchat:deleteown` | student, teacher, editingteacher, manager |

Viewing additionally requires an active enrolment in the course; the
capability alone (e.g. for site administrators) is not enough.

## Web services

All functions are AJAX-only, require login and take a course id. The room is
resolved on the server from the course; cursors are opaque pagination tokens.

- `block_matrixchat_get_messages(courseid, before, limit)`
- `block_matrixchat_get_updates(courseid, since)`
- `block_matrixchat_send_message(courseid, body, txnid)`
- `block_matrixchat_mark_read(courseid, eventid)`
- `block_matrixchat_react(courseid, eventid, key, txnid)`
- `block_matrixchat_redact_event(courseid, eventid, txnid)` (own events only)

Two plain endpoints complement them: `upload.php` (multipart POST with
sesskey, answers JSON like a web service) and `media.php` (streams an
attachment after verifying that the given event of the course room references
it).

## Privacy

Moodle stores no messages. Matrix is the source of truth; export and deletion
of message content happen on the homeserver. The table
`block_matrixchat_cursors` holds only the position up to which the
notification task has read each course room. The block keeps only short-lived
caches: encrypted per-user access tokens (application cache, lifetime from
the setting), the joined member list of a room (five minutes), the
homeserver upload limit and, per session, which attachments were verified.
Uploaded files go straight to the Matrix media repository. The privacy
provider declares the homeserver as an external location. Course backup and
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

## Development

```
# Code style
phpcs --standard=moodle blocks/matrixchat

# JavaScript (from the Moodle root)
grunt amd --root=blocks/matrixchat

# Unit tests
vendor/bin/phpunit --testsuite block_matrixchat_testsuite

# Behat
vendor/bin/behat --config <behat.yml> --tags @block_matrixchat
```

Unit tests mock the homeserver with Guzzle's `MockHandler`; see
`tests/matrix_test_helper_trait.php`. `docs/integration-notes.md` records
how the core provider behaves and how the local Synapse is set up;
`docs/design-deviations.md` lists every difference from the Figma design.

## Not implemented

- The "•••" menus of the design are rendered but disabled until their
  content is defined.
- Threads, editing messages, moderation (deleting other people's messages).
- End-to-end encrypted rooms.

## Open questions for the client

See `SPEC.md` section 13. The architecture depends on Q10 (Synapse with admin
API, no end-to-end encryption).

## License

GNU GPL v3 or later. Copyright 2026 lern.link GmbH.
