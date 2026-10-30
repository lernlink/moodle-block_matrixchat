# Deviations from the Figma design

The Figma screens show a 1:1 chat ("Maria Mustermann"); the block renders the
course room, which is a group. Every deviation below has a reason and, where
one exists, the client question from SPEC section 13.

| Area | Figma | Implementation | Reason / question |
|------|-------|----------------|-------------------|
| Header | Avatar of one person with a badge, name, "•••" | Room avatar (group icon), room name, member count, disabled "•••" button. No badge. | Group room (Q2). Badge meaning unknown (Q4). Menu content unknown (Q5): the button exists, is disabled and labelled "More actions". |
| Block title | "Mein Chat" above the narrow variant only | Moodle block title ("My chat" / "Mein Chat", configurable per instance). Visually hidden in the wide layout, still announced to screen readers. | The block header is rendered by the theme; hiding it per layout is done with a container query. |
| Message styles | Two styles: full width without avatar, indented with avatar | Own messages: full width, light background, no avatar. Others: avatar + name, grouped within five minutes. | Q3 default. |
| Sender name | Not shown for the person with the avatar | Name shown on the first message of a group | Required in a group room and for accessibility. |
| Date separator | `12.02.2024` | Localised date via `userdate()` (`strftimedate`), e.g. "12. Februar 2024" in German | Locale rules; exact `dd.mm.yyyy` can be set in the language customisation if wanted. |
| Time of message | Not shown | Small time label next to the sender name | Needed to make grouping understandable; BITV benefits from a `<time>` element. |
| Composer | Textarea with "^" and SENDEN; icons for image, attachment, emoji | Textarea, "^" expands the composer height (Q5 default), SEND button, image and file buttons (hidden for users without `block/matrixchat:upload`), emoji button opening the core emoji picker above the composer. In the wide layout the three icons sit in the header as designed. | Q8 default: everybody may upload within the size and type limits. |
| Composer "•••" | Shown next to SENDEN | Disabled button next to SEND; SEND is aligned with the right edge of the input, the "^" and "•••" buttons form a column to the right. | Q5: content to be defined. |
| Layout switch | Two separate screens | One block that switches at 600 px of its own width using a CSS container query | Boost Union regions have different widths independent of the viewport. |
| Colours and fonts | Client branding (custom font, blue lines) | Bootstrap CSS variables only (`--bs-primary`, `--bs-border-color`, ...) with Bootstrap 4 fallbacks | Branding lives in the client's Boost Union SCSS; the plugin must stay generic for the Plugins directory. |
| Scroll area | Fixed, roughly 520 px tall | 520 px in side regions, 70 vh in content regions, configurable per instance | SPEC section 6. |
| Loading older messages | Not in the design | Infinite scroll upwards with a spinner | SPEC section 5.2. |
| New messages while scrolled up | Not in the design | "New messages" pill at the bottom of the log | SPEC section 5.2. |
| Failed message | Not in the design | "Could not be sent. Retry" under the message | SPEC section 5.3. |
| Attachments | Not in the design | Images as thumbnails (max 320 px high) opening in a lightbox; files as a bordered download link with name and size | Phase 2. |
| Reactions, replies, deletion | Not in the design | Hover/focus action bar (react, reply, delete own); reaction pills under the message; quote block above replies that jumps to the original; deletion with confirmation shows "Message deleted" | Phase 3, Q9 partly: own messages only, no moderation. |
| Unread marker | Not in the design | Red "Unread messages" line before the first unread message; the list opens scrolled to it | Phase 2 read marker. Other people's read receipts are not shown (no design). |
| Course header region (Boost Union) | — | Not supported | The region is too narrow and has no height; documented in README. |
