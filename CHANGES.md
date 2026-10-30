# Changelog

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
  next to it and in the header (empty until the client defines its content).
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
