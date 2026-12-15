# Changelog

## v5.3-r1 (2026-12-15), Moodle 5.3

- 2026-12-15 - New: the message area has a resize handle in its lower corner.
  The height a user drags is remembered in the browser, per user and course,
  until the height in the block settings changes. The message area is at
  least 120 pixels high now.
- 2026-12-15 - README: new section "Credits" that names the funding of the
  development.
- 2026-12-15 - The developer notes in `docs/` are no longer part of the
  plugin.
- 2026-12-14 - Fixed: when the server refused an uploaded file (file type
  not allowed, file too large), the chat showed the HTTP status text ("OK")
  or a missing string instead of the reason.
- 2026-12-14 - Code quality, no change in behaviour: the language strings
  are in alphabetical order, two incomplete PHPDoc blocks are complete, the
  image viewer no longer ships an empty `<time>` element and the JavaScript
  passes ESLint without warnings.
- 2026-12-14 - The source code is on GitHub now: the README links to the
  repository and its issue tracker, the tests run with the reusable Moodle
  Plugin CI workflow, `COPYING.txt` holds the licence text.
- 2026-12-14 - Wide layout: the frame of the chat has the same distance to
  the card of the block on all sides. The hidden block title no longer
  leaves extra space above the chat.
- 2026-12-14 - Narrow layout (block drawer, side regions): the chat no longer
  draws a frame of its own inside the card of the block and uses the full
  width of the block. The wide layout keeps its frame.
- 2026-12-14 - New admin setting "Make room for pinned page buttons", off by
  default. Until now the block always got narrower where a button pinned to
  the corner of the window (footer help, link to the communication room,
  "back to top") lay on top of it. A site that relies on this has to turn
  the setting on.
- 2026-12-14 - Fixed: on a small screen the block in the block drawer was
  narrower than the other blocks. It kept clear of the pinned buttons
  although the drawer covers them.
- 2026-12-14 - The size of an attached file is no longer broken in the middle
  when the block is narrow.
- 2026-12-14 - README: the need for a Synapse homeserver is stated at the
  top.
- 2026-12-14 - Fixed: messages sent within the same second were shown in
  reverse order when the history was loaded, so a quick reply could stand
  above the message it answers.
- 2026-12-14 - Documentation: `UPGRADE.md` lists the core files and the
  checks for the next Moodle release; README and integration notes describe
  Moodle 5.3.
- 2026-12-14 - Tests: PHPUnit metadata as attributes instead of doc comments;
  the CI runs on Moodle 5.3 with PHP 8.3 and 8.4.
- 2026-12-14 - Fixed: on Moodle 5.3 the page "recreate missing rooms" did not
  see the queued tasks that add or remove room members, because core changed
  their custom data. It reads both forms now.
- 2026-12-14 - Colours come from the Bootstrap 5 variables of the theme only,
  so the block follows the light and the dark colour mode of Boost. The
  Bootstrap 4 classes and fallbacks are gone; the image viewer stays dark in
  both modes.
- 2026-12-14 - Prepare compatibility for Moodle 5.3.

## 0.7.3 (2026-11-24), emoji picker, actions on new messages

- Fixed: choosing an emoji for a message that already had text sent the
  message at once, so nothing could be typed after the emoji. The same
  happened when switching the emoji category or pressing Enter in the emoji
  search. The emoji is now inserted at the cursor and the input keeps the
  focus; the message is sent only with Enter or the send button.
- Fixed: a message one had just sent got its actions (react, reply, edit,
  delete) only after the page was reloaded. The block waited for the
  transaction id to swap in the version of the homeserver, and the homeserver
  did not return it. The swap now happens with the next poll, right after
  sending, without the transaction id. A freshly uploaded image gets its real
  address the same way.
- The "Unread messages" line disappears ten seconds after the user has seen
  it: the line has to be on screen while the browser tab is in front. It
  fades out, and the messages stay where they are.

## 0.7.2 (2026-11-24), settings link

- Fixed: the link to the Matrix communication provider on the plugin
  settings page led to "Section error!" (wrong section name). While the
  communication subsystem is disabled, core has no such page; the settings
  then say so and link to the experimental settings that enable it.

## 0.7.1 (2026-11-24), newest message in view

- The block keeps clear of the buttons that Moodle and themes pin to the
  bottom corner of the window (footer help, link to the communication room,
  "back to top"). In layouts where the content reaches the edge of the
  window these buttons covered the send button. The block now ends before
  them, by exactly the width of the overlap; without an overlap nothing
  changes. No setting is needed.
- The chat always opens at the end of the newest message. Before, it opened
  at the "Unread messages" line, which could be anywhere in the history.
- The newest message stays in view when the content grows after the chat was
  scrolled: images that finish loading (also lazily, when the block comes
  into the viewport), a growing input, a resized window. Scrolling up
  releases this, so reading older messages is not interrupted.
- Own messages are never unread: the read marker moves on when an own message
  is confirmed, and the "Unread messages" line skips own messages. Before,
  the line appeared above one's own last messages after almost every reload.
- Messages count as read only while the message area is on screen, not when
  the page loads with the block further down.

## 0.7.0 (2026-11-23), replaced homeserver

- New admin page *Site administration > Plugins > Blocks > Matrix course
  chat: recreate missing rooms* (`repair.php`, also linked from the plugin
  settings), for the time after the Matrix homeserver was replaced or renamed.
  It asks the homeserver which of the course rooms stored in Moodle it knows
  and lists the courses whose room is missing. After a confirmation Moodle
  forgets these room IDs, drops the failing communication tasks and creates
  new rooms with all enrolled participants on the next cron runs. Rooms that
  exist on the homeserver are never touched, and nothing is changed when the
  homeserver cannot be asked. Needs `moodle/site:config`; every reset is
  logged with the event `\block_matrixchat\event\room_reset`.
- A cached user token that the homeserver no longer accepts is now replaced
  on the first request of a session too. Before, the chat showed an error
  until the cached token expired (up to the token lifetime) or the caches
  were purged, for example after an admin had revoked the sessions or the
  homeserver had been replaced.
- Fixed: the plugin settings page (and the page with new settings shown
  after an installation in the browser) failed with "Call to a member
  function out() on string" because of the file types setting.
- README: recommend room version 11 on the homeserver and describe what
  happens when the homeserver is replaced or renamed.

## 0.6.0 (2026-11-20), editing own messages

- Own text messages can be edited. The action bar of an own message has a
  pencil next to react, reply and delete. The text goes back into the input
  with an "Editing message" line above it: Enter or the check mark saves,
  Escape or the cross cancels, and what was typed before comes back. The
  message shows the new text at once and is marked "(edited)" for everybody,
  also in Matrix apps.
- Only plain text messages can be edited in the block. A message formatted in
  a Matrix app keeps its formatting and is edited there; attachments and
  deleted messages have no pencil. Nobody edits the messages of others.
- New capability `block/matrixchat:editown` (student, teacher, editing
  teacher, manager) and web service `block_matrixchat_edit_message`. Messages
  carry `editable` and, when editable, their plain `text`. New strings
  `editmessage`, `editingmessage`, `canceledit`, `saveedit`,
  `error:noteditable`.

## 0.5.1 (2026-11-20), interaction polish

No new features; the chat responds better to the mouse, the finger and the
keyboard.

- Buttons give feedback while pressed (they shrink slightly): composer, send,
  reactions, message actions, notification bell, "New messages" and the image
  viewer.
- Hover styles apply only where a mouse hovers. On touch screens a tap no
  longer leaves a button or a message highlighted; the message actions are
  always shown there, also on touch devices that report a hover.
- Touch: no double-tap delay and no grey tap flash on the chat's buttons, a
  long press does not select their label, the tap area of the composer buttons
  is 44px high, and the keyboard's return key reads "send".
- The input uses 16px text on touch devices, so iOS no longer zooms the page
  when the input gets the focus.
- The chat no longer scrolls smoothly on its own (first load, a new message,
  older messages loaded): it is at the right position at once. "New messages"
  and a click on a quote still scroll smoothly, not with reduced motion.
- Image viewer: all animations ease out (closing used to start slowly), the
  viewer closes faster than it opens, arrow keys switch images without
  animation, a quick short flick counts as a swipe, a second finger (pinch)
  no longer triggers a swipe. With reduced motion the viewer fades instead of
  showing no transition at all.
- The emoji picker fades in from the corner next to the emoji button.
- The message actions (react, reply, delete) appear directly above the text of
  the message at its right end, as in Element, and no longer cover the text:
  beside the sender's name on the first message of a group, over the end of
  the previous message otherwise. Their buttons have the size of the composer
  buttons.
- The icon buttons (composer, message actions, muted bell) use a darker grey.
  In Boost for Moodle 4.5 they took the pale `--secondary` grey, which had too
  little contrast. Delete turns red on hover and focus only.
- A long sender name no longer breaks the time into pieces; times and reaction
  counts use digits of equal width; a picture that is not square is cropped,
  not squeezed.
- README: group mode is a requirement, not a feature (Moodle 4.5 empties the
  course room in group mode); how a course gets its room, also after a course
  copy; what arrives from other Matrix clients; rate limit recommendation.

## 0.5.0 (2026-11-09), release candidate

- Maturity RC. Supported: Moodle 4.5 LTS only (branch `MOODLE_405_STABLE`);
  Moodle 5.x is not supported yet.

- Composer in one row as in Element: input, emoji, attach and a round send
  button with a paper plane icon (the label stays available to screen
  readers). The input grows with the text; the buttons stay on its last line.
- The "^" chevron that expanded the composer is removed: the input grows on its
  own up to about eight lines. Strings `expandcomposer` and `collapsecomposer`
  are removed.
- The emoji picker opens on the right, above the emoji button.
- The placeholder of the input stays on one line in a narrow block.
- Images open in a full screen viewer instead of a dialog: dark blurred
  background, the image fitted to the screen (never enlarged), sender and
  date, download, open in a new tab, file name and size. Previous and next
  with buttons, arrow keys and swipe through the images of the loaded history,
  with a counter. The thumbnail shows at once and is replaced by the
  original; the image grows out of its thumbnail and shrinks back on close
  (no animation with reduced motion). Escape, the close button or a click
  beside the image closes it, the focus returns to the image in the chat.
- Messages carry `fulltimelabel` (date and time in the user's timezone),
  shown as the tooltip of the message time and in the viewer.

## 0.4.0 (2026-11-09)

Changes after the first review of the block:

- Composer: one attach button for images and files instead of two; attach and
  emoji stay in the composer in every layout (no tools in the header any
  more); the file dialog is pre-filtered with the allowed file types.
- The empty "more actions" menus are gone.
- Own messages show avatar and full name like everybody else's. New admin
  setting "Own messages on the right" for the alternate-sides layout.
- Moderation: course instructors can delete messages and attachments of other
  participants (new capability `block/matrixchat:deleteany`, teacher, editing
  teacher and manager). The deletion runs with the moderator's Matrix account;
  a missing Matrix power level is reported clearly. New event
  `\block_matrixchat\event\message_deleted` for every deletion.
- Notifications per course: a bell in the chat header turns the notifications
  of this course chat on or off for the current user (new web service
  `block_matrixchat_set_notifications`, user preference exported by the
  privacy provider). Deleting a course removes its preferences and cursor.
- End-to-end encrypted rooms are detected and refused with a clear notice
  instead of an empty chat.
- `course_chat::redact_own()` is replaced by `course_chat::redact()`.

## 0.3.0 (2026-10-30)

- Reactions: react to messages with any emoji, see who reacted, remove own
  reactions. Reaction and deletion events are part of history and updates.
- Replies with quote: reply to a message, the quote jumps to the original.
- Delete own messages, attachments and reactions (capability
  `block/matrixchat:deleteown`), with confirmation.
- Moodle notifications: a scheduled task (every 10 minutes) sends one
  notification per course and run to participants about new messages
  (message provider `newmessage`, admin switch, user preferences apply).
  New table `block_matrixchat_cursors`.
- Lightbox for images instead of opening a new tab.
- Composer layout: send button aligned with the input, "more" menu placeholder
  next to it and in the header (empty for now).
- The message text is highlighted on hover and keyboard focus while the
  rounded action bar is shown; only date separators draw lines; the log no
  longer traps page scrolling at its edges.
- Date separators say "Today" and "Yesterday".

## 0.2.0 (2026-10-30)

Phase 2:

- Images and files: upload from the composer (or the header in the wide
  layout) straight to the Matrix media repository, display through an
  authenticated media proxy (`media.php`) that only serves media referenced
  by events of the course room. New capability `block/matrixchat:upload`,
  settings for maximum size and allowed file types.
- Emoji picker (core `core/emoji/picker`) in the composer.
- Read marker: "Unread messages" line on load, read receipts sent when the
  newest message is visible.

## 0.1.0 (2026-10-29)

Phase 1 (MVP):

- Course page block bound to the course's Matrix room via core communication.
- Message history with infinite scroll, day separators and sender grouping.
- Text messages with optimistic rendering and retry.
- Polling for new messages with visibility handling and exponential backoff.
- Narrow and wide layouts through CSS container queries.
- Access, empty and error states; capabilities; admin and instance settings.
- Privacy provider, PHPUnit and Behat tests, GitHub Actions CI.
