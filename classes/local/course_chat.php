<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace block_matrixchat\local;

/**
 * The course chat as seen by one user: access checks and room operations.
 *
 * The block and the external functions both go through this class. Status
 * checks ({@see get_status()}) never contact the homeserver so that they can
 * run during page rendering; everything else does.
 *
 * @package    block_matrixchat
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_chat {
    /** @var string The user may use the chat. */
    public const STATUS_OK = 'ok';
    /** @var string The course has no usable Matrix room. */
    public const STATUS_NOTCONFIGURED = 'notconfigured';
    /** @var string The user may not view the chat. */
    public const STATUS_NOACCESS = 'noaccess';
    /** @var string The user is not an enrolled participant (e.g. admin). */
    public const STATUS_NOTENROLLED = 'notenrolled';
    /** @var string The user has no Matrix account yet. */
    public const STATUS_NOMATRIXUSER = 'nomatrixuser';

    /** @var string Pagination tokens from Synapse and other servers: opaque, printable, bounded. */
    public const CURSOR_PATTERN = '/^[A-Za-z0-9._~:\-]{1,512}$/';
    /** @var string Event ids: "$" followed by base64url characters, or the legacy "$localpart:server" form. */
    public const EVENTID_PATTERN = '/^\$[A-Za-z0-9._~:\-]{1,255}$/';
    /** @var int Hard upper bound of events per page. */
    public const MAX_PAGE_SIZE = 100;
    /** @var int Default page size when the setting is unset. */
    public const DEFAULT_PAGE_SIZE = 30;
    /** @var int Default maximum message length when the setting is unset. */
    public const DEFAULT_MAX_MESSAGE_LENGTH = 4000;

    /** @var array RoomEventFilter limiting history to messages, reactions and redactions. */
    public const EVENT_FILTER = ['types' => ['m.room.message', 'm.reaction', 'm.room.redaction']];
    /** @var int Maximum length of a reaction key. */
    public const MAX_REACTION_LENGTH = 32;

    /** @var room|null The resolved room (lazy). */
    protected ?room $room = null;
    /** @var bool Whether the room has been resolved. */
    protected bool $roomresolved = false;
    /** @var string|null Matrix id of the user (lazy). */
    protected ?string $matrixuserid = null;
    /** @var bool Whether the Matrix id has been resolved. */
    protected bool $matrixuseridresolved = false;
    /** @var matrix_client|null The Matrix client (lazy). */
    protected ?matrix_client $client = null;
    /** @var token_manager|null The token manager (lazy). */
    protected ?token_manager $tokenmanager = null;
    /** @var array|null Joined members keyed by Matrix id (lazy). */
    protected ?array $members = null;

    /**
     * Constructor.
     *
     * @param \stdClass $course The course record.
     * @param \context_course $context The course context.
     * @param \stdClass $user The user acting on the chat.
     * @param matrix_client|null $client Optional Matrix client (tests inject a mocked one).
     */
    public function __construct(
        /** @var \stdClass The course. */
        protected \stdClass $course,
        /** @var \context_course The course context. */
        protected \context_course $context,
        /** @var \stdClass The acting user. */
        protected \stdClass $user,
        ?matrix_client $client = null,
    ) {
        $this->client = $client;
    }

    /**
     * Create an instance for a course and the current user.
     *
     * @param int $courseid The course id.
     * @param \stdClass|null $user The user, defaults to $USER.
     * @return self
     */
    public static function for_course(int $courseid, ?\stdClass $user = null): self {
        global $USER;
        $course = get_course($courseid);
        $context = \context_course::instance($course->id);
        return new self($course, $context, $user ?? $USER);
    }

    /**
     * The course record.
     *
     * @return \stdClass
     */
    public function get_course(): \stdClass {
        return $this->course;
    }

    /**
     * The course context.
     *
     * @return \context_course
     */
    public function get_context(): \context_course {
        return $this->context;
    }

    /**
     * The room bound to the course, or null when there is none.
     *
     * @return room|null
     */
    public function get_room(): ?room {
        if (!$this->roomresolved) {
            $this->room = room_resolver::get_course_room((int) $this->course->id, $this->context);
            $this->roomresolved = true;
        }
        return $this->room;
    }

    /**
     * The Matrix id of the user, or null when the provider has not created one yet.
     *
     * @return string|null
     */
    public function get_matrix_userid(): ?string {
        if (!$this->matrixuseridresolved) {
            $this->matrixuserid = user_mapper::get_matrix_userid((int) $this->user->id);
            $this->matrixuseridresolved = true;
        }
        return $this->matrixuserid;
    }

    /**
     * The user as a message sender, for messages the browser shows before the server confirms them.
     *
     * Same shape as the sender of formatted messages, so grouping and avatars match.
     *
     * @return array{matrixid: string, userid: int, name: string, avatarurl: string}
     */
    public function get_self_sender(): array {
        global $PAGE;
        $picture = new \user_picture($this->user);
        $picture->size = user_mapper::AVATAR_SIZE;
        return [
            'matrixid' => (string) $this->get_matrix_userid(),
            'userid' => (int) $this->user->id,
            'name' => fullname($this->user, has_capability('moodle/site:viewfullnames', $this->context, $this->user)),
            'avatarurl' => $picture->get_url($PAGE)->out(false),
        ];
    }

    /**
     * Whether the user may post.
     *
     * @return bool
     */
    public function can_post(): bool {
        return has_capability('block/matrixchat:post', $this->context, $this->user);
    }

    /**
     * Whether the user may upload files.
     *
     * @return bool
     */
    public function can_upload(): bool {
        return has_capability('block/matrixchat:upload', $this->context, $this->user);
    }

    /**
     * Whether the user may edit their own text messages.
     *
     * @return bool
     */
    public function can_edit_own(): bool {
        return has_capability('block/matrixchat:post', $this->context, $this->user)
            && has_capability('block/matrixchat:editown', $this->context, $this->user);
    }

    /**
     * Whether the user may delete their own messages.
     *
     * @return bool
     */
    public function can_delete_own(): bool {
        return has_capability('block/matrixchat:deleteown', $this->context, $this->user);
    }

    /**
     * Determine the state of the chat for the user without contacting the homeserver.
     *
     * @return string One of the STATUS_* constants.
     */
    public function get_status(): string {
        if ($this->get_room() === null) {
            return self::STATUS_NOTCONFIGURED;
        }
        if (!has_capability('block/matrixchat:view', $this->context, $this->user)) {
            return self::STATUS_NOACCESS;
        }
        if (!is_enrolled($this->context, $this->user, '', true)) {
            return self::STATUS_NOTENROLLED;
        }
        if ($this->get_matrix_userid() === null) {
            return self::STATUS_NOMATRIXUSER;
        }
        return self::STATUS_OK;
    }

    /**
     * Throw unless the user may use the chat.
     *
     * @param string $capability Additional capability to require, e.g. block/matrixchat:post.
     * @throws chat_exception
     */
    public function require_access(string $capability = 'block/matrixchat:view'): void {
        $status = $this->get_status();
        switch ($status) {
            case self::STATUS_OK:
                break;
            case self::STATUS_NOTCONFIGURED:
                throw new chat_exception(chat_exception::NOTCONFIGURED);
            case self::STATUS_NOTENROLLED:
                throw new chat_exception(chat_exception::NOTENROLLED);
            case self::STATUS_NOMATRIXUSER:
                throw new chat_exception(chat_exception::NOMATRIXUSER);
            default:
                throw new chat_exception(chat_exception::NOACCESS);
        }
        if ($capability !== 'block/matrixchat:view' && !has_capability($capability, $this->context, $this->user)) {
            throw new chat_exception(chat_exception::NOACCESS);
        }
    }

    /**
     * Load the newest page of history, or the page before a cursor.
     *
     * @param string|null $before Cursor returned as "before" by a previous call, or null for the newest page.
     * @param int $limit Page size (0 = admin setting).
     * @return array With keys "messages" (oldest first), "before" (cursor or null), "since" (cursor or null).
     * @throws chat_exception
     */
    public function fetch_history(?string $before, int $limit = 0): array {
        $this->require_access();
        $before = $this->validate_cursor($before);
        $limit = $this->normalise_limit($limit);
        $room = $this->get_room();

        $page = $this->call_as_user(fn(string $token): array => $this->get_client()->get_room_messages(
            $token,
            $room->roomid,
            'b',
            $before,
            $limit,
            self::EVENT_FILTER,
        ));

        // A backwards page comes newest first. The formatter sorts by the second and keeps the order of
        // its input for events of the same second, so hand them over oldest first, in the order of the room.
        return $this->get_formatter()->format_page(array_reverse($page['chunk'])) + [
            // The start of the room is reached when a page comes back empty; the spec also allows
            // servers to omit "end" in that case.
            'before' => empty($page['chunk']) ? null : $page['end'],
            // The "start" of a backwards page is the position of the newest event, the cursor for updates.
            'since' => $before === null ? $page['start'] : null,
        ];
    }

    /**
     * Load events newer than a cursor.
     *
     * @param string $since Cursor from {@see fetch_history()} or a previous call.
     * @return array With keys "messages" (oldest first) and "since" (new cursor).
     * @throws chat_exception
     */
    public function fetch_updates(string $since): array {
        $this->require_access();
        $since = $this->validate_cursor($since);
        if ($since === null) {
            throw new chat_exception(chat_exception::INVALIDCURSOR);
        }
        $room = $this->get_room();

        $page = $this->call_as_user(fn(string $token): array => $this->get_client()->get_room_messages(
            $token,
            $room->roomid,
            'f',
            $since,
            self::MAX_PAGE_SIZE,
            self::EVENT_FILTER,
        ));

        return $this->get_formatter()->format_page($page['chunk']) + [
            'since' => $page['end'] ?? $since,
        ];
    }

    /**
     * Send a plain text message.
     *
     * @param string $body The message text.
     * @param string $txnid Client transaction id (alphanumeric, makes retries idempotent).
     * @param string|null $replyto Event id of the message this one replies to, if any.
     * @return string The event id.
     * @throws chat_exception
     */
    public function send_text(string $body, string $txnid, ?string $replyto = null): string {
        $this->require_access('block/matrixchat:post');

        $body = $this->normalise_body($body);
        $content = ['msgtype' => 'm.text', 'body' => $body];
        if ($replyto !== null && $replyto !== '') {
            $this->validate_eventid($replyto);
            $content['m.relates_to'] = ['m.in_reply_to' => ['event_id' => $replyto]];
        }
        $room = $this->get_room();

        return $this->call_as_user(fn(string $token): string => $this->get_client()->send_message(
            $token,
            $room->roomid,
            $txnid,
            $content,
        ));
    }

    /**
     * Replace the text of an own message.
     *
     * Only the author can edit, and only plain text messages: Matrix itself ignores edits by anybody else.
     * The edit is a new event that points at the original (m.replace); a reply stays a reply.
     *
     * @param string $eventid The message to edit.
     * @param string $body The new text.
     * @param string $txnid Client transaction id.
     * @return string The id of the edit event.
     * @throws chat_exception
     */
    public function edit_text(string $eventid, string $body, string $txnid): string {
        $this->require_access('block/matrixchat:post');
        $this->require_access('block/matrixchat:editown');
        $body = $this->normalise_body($body);

        $event = $this->fetch_event($eventid);
        $own = ($event['sender'] ?? null) === $this->get_matrix_userid();
        if (!$own || !event_formatter::is_editable_event($event)) {
            throw new chat_exception(chat_exception::NOTEDITABLE);
        }

        $content = [
            'msgtype' => 'm.text',
            // Clients that do not know edits show this fallback.
            'body' => '* ' . $body,
            'm.new_content' => ['msgtype' => 'm.text', 'body' => $body],
            'm.relates_to' => ['rel_type' => 'm.replace', 'event_id' => $eventid],
        ];
        $room = $this->get_room();

        return $this->call_as_user(fn(string $token): string => $this->get_client()->send_message(
            $token,
            $room->roomid,
            $txnid,
            $content,
        ));
    }

    /**
     * Normalise line breaks of a message text and check that it is neither empty nor too long.
     *
     * @param string $body The text as typed.
     * @return string
     * @throws chat_exception
     */
    protected function normalise_body(string $body): string {
        $body = trim(str_replace(["\r\n", "\r"], "\n", $body));
        if ($body === '') {
            throw new chat_exception(chat_exception::EMPTYMESSAGE);
        }
        $maxlength = self::get_max_message_length();
        if (\core_text::strlen($body) > $maxlength) {
            throw new chat_exception(chat_exception::MESSAGETOOLONG, $maxlength);
        }
        return $body;
    }

    /**
     * React to a message with an emoji.
     *
     * @param string $eventid The message reacted to.
     * @param string $key The reaction, usually a single emoji.
     * @param string $txnid Client transaction id.
     * @return string The id of the reaction event.
     * @throws chat_exception
     */
    public function react(string $eventid, string $key, string $txnid): string {
        $this->require_access('block/matrixchat:post');
        $this->validate_eventid($eventid);
        $key = trim($key);
        if ($key === '' || \core_text::strlen($key) > self::MAX_REACTION_LENGTH || preg_match('/[\p{C}<>&"]/u', $key)) {
            throw new chat_exception(chat_exception::INVALIDREACTION);
        }
        $room = $this->get_room();
        return $this->call_as_user(fn(string $token): string => $this->get_client()->send_event(
            $token,
            $room->roomid,
            'm.reaction',
            $txnid,
            ['m.relates_to' => ['rel_type' => 'm.annotation', 'event_id' => $eventid, 'key' => $key]],
        ));
    }

    /**
     * Delete (redact) an event of the course room.
     *
     * Own messages, attachments and reactions need block/matrixchat:deleteown. Messages and attachments of
     * other participants need block/matrixchat:deleteany (chat moderation) and a Matrix power level that
     * allows redactions, which core grants to users with communication/matrix:moderator.
     *
     * @param string $eventid The event to delete.
     * @param string $txnid Client transaction id.
     * @return string The id of the redaction event.
     * @throws chat_exception
     */
    public function redact(string $eventid, string $txnid): string {
        $this->require_access();
        $event = $this->fetch_event($eventid);
        $own = ($event['sender'] ?? null) === $this->get_matrix_userid();
        if ($own) {
            $this->require_access('block/matrixchat:deleteown');
        } else if (!$this->can_delete_any() || ($event['type'] ?? null) !== 'm.room.message') {
            // Moderation covers messages and attachments only, not the reactions of others.
            throw new chat_exception(chat_exception::NOTOWNEVENT);
        }

        $room = $this->get_room();
        try {
            $redactionid = $this->call_as_user(fn(string $token): string => $this->get_client()->redact_event(
                $token,
                $room->roomid,
                $eventid,
                $txnid,
            ));
        } catch (matrix_api_exception $e) {
            if (!$own && $e->is_forbidden()) {
                throw new chat_exception(chat_exception::MODERATIONFORBIDDEN, null, $e->getMessage());
            }
            throw $e;
        }

        $this->log_deletion($event, $own);
        return $redactionid;
    }

    /**
     * Trigger the message_deleted event for the Moodle log.
     *
     * @param array $event The deleted Matrix event.
     * @param bool $own Whether the user deleted an own event.
     */
    protected function log_deletion(array $event, bool $own): void {
        $sender = (string) ($event['sender'] ?? '');
        $author = (new user_mapper($this->context, false))->resolve([$sender])[$sender] ?? null;
        $params = [
            'context' => $this->context,
            'userid' => (int) $this->user->id,
            'courseid' => (int) $this->course->id,
            'other' => [
                'eventid' => (string) ($event['event_id'] ?? ''),
                'eventtype' => (string) ($event['type'] ?? ''),
                'moderated' => !$own,
            ],
        ];
        if ($author !== null) {
            $params['relateduserid'] = $author['userid'];
        }
        \block_matrixchat\event\message_deleted::create($params)->trigger();
    }

    /**
     * Whether the user may delete messages of other participants (chat moderation).
     *
     * @return bool
     */
    public function can_delete_any(): bool {
        return has_capability('block/matrixchat:deleteany', $this->context, $this->user);
    }

    /**
     * Send an event with arbitrary message content (e.g. an image or a file).
     *
     * @param array $content The m.room.message content.
     * @param string $txnid Client transaction id.
     * @return string The event id.
     * @throws chat_exception
     */
    public function send_content(array $content, string $txnid): string {
        $this->require_access('block/matrixchat:post');
        $room = $this->get_room();
        return $this->call_as_user(fn(string $token): string => $this->get_client()->send_message(
            $token,
            $room->roomid,
            $txnid,
            $content,
        ));
    }

    /**
     * Fetch a single event of the course room.
     *
     * @param string $eventid The event id.
     * @return array The raw event.
     * @throws chat_exception
     */
    public function fetch_event(string $eventid): array {
        $this->require_access();
        $this->validate_eventid($eventid);
        $room = $this->get_room();
        return $this->call_as_user(fn(string $token): array => $this->get_client()->get_event(
            $token,
            $room->roomid,
            $eventid,
        ));
    }

    /**
     * Download a media item as the user.
     *
     * @param string $server Server part of the mxc URI.
     * @param string $mediaid Media id part of the mxc URI.
     * @param bool $thumb Whether to download a thumbnail.
     * @return \Psr\Http\Message\ResponseInterface
     * @throws chat_exception
     */
    public function download_media(string $server, string $mediaid, bool $thumb): \Psr\Http\Message\ResponseInterface {
        $this->require_access();
        return $this->call_as_user(fn(string $token) => $this->get_client()->download_media(
            $token,
            $server,
            $mediaid,
            $thumb ? media_manager::THUMB_WIDTH : null,
            $thumb ? media_manager::THUMB_HEIGHT : null,
        ));
    }

    /**
     * Upload content to the media repository as the user.
     *
     * @param string $content Raw file content.
     * @param string $mimetype Content type.
     * @param string $filename File name.
     * @return string The mxc URI.
     * @throws chat_exception
     */
    public function upload_media(string $content, string $mimetype, string $filename): string {
        $this->require_access('block/matrixchat:post');
        return $this->call_as_user(fn(string $token): string => $this->get_client()->upload_media(
            $token,
            $content,
            $mimetype,
            $filename,
        ));
    }

    /**
     * Upload limit announced by the homeserver, cached for an hour.
     *
     * @return int|null Bytes, or null when unknown.
     */
    public function get_upload_limit(): ?int {
        $cache = \cache::make('block_matrixchat', 'uploadlimit');
        $key = md5($this->get_client()->get_server_url());
        $cached = $cache->get($key);
        if (is_int($cached)) {
            return $cached > 0 ? $cached : null;
        }
        try {
            $limit = $this->call_as_user(fn(string $token): ?int => $this->get_client()->get_media_config($token));
        } catch (chat_exception $e) {
            return null;
        }
        $cache->set($key, $limit ?? 0);
        return $limit;
    }

    /**
     * The event id the user has read up to, or null.
     *
     * @return string|null
     */
    public function get_read_marker(): ?string {
        $room = $this->get_room();
        $matrixuserid = $this->get_matrix_userid();
        if ($room === null || $matrixuserid === null) {
            return null;
        }
        try {
            return $this->call_as_user(fn(string $token): ?string => $this->get_client()->get_read_marker(
                $token,
                $matrixuserid,
                $room->roomid,
            ));
        } catch (chat_exception $e) {
            // The marker is a convenience; never fail the chat because of it.
            return null;
        }
    }

    /**
     * Mark the room as read up to an event.
     *
     * @param string $eventid The event id.
     * @throws chat_exception
     */
    public function mark_read(string $eventid): void {
        $this->require_access();
        $this->validate_eventid($eventid);
        $room = $this->get_room();
        $this->call_as_user(function (string $token) use ($room, $eventid): void {
            $this->get_client()->set_read_marker($token, $room->roomid, $eventid);
        });
    }

    /**
     * Validate an event id from the client.
     *
     * @param string $eventid The event id.
     * @throws chat_exception
     */
    protected function validate_eventid(string $eventid): void {
        if (!preg_match(self::EVENTID_PATTERN, $eventid)) {
            throw new chat_exception(chat_exception::INVALIDCURSOR);
        }
    }

    /**
     * Name and member count of the room for the header.
     *
     * @return array{name: string, membercount: int}
     */
    public function get_room_summary(): array {
        $room = $this->get_room();
        return [
            'name' => $room ? $room->name : '',
            'membercount' => count($this->get_members()),
        ];
    }

    /**
     * Joined members of the room, cached for a few minutes.
     *
     * @return array Keyed by Matrix id, see {@see matrix_client::get_joined_members()}.
     */
    public function get_members(): array {
        if ($this->members !== null) {
            return $this->members;
        }
        $room = $this->get_room();
        if ($room === null) {
            return $this->members = [];
        }
        $cache = \cache::make('block_matrixchat', 'roommembers');
        $cached = $cache->get($room->get_cache_key());
        if (is_array($cached)) {
            return $this->members = $cached;
        }
        try {
            $members = $this->call_as_user(fn(string $token): array => $this->get_client()->get_joined_members(
                $token,
                $room->roomid,
            ));
        } catch (chat_exception $e) {
            // The member list is cosmetic; never fail the chat because of it.
            $members = [];
        }
        $cache->set($room->get_cache_key(), $members);
        return $this->members = $members;
    }

    /**
     * Run a callback with the user's access token, making sure the user is in the room.
     *
     * A rejected token is discarded and the call is retried once. This covers the membership check too:
     * it is the first request of a session, so a cached token that the homeserver no longer accepts
     * (sessions revoked by an admin, homeserver replaced) is noticed there.
     *
     * @param callable $callback Receives the token.
     * @return mixed The callback result.
     * @throws chat_exception
     */
    protected function call_as_user(callable $callback) {
        try {
            return $this->call_with_token($callback);
        } catch (matrix_api_exception $e) {
            if (!$e->is_unknown_token()) {
                throw $e;
            }
            $this->get_token_manager()->invalidate((int) $this->user->id);
            return $this->call_with_token($callback);
        }
    }

    /**
     * Get the user's token, check the room membership and run the callback.
     *
     * @param callable $callback Receives the token.
     * @return mixed The callback result.
     * @throws chat_exception
     */
    protected function call_with_token(callable $callback) {
        $token = $this->get_user_token();
        $this->ensure_membership($token);
        return $callback($token);
    }

    /**
     * Access token of the user.
     *
     * @return string
     * @throws chat_exception
     */
    protected function get_user_token(): string {
        $matrixuserid = $this->get_matrix_userid();
        if ($matrixuserid === null) {
            throw new chat_exception(chat_exception::NOMATRIXUSER);
        }
        return $this->get_token_manager()->get_token((int) $this->user->id, $matrixuserid);
    }

    /**
     * Make sure the user has joined the room, accepting a pending invitation, and that the room is not
     * end-to-end encrypted.
     *
     * The result is cached in the session for a few minutes.
     *
     * @param string $token The user's access token.
     * @throws chat_exception When the user is neither joined nor invited, or the room is encrypted.
     */
    protected function ensure_membership(string $token): void {
        $room = $this->get_room();
        $cache = \cache::make('block_matrixchat', 'membership');
        $key = $room->get_cache_key();
        if ($cache->get($key) === true) {
            return;
        }

        $client = $this->get_client();
        try {
            $joined = $client->get_joined_rooms($token);
            if (!in_array($room->roomid, $joined, true)) {
                $client->join_room($token, $room->roomid);
                // Membership changed: drop the cached member list.
                \cache::make('block_matrixchat', 'roommembers')->delete($key);
            }
            $encrypted = $client->is_room_encrypted($token, $room->roomid);
        } catch (matrix_api_exception $e) {
            if ($e->is_forbidden()) {
                throw new chat_exception(chat_exception::NOTMEMBER, null, $e->debuginfo);
            }
            throw $e;
        }
        if ($encrypted) {
            // Moodle cannot decrypt the history, and posting would put plain text into an encrypted room.
            // Not cached: the check is repeated, which costs nothing as the chat is unusable anyway.
            throw new chat_exception(chat_exception::ENCRYPTED);
        }
        $cache->set($key, true);
    }

    /**
     * Validate a pagination cursor from the client.
     *
     * @param string|null $cursor The cursor.
     * @return string|null Null for an empty cursor.
     * @throws chat_exception When the cursor is malformed.
     */
    protected function validate_cursor(?string $cursor): ?string {
        if ($cursor === null || $cursor === '') {
            return null;
        }
        if (!preg_match(self::CURSOR_PATTERN, $cursor)) {
            throw new chat_exception(chat_exception::INVALIDCURSOR);
        }
        return $cursor;
    }

    /**
     * Clamp a requested page size.
     *
     * @param int $limit Requested size, 0 for the admin setting.
     * @return int
     */
    protected function normalise_limit(int $limit): int {
        if ($limit <= 0) {
            $limit = (int) get_config('block_matrixchat', 'pagesize') ?: self::DEFAULT_PAGE_SIZE;
        }
        return max(1, min(self::MAX_PAGE_SIZE, $limit));
    }

    /**
     * Maximum message length from the admin setting.
     *
     * @return int
     */
    public static function get_max_message_length(): int {
        $max = (int) get_config('block_matrixchat', 'maxmessagelength');
        return $max > 0 ? $max : self::DEFAULT_MAX_MESSAGE_LENGTH;
    }

    /**
     * The Matrix client.
     *
     * @return matrix_client
     */
    protected function get_client(): matrix_client {
        if ($this->client === null) {
            $this->client = matrix_client::from_config();
        }
        return $this->client;
    }

    /**
     * The token manager.
     *
     * @return token_manager
     */
    protected function get_token_manager(): token_manager {
        if ($this->tokenmanager === null) {
            $this->tokenmanager = new token_manager($this->get_client());
        }
        return $this->tokenmanager;
    }

    /**
     * An event formatter for this user and room.
     *
     * @return event_formatter
     */
    protected function get_formatter(): event_formatter {
        return new event_formatter(
            $this->context,
            new user_mapper($this->context),
            $this->get_matrix_userid(),
            $this->get_members(),
        );
    }
}
