# Integration notes: block_matrixchat and the Moodle Matrix provider

Findings from the Moodle 4.5.15 source (`communication/`,
`communication/provider/matrix/`) and from a local Synapse, checked on
2026-10-29. These are the facts the implementation relies on. Re-verify the
items marked *version-sensitive* when the client upgrades to Moodle 5.x.

## 1. Preconditions (SPEC section 3.7)

| # | Question | Finding |
|---|----------|---------|
| 1 | Is the homeserver Synapse with the admin API? | Confirmed by the client (November 2026): Synapse, admin API available. The local dev server is `matrixdotorg/synapse:latest`; `POST /_synapse/admin/v1/users/{userId}/login` works with the admin token the provider already stores. The block needs this endpoint: there is no standard Matrix way to act on behalf of a user without their password or an application service. Dendrite and Conduit do not offer it. |
| 2 | Are course rooms end-to-end encrypted? | No. `communication_feature::create_chat_room()` calls `createRoom` with `preset: private_chat`, `visibility: private` and an empty `initial_state`, so no `m.room.encryption` event is set. Synapse's default `encryption_enabled_by_default_for_room_type` is `off`. If the client's Synapse sets it to `invite` or `all`, the rooms become encrypted and this block cannot read them. The client's E2EE status is still unclear, so the block checks it: the membership check reads `GET /rooms/{room}/state/m.room.encryption/` (404 = not encrypted) and refuses an encrypted room with `error:encrypted` before reading or sending anything (see 3.8). **The operator should still confirm the setting.** |
| 3 | Force join or invite? | **Invite.** `communication_feature::add_registered_matrix_user_to_room()` calls the Synapse admin endpoint `join` feature `invite_member_to_room_v1`, which invites. Users stay in membership state `invite` until a client joins. The block therefore accepts the invitation on first use: `GET /joined_rooms`, and if the course room is missing, `POST /join/{roomId}` with the user's token. The result is cached in the session for ten minutes. |
| 4 | Where is the Matrix id stored? | Custom user profile field, shortname from `communication_matrix | matrixuserid_field` (default `matrixuserid`, category "Communication"), created by `matrix_user_manager::create_matrix_user_profile_fields()`. Read through `matrix_user_manager::get_matrixid_from_moodle()`. The field is hidden and locked. The block batches reverse lookups (Matrix id to user) with one query on `user_info_data`. |
| 5 | Is the subsystem experimental in 4.5? | Yes: `enablecommunicationsubsystem` lives in *Development > Experimental* (`admin/settings/development.php`). It is off by default and must be enabled. `communication_feature::is_configured()` additionally requires homeserver URL, access token and Element URL to be set. *Version-sensitive:* check `moodledev.io` upgrade notes for 5.x before the client upgrade. |

## 2. Core API used

- `\core_communication\api::load_by_instance(context, 'core_course', 'coursecommunication', $courseid, 'communication_matrix')`
  then `->get_processor()` (null when the course has no provider),
  `$processor->is_instance_active()`, `$processor->get_room_provider()`
  (a `communication_matrix\communication_feature`) and `->get_room_id()`.
  Only `local/room_resolver.php` touches these classes.
- `\core_communication\api::is_available()` and
  `\core_communication\processor::is_provider_available('communication_matrix')`.
- `communication_matrix\matrix_user_manager::get_matrixid_from_moodle()`.
- Settings reused from the provider: `matrixhomeserverurl`, `matrixaccesstoken`.
  Nothing is duplicated in the block.
- Group rooms (`groupcommunication` instance type) exist since 4.4 but are
  not used by the block (Q6 default: course room only).

Core creates a user on the homeserver through the admin API with the Moodle
username as localpart and the full name as display name
(`communication_feature::create_members()`). This happens in an adhoc task
after enrolment, so a freshly enrolled user may have no Matrix id for a few
minutes; the block shows "The chat is being set up" in that case.

## 3. Deviations from SPEC section 3

### 3.1 Updates use `/messages?dir=f`, not `/sync`

The spec suggests `/sync` with a per-user `since` token cached in MUC. The
implementation uses the pagination token of the newest page instead:

- `get_messages` without a cursor returns `since` = the `start` token of the
  backwards page, which is the position of the newest event.
- `get_updates(since)` calls `GET /rooms/{roomId}/messages?dir=f&from={since}`
  with a filter on `m.room.message` and returns the new `end` token.

Reasons: it is stateless on the server (no cached sync tokens, nothing to
purge), it is cheaper on Synapse than an initial sync per user, and the
events arrive in the same shape as the history so there is one formatter.
The cursor is opaque to the browser and validated against a strict pattern;
it is not a room id or an access token. The external function interface does
not change if `/sync` with long polling is introduced later.

### 3.2 Membership via join, not via state lookup

See precondition 3. The membership flag is kept in a session cache so the
`joined_rooms` call happens once per ten minutes per room and user.

### 3.3 Token cache

`usertokens` is an application cache keyed by Moodle user id, value
`{token (encrypted with \core\encryption), expires, matrixuserid}`. The entry
expires five minutes before the Synapse `valid_until_ms`. A `401` or
`M_UNKNOWN_TOKEN` answer drops the entry and retries the call once. The admin
setting *User token lifetime* (default 24 h) controls `valid_until_ms`.

### 3.4 Media

Synapse serves media only with an access token (authenticated media, spec
1.11, `/_matrix/client/v1/media/...`). `media.php` resolves the course room,
fetches the referenced event with the user's token (`GET /rooms/{room}/event/{id}`,
which Synapse refuses for rooms the user is not in), checks that the event's
`url` or `info.thumbnail_url` equals the requested `mxc://` URI and only then
streams `/download` or `/thumbnail`. Legacy `/_matrix/media/v3/...` endpoints
are used when the server answers `M_UNRECOGNIZED`. Verified media are
remembered per session for an hour.

Uploads go to `POST /_matrix/media/v3/upload` with the user's token, then an
`m.image` (with `info.w/h` from `getimagesize`) or `m.file` event is sent
with the same transaction id mechanism as text. The size limit is
`min(plugin setting, $CFG->maxbytes, homeserver m.upload.size)`.

### 3.5 Read marker

`GET /user/{id}/rooms/{room}/account_data/m.fully_read` provides the event id
shown as the "Unread messages" line; `POST /rooms/{room}/read_markers` sets
both `m.fully_read` and `m.read`, so Element shows the same read state.

### 3.6 Reactions, replies, deletions

The history filter includes `m.reaction` and `m.room.redaction`. Since spec
1.7 servers no longer bundle annotations, so the browser aggregates reactions
itself from the events of the loaded pages; reactions of messages not loaded
yet are kept until the message appears. Replies use `m.relates_to.m.in_reply_to`
without the deprecated reply fallback; the quote is built server-side when the
replied-to message is in the same page, otherwise from the DOM. Deletion is a
redaction (`PUT /rooms/{room}/redact/{event}/{txn}`). The block reads the event
first (`GET /event`): its own events need `block/matrixchat:deleteown`;
`m.room.message` events of others need `block/matrixchat:deleteany`
(moderation), reactions of others are never deleted. The redaction always runs
with the acting user's token. On the server the room power levels set by core
(`redact: 50`) apply: members may redact their own events, and core gives users
with `communication/matrix:moderator` the level 51
(`matrix_constants::POWER_LEVEL_MOODLE_MODERATOR`, synced by
`communication_feature::set_matrix_power_levels()`), which is enough to redact
events of others. A 403 on a moderation redaction becomes
`error:moderationforbidden`. Each deletion triggers
`\block_matrixchat\event\message_deleted` (`other.moderated`, `relateduserid`
= author when known). Redacted
messages arrive as `m.room.message` with empty content and
`unsigned.redacted_because`; redacted reactions as `m.reaction` with empty
content.

### 3.7 Notifications

`task\notify_new_messages` reads each course room with the **admin token**
(the admin account created the room and is joined) forwards from a cursor
stored in `block_matrixchat_cursors`. The first run per room only stores the
current position. One Moodle notification per course and run goes to every
active participant with `block/matrixchat:view` except the authors of the
new messages and the users who turned this course chat off with the bell in
the header (user preference `block_matrixchat_notify_<courseid>` = `0`, stored
only when off; removed by an observer of `course_deleted` together with the
cursor).

### 3.8 End-to-end encrypted rooms

The block works on the server side and cannot decrypt Megolm events, so it
does not support encrypted rooms. `course_chat::ensure_membership()` checks the
`m.room.encryption` state event together with the membership; an unencrypted
room is cached in the session like the membership, an encrypted one is
re-checked on every call (encryption cannot be turned off again). The block
then shows a permanent notice pointing to a Matrix app. Without this check an
encrypted room would look empty (`m.room.encrypted` events are not in the
filter) and plain-text posts would end up in an encrypted room.

## 4. Synapse behaviour worth knowing

- `/messages` includes `end` even on the first page of a short room. The start
  of the room is detected by an empty page. With a `types` filter Synapse
  applies the filter in SQL, so an empty page really means "no more messages".
- Events sent with the user's token carry `unsigned.transaction_id`; the JS
  uses it to match optimistic messages with polled ones.
- Bundled edits arrive as `unsigned.m.relations.m.replace` with the full
  replacement event (spec v1.7); the formatter applies `m.new_content`.
- The rate limits of a default Synapse (`rc_message`, `rc_joins`) are low. The
  local dev config raises them; production operators should expect roughly
  one `/messages` request per open course page every poll interval.

## 5. Local development setup

Run a Synapse next to Moodle (e.g. `matrixdotorg/synapse` in the same Docker
network), register an admin user with `register_new_matrix_user --admin`, log
in once to obtain the admin access token and configure the Matrix provider:
`enablecommunicationsubsystem=1`, `communication_matrix | matrixhomeserverurl`
(the URL Moodle can reach, e.g. `http://synapse:8008`), `matrixhomeservername`
(the Synapse `server_name`), `matrixaccesstoken`, `matrixelementurl`.

Create a course with the Matrix provider selected, enrol users and run
`php admin/cli/adhoc_task.php --execute` to create the room and the Matrix
accounts. Raise Synapse's `rc_*` rate limits for development.

The AMD modules are built with Moodle's grunt
(`node_modules/.bin/grunt amd --root=blocks/matrixchat` from the Moodle root);
grunt does not follow symlinked plugin directories.

## 6. Open points for the client

The client answered SPEC section 13 in November 2026. Still open: the
operator's confirmation that course rooms are not encrypted (the block refuses
encrypted rooms, see 3.8) and test access to the client's homeserver.
