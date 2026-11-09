# Deviations from the Figma design

The Figma screens show a 1:1 chat ("Maria Mustermann"); the block renders the
course room, which is a group. Every deviation below has a reason and, where
one exists, the client question from SPEC section 13. Rows marked "client
decision" follow the client's answers and UI feedback of November 2026.

| Area | Figma | Implementation | Reason / question |
|------|-------|----------------|-------------------|
| Header | Avatar of one person with a badge, name, image/attachment/emoji icons, "•••" | Room avatar (group icon), room name, member count and a bell that turns the notifications of this course chat on or off. No badge, no "•••", no tools. | Client decision: room name and member count, badge hidden, menus hidden until their content is defined, all tools in the composer as in Element. The bell implements individually configurable notifications. |
| Block title | "Mein Chat" above the narrow variant only | Moodle block title ("My chat" / "Mein Chat", configurable per instance). Visually hidden in the wide layout, still announced to screen readers. | The block header is rendered by the theme; hiding it per layout is done with a container query. |
| Message styles | Two styles: full width without avatar, indented with avatar | Every message with avatar and name, own messages included; grouped within five minutes. Admin setting "Own messages on the right" mirrors own messages. | Client decision: own messages are found faster with the own avatar; alternate sides optional. |
| Sender name | Not shown for the person with the avatar | Name shown on the first message of a group | Required in a group room and for accessibility. |
| Date separator | `12.02.2024` | "Today" and "Yesterday", older days as localised date via `userdate()` (`strftimedate`), e.g. "12. Februar 2024" in German | Locale rules; exact `dd.mm.yyyy` can be set in the language customisation if wanted. |
| Time of message | Not shown | Small time label next to the sender name | Needed to make grouping understandable; BITV benefits from a `<time>` element. |
| Composer | Textarea with "^" and SENDEN on its own row; header icons for image, attachment, emoji | One row as in Element: the input, the emoji button, a single attach button for images and files (hidden without `block/matrixchat:upload`) and a round send button with a paper plane icon instead of the word SENDEN. The input grows with the text up to a maximum height, the buttons stay on its last line. Same in every layout; the buttons are more compact in a narrow block. No "^" chevron. | Client decision: send, emoji and attach in one row with the input, send as an icon. The chevron is left out because the input grows on its own (up to about eight lines); in the narrow block the space goes to the text instead. Everybody may upload within the size and type limits. |
| Composer "•••" | Shown next to SENDEN | Not rendered | Client decision: menus hidden until their content is defined. |
| Layout switch | Two separate screens | One block that switches at 600 px of its own width using a CSS container query | Boost Union regions have different widths independent of the viewport. |
| Colours and fonts | Client branding (custom font, blue lines) | Bootstrap CSS variables only (`--bs-primary`, `--bs-border-color`, ...) with Bootstrap 4 fallbacks | Branding lives in the client's Boost Union SCSS; the plugin must stay generic for the Plugins directory. |
| Scroll area | Fixed, roughly 520 px tall | 520 px in side regions, 70 vh in content regions, configurable per instance | SPEC section 6. |
| Loading older messages | Not in the design | Infinite scroll upwards with a spinner | SPEC section 5.2. |
| New messages while scrolled up | Not in the design | "New messages" pill at the bottom of the log | SPEC section 5.2. |
| Failed message | Not in the design | "Could not be sent. Retry" under the message | SPEC section 5.3. |
| Attachments | Not in the design | Images as thumbnails (max 320 px high) opening in a full screen viewer with sender, date, download and navigation through the images of the loaded history; files as a bordered download link with name and size | Phase 2. |
| Reactions, replies, deletion | Not in the design | Hover/focus action bar in a rounded pill (react, reply, delete); the hovered text gets a rounded highlight; reaction pills under the message; quote block above replies that jumps to the original; deletion with confirmation shows "Message deleted" | Client decision: time and hover actions are wanted. Everybody deletes own messages, course instructors also those of others (moderation). |
| Unread marker | Not in the design | Red "Unread messages" line before the first unread message; the list opens scrolled to it | Phase 2 read marker. Other people's read receipts are not shown (no design). |
| Course header region (Boost Union) | — | Not supported | The region is too narrow and has no height; documented in README. |
