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
 * Converts raw Matrix room events into the message structures sent to the browser.
 *
 * All text is sanitised here: plain bodies are HTML-escaped and auto-linked,
 * formatted bodies go through clean_text(). The browser renders the "html"
 * field unescaped and everything else escaped.
 *
 * @package    block_matrixchat
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class event_formatter {
    /** @var string Message kind: plain or formatted text. */
    public const KIND_TEXT = 'text';
    /** @var string Message kind: notice (muted text). */
    public const KIND_NOTICE = 'notice';
    /** @var string Message kind: image placeholder. */
    public const KIND_IMAGE = 'image';
    /** @var string Message kind: file placeholder. */
    public const KIND_FILE = 'file';
    /** @var string Message kind: redacted event. */
    public const KIND_REDACTED = 'redacted';
    /** @var string Message kind: anything else. */
    public const KIND_UNSUPPORTED = 'unsupported';

    /** @var string Matrix message format for HTML bodies. */
    public const FORMAT_HTML = 'org.matrix.custom.html';

    /**
     * Constructor.
     *
     * @param \context_course $context Course context.
     * @param user_mapper $mapper Resolves senders to Moodle users.
     * @param string|null $ownmatrixid Matrix id of the current user, to flag own messages.
     * @param array $members Joined room members keyed by Matrix id, fallback for display names.
     */
    public function __construct(
        /** @var \context_course Course context. */
        protected \context_course $context,
        /** @var user_mapper Sender resolver. */
        protected user_mapper $mapper,
        /** @var string|null Matrix id of the current user. */
        protected ?string $ownmatrixid = null,
        /** @var array Joined room members keyed by Matrix id. */
        protected array $members = [],
    ) {
    }

    /** @var int Maximum length of a quoted excerpt. */
    public const EXCERPT_LENGTH = 120;

    /**
     * Format a list of raw events into messages only.
     *
     * @param array $events Raw events as returned by the homeserver.
     * @param bool $chronological Whether to return oldest first (true) or keep the input order.
     * @return array[] Message structures, see {@see format_event()}.
     */
    public function format_events(array $events, bool $chronological = true): array {
        return $this->format_page($events, $chronological)['messages'];
    }

    /**
     * Format a page of raw events into messages, reactions and redactions.
     *
     * State events and unknown types are dropped. Replies get a quote of the
     * replied-to message when it is part of the same page (key "replyquote":
     * "quote" would collide with the Mustache helper of the same name).
     *
     * @param array $events Raw events as returned by the homeserver.
     * @param bool $chronological Whether to return oldest first (true) or keep the input order.
     * @return array{messages: array[], reactions: array[], redactions: array[]}
     */
    public function format_page(array $events, bool $chronological = true): array {
        $senders = [];
        foreach ($events as $event) {
            if (isset($event['sender']) && is_string($event['sender'])) {
                $senders[] = $event['sender'];
            }
        }
        $users = $this->mapper->resolve($senders);

        $messages = [];
        $reactions = [];
        $redactions = [];
        foreach ($events as $event) {
            $type = $event['type'] ?? '';
            if ($type === 'm.reaction') {
                $reaction = $this->format_reaction($event, $users);
                if ($reaction !== null) {
                    $reactions[] = $reaction;
                }
            } else if ($type === 'm.room.redaction') {
                $redaction = $this->format_redaction($event);
                if ($redaction !== null) {
                    $redactions[] = $redaction;
                }
            } else {
                $message = $this->format_event($event, $users);
                if ($message !== null) {
                    $messages[] = $message;
                }
            }
        }

        if ($chronological) {
            $bytime = static fn(array $a, array $b): int => $a['timestamp'] <=> $b['timestamp'];
            usort($messages, $bytime);
            usort($reactions, $bytime);
        }

        // Quote replied-to messages that are part of this page.
        $byid = [];
        foreach ($messages as $index => $message) {
            $byid[$message['id']] = $index;
        }
        foreach ($messages as $index => $message) {
            if ($message['replyto'] !== null && isset($byid[$message['replyto']])) {
                $messages[$index]['replyquote'] = $this->quote($messages[$byid[$message['replyto']]]);
            }
        }

        return ['messages' => $messages, 'reactions' => $reactions, 'redactions' => $redactions];
    }

    /**
     * Build the quote shown above a reply.
     *
     * @param array $message A formatted message.
     * @return array{id: string, name: string, excerpt: string}
     */
    public function quote(array $message): array {
        if ($message['kind'] === self::KIND_REDACTED) {
            $excerpt = get_string('messagedeleted', 'block_matrixchat');
        } else if (isset($message['media'])) {
            $excerpt = $message['media']['name'];
        } else {
            $excerpt = html_entity_decode(strip_tags(str_replace('<br>', ' ', $message['html'])), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        return [
            'id' => $message['id'],
            'name' => $message['sender']['name'],
            'excerpt' => shorten_text(trim(preg_replace('/\s+/u', ' ', $excerpt)), self::EXCERPT_LENGTH),
        ];
    }

    /**
     * Format a reaction event.
     *
     * @param array $event Raw m.reaction event.
     * @param array $users Resolved senders.
     * @return array|null Null for redacted or malformed reactions.
     */
    public function format_reaction(array $event, array $users = []): ?array {
        $eventid = $event['event_id'] ?? '';
        $sender = $event['sender'] ?? '';
        $relates = $event['content']['m.relates_to'] ?? null;
        if (
            !is_string($eventid) || $eventid === '' || !is_string($sender) || $sender === ''
            || !is_array($relates) || ($relates['rel_type'] ?? '') !== 'm.annotation'
            || !is_string($relates['event_id'] ?? null) || !is_string($relates['key'] ?? null) || $relates['key'] === ''
        ) {
            return null;
        }
        $user = $users[$sender] ?? null;
        return [
            'id' => $eventid,
            'targetid' => $relates['event_id'],
            'key' => \core_text::substr($relates['key'], 0, course_chat::MAX_REACTION_LENGTH),
            'sender' => [
                'matrixid' => $sender,
                'name' => $user['fullname'] ?? $this->fallback_name($sender, $this->members[$sender] ?? null),
            ],
            'isown' => $this->ownmatrixid !== null && $sender === $this->ownmatrixid,
            'timestamp' => (int) floor(((int) ($event['origin_server_ts'] ?? 0)) / 1000),
        ];
    }

    /**
     * Format a redaction event.
     *
     * @param array $event Raw m.room.redaction event.
     * @return array|null
     */
    public function format_redaction(array $event): ?array {
        $eventid = $event['event_id'] ?? '';
        // Room versions 11+ carry the target in the content, older ones at the top level.
        $target = $event['content']['redacts'] ?? $event['redacts'] ?? '';
        if (!is_string($eventid) || $eventid === '' || !is_string($target) || $target === '') {
            return null;
        }
        return ['id' => $eventid, 'targetid' => $target];
    }

    /**
     * Whether a raw event is a message whose text can be replaced by an edit: a plain text message that
     * is neither deleted nor itself an edit. Who may edit it is not checked here.
     *
     * @param array $event Raw event.
     * @return bool
     */
    public static function is_editable_event(array $event): bool {
        $content = is_array($event['content'] ?? null) ? $event['content'] : [];
        if (($event['type'] ?? '') !== 'm.room.message' || isset($event['unsigned']['redacted_because'])) {
            return false;
        }
        if (($content['m.relates_to']['rel_type'] ?? '') === 'm.replace') {
            return false;
        }
        return self::is_plain_text($content);
    }

    /**
     * Whether message content is plain text without formatting. Formatted messages (bold, lists, mentions
     * from a Matrix app) are not edited here, because the edit would drop the formatting.
     *
     * @param array $content Event content.
     * @return bool
     */
    protected static function is_plain_text(array $content): bool {
        return ($content['msgtype'] ?? '') === 'm.text'
            && is_string($content['body'] ?? null) && $content['body'] !== ''
            && !isset($content['formatted_body']);
    }

    /**
     * Format a single raw event.
     *
     * @param array $event Raw event.
     * @param array $users Resolved senders keyed by Matrix id, see {@see user_mapper::resolve()}.
     * @return array|null Null when the event should not be shown.
     */
    public function format_event(array $event, array $users = []): ?array {
        if (($event['type'] ?? '') !== 'm.room.message') {
            return null;
        }
        $eventid = $event['event_id'] ?? '';
        $sender = $event['sender'] ?? '';
        if (!is_string($eventid) || $eventid === '' || !is_string($sender) || $sender === '') {
            return null;
        }

        $content = is_array($event['content'] ?? null) ? $event['content'] : [];
        $unsigned = is_array($event['unsigned'] ?? null) ? $event['unsigned'] : [];
        $timestamp = (int) floor(((int) ($event['origin_server_ts'] ?? 0)) / 1000);

        // A reply references the message it answers.
        $replyto = null;
        $relates = $content['m.relates_to'] ?? null;
        if (is_array($relates) && is_string($relates['m.in_reply_to']['event_id'] ?? null)) {
            $replyto = $relates['m.in_reply_to']['event_id'];
        }

        // An edit event replaces the content of an earlier event.
        $replaces = null;
        if (is_array($relates) && ($relates['rel_type'] ?? '') === 'm.replace' && is_string($relates['event_id'] ?? null)) {
            $replaces = $relates['event_id'];
            $content = is_array($content['m.new_content'] ?? null) ? $content['m.new_content'] : $content;
        }

        // Apply the latest bundled edit to an original event.
        $edited = false;
        $bundled = $unsigned['m.relations']['m.replace'] ?? null;
        if (is_array($bundled) && is_array($bundled['content']['m.new_content'] ?? null)) {
            $content = $bundled['content']['m.new_content'];
            $edited = true;
        }

        $redacted = isset($unsigned['redacted_because']) || empty($content);
        [$kind, $html] = $redacted ? [self::KIND_REDACTED, ''] : $this->format_content($content);
        $media = $redacted ? null : $this->format_media($eventid, $content);
        if ($media !== null) {
            $html = '';
        }

        $user = $users[$sender] ?? null;
        $member = $this->members[$sender] ?? null;
        $isown = $this->ownmatrixid !== null && $sender === $this->ownmatrixid;
        // Own plain text can be edited. For an edit event this describes the new content of the original.
        $editable = $isown && !$redacted && self::is_plain_text($content);

        $message = [
            'id' => $eventid,
            'kind' => $kind,
            'html' => $html,
            'timestamp' => $timestamp,
            'datetime' => date(DATE_ATOM, $timestamp),
            'timelabel' => userdate($timestamp, get_string('strftimetime', 'langconfig')),
            'fulltimelabel' => userdate($timestamp, get_string('strftimedatetime', 'langconfig')),
            'daykey' => userdate($timestamp, '%Y-%m-%d'),
            'daylabel' => $this->day_label($timestamp),
            'sender' => [
                'matrixid' => $sender,
                'userid' => $user['userid'] ?? 0,
                'name' => $user['fullname'] ?? $this->fallback_name($sender, $member),
                'avatarurl' => $user['avatarurl'] ?? '',
            ],
            'isown' => $isown,
            'edited' => $edited,
            'editable' => $editable,
            'replaces' => $replaces,
            'replyto' => $replyto,
            'txnid' => isset($unsigned['transaction_id']) && is_string($unsigned['transaction_id'])
                ? $unsigned['transaction_id'] : null,
        ];
        if ($media !== null) {
            // Optional structures must be absent rather than null for the external API.
            $message['media'] = $media;
        }
        if ($editable) {
            // The plain text, to fill the composer when the author edits the message.
            $message['text'] = $content['body'];
        }
        return $message;
    }

    /**
     * Label of the date separator: "Today", "Yesterday" or the localised date.
     *
     * Days are compared in the user's timezone, like the day keys.
     *
     * @param int $timestamp
     * @return string
     */
    public function day_label(int $timestamp): string {
        $day = userdate($timestamp, '%Y-%m-%d');
        $now = time();
        if ($day === userdate($now, '%Y-%m-%d')) {
            return get_string('today', 'block_matrixchat');
        }
        if ($day === userdate($now - DAYSECS, '%Y-%m-%d')) {
            return get_string('yesterday', 'block_matrixchat');
        }
        return userdate($timestamp, get_string('strftimedate', 'langconfig'));
    }

    /**
     * Turn event content into a kind and sanitised HTML.
     *
     * @param array $content Event content.
     * @return array{0: string, 1: string} Kind and HTML.
     */
    protected function format_content(array $content): array {
        $msgtype = is_string($content['msgtype'] ?? null) ? $content['msgtype'] : '';
        $body = is_string($content['body'] ?? null) ? $content['body'] : '';

        switch ($msgtype) {
            case 'm.text':
            case 'm.emote':
            case 'm.notice':
                $kind = $msgtype === 'm.notice' ? self::KIND_NOTICE : self::KIND_TEXT;
                if (($content['format'] ?? '') === self::FORMAT_HTML && is_string($content['formatted_body'] ?? null)) {
                    return [$kind, $this->format_html($content['formatted_body'])];
                }
                return [$kind, $this->format_plain($body)];
            case 'm.image':
                return [self::KIND_IMAGE, s(get_string('imagemessage', 'block_matrixchat'))];
            case 'm.file':
            case 'm.audio':
            case 'm.video':
                return [self::KIND_FILE, s(get_string('filemessage', 'block_matrixchat', $body))];
            default:
                return [self::KIND_UNSUPPORTED, s(get_string('unsupportedmessage', 'block_matrixchat'))];
        }
    }

    /**
     * Describe the attachment of an image or file message.
     *
     * @param string $eventid The event id, needed for the proxy URL.
     * @param array $content Event content.
     * @return array|null Null when the message has no (valid, unencrypted) attachment.
     */
    protected function format_media(string $eventid, array $content): ?array {
        $msgtype = is_string($content['msgtype'] ?? null) ? $content['msgtype'] : '';
        if (!in_array($msgtype, ['m.image', 'm.file', 'm.audio', 'm.video'], true)) {
            return null;
        }
        $mxc = is_string($content['url'] ?? null) ? $content['url'] : '';
        if ($mxc === '' || media_manager::parse_mxc($mxc) === null) {
            // Encrypted ("file" key) or malformed attachments keep the text placeholder.
            return null;
        }
        $name = is_string($content['filename'] ?? null) && $content['filename'] !== ''
            ? $content['filename']
            : (is_string($content['body'] ?? null) ? $content['body'] : '');
        $name = clean_filename($name) ?: 'file';
        $info = is_array($content['info'] ?? null) ? $content['info'] : [];
        $courseid = (int) $this->context->instanceid;
        $isimage = $msgtype === 'm.image';

        $url = media_manager::build_url($courseid, $eventid, $mxc, $name, false);
        $thumburl = $isimage ? media_manager::build_url($courseid, $eventid, $mxc, $name, true) : null;
        $size = (int) ($info['size'] ?? 0);

        return [
            'name' => $name,
            'url' => $url ? $url->out(false) : '',
            'thumburl' => $thumburl ? $thumburl->out(false) : '',
            'isimage' => $isimage,
            'mimetype' => is_string($info['mimetype'] ?? null) ? $info['mimetype'] : '',
            'size' => $size,
            'sizelabel' => $size > 0 ? display_size($size) : '',
            'width' => (int) ($info['w'] ?? 0),
            'height' => (int) ($info['h'] ?? 0),
        ];
    }

    /**
     * Sanitise a formatted (HTML) body.
     *
     * Reply fallbacks (mx-reply) are stripped because replies are out of scope.
     *
     * @param string $html Untrusted HTML from the homeserver.
     * @return string
     */
    public function format_html(string $html): string {
        $html = preg_replace('~<mx-reply>.*?</mx-reply>~is', '', $html) ?? $html;
        return trim(clean_text($html, FORMAT_HTML));
    }

    /**
     * Escape a plain text body, preserving line breaks and linking URLs.
     *
     * @param string $body Untrusted plain text.
     * @return string
     */
    public function format_plain(string $body): string {
        $escaped = s(str_replace(["\r\n", "\r"], "\n", $body));
        $linked = preg_replace_callback(
            '~(?<![\w"\'=])(https?://[^\s<>"\']+?)(?=[.,;:!?)\]]*(?:\s|$))~u',
            static function (array $matches): string {
                $url = $matches[1];
                return '<a href="' . $url . '" target="_blank" rel="noopener noreferrer">' . $url . '</a>';
            },
            $escaped,
        ) ?? $escaped;
        return nl2br($linked, false);
    }

    /**
     * Display name for a sender without a Moodle account.
     *
     * @param string $matrixuserid The Matrix user id.
     * @param array|null $member Joined member info from the homeserver, if any.
     * @return string
     */
    protected function fallback_name(string $matrixuserid, ?array $member): string {
        if (!empty($member['display_name'])) {
            return $member['display_name'];
        }
        // Use the localpart of "@localpart:server".
        if (preg_match('/^@([^:]+):/', $matrixuserid, $matches)) {
            return $matches[1];
        }
        return $matrixuserid;
    }
}
