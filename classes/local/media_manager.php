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

use Psr\Http\Message\ResponseInterface;

/**
 * Serves Matrix media through Moodle.
 *
 * Synapse requires an access token to download media, so the browser cannot
 * load mxc:// content directly. Before anything is proxied, the requested
 * media must be referenced by an event of the course room that the current
 * user can read; the plugin is never an open proxy.
 *
 * @package    block_matrixchat
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class media_manager {
    /** @var int Thumbnail width requested from the homeserver. */
    public const THUMB_WIDTH = 480;
    /** @var int Thumbnail height requested from the homeserver. */
    public const THUMB_HEIGHT = 320;
    /** @var int Seconds a successful media verification stays cached per session. */
    public const VERIFY_TTL = HOURSECS;

    /** @var string[] Content types that may be displayed inline. */
    protected const INLINE_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/bmp', 'image/avif'];

    /** @var string Pattern of a valid mxc:// URI. */
    public const MXC_PATTERN = '~^mxc://([A-Za-z0-9.\-]+(?::\d+)?)/([A-Za-z0-9_\-]+)$~';

    /**
     * Constructor.
     *
     * @param course_chat $chat The course chat of the current user.
     */
    public function __construct(
        /** @var course_chat The course chat. */
        protected course_chat $chat,
    ) {
    }

    /**
     * Split an mxc URI into server and media id.
     *
     * @param string $mxc The URI.
     * @return array{server: string, mediaid: string}|null Null when the URI is malformed.
     */
    public static function parse_mxc(string $mxc): ?array {
        if (!preg_match(self::MXC_PATTERN, $mxc, $matches)) {
            return null;
        }
        return ['server' => $matches[1], 'mediaid' => $matches[2]];
    }

    /**
     * Moodle URL serving a media item of an event.
     *
     * @param int $courseid The course id.
     * @param string $eventid The event id referencing the media.
     * @param string $mxc The mxc URI.
     * @param string $filename File name for the download.
     * @param bool $thumb Whether to serve a thumbnail.
     * @return \moodle_url|null Null when the URI is malformed.
     */
    public static function build_url(int $courseid, string $eventid, string $mxc, string $filename, bool $thumb): ?\moodle_url {
        $parts = self::parse_mxc($mxc);
        if ($parts === null) {
            return null;
        }
        return new \moodle_url('/blocks/matrixchat/media.php', [
            'course' => $courseid,
            'event' => $eventid,
            'server' => $parts['server'],
            'media' => $parts['mediaid'],
            'name' => clean_filename($filename) ?: 'file',
            'thumb' => $thumb ? 1 : 0,
        ]);
    }

    /**
     * Verify that an event of the course room references the media.
     *
     * @param string $eventid The event id.
     * @param string $server Server part of the mxc URI.
     * @param string $mediaid Media id part of the mxc URI.
     * @return array The event content.
     * @throws chat_exception When the event cannot be read or does not reference the media.
     */
    public function verify(string $eventid, string $server, string $mediaid): array {
        $mxc = "mxc://{$server}/{$mediaid}";
        $cache = \cache::make('block_matrixchat', 'mediaverify');
        $key = md5($this->chat->get_course()->id . '|' . $eventid . '|' . $mxc);
        $cached = $cache->get($key);
        if (is_array($cached)) {
            return $cached;
        }

        try {
            $event = $this->chat->fetch_event($eventid);
        } catch (matrix_api_exception $e) {
            if ($e->is_forbidden() || $e->httpstatus === 404) {
                throw new chat_exception(chat_exception::NOACCESS, null, $e->debuginfo);
            }
            throw $e;
        }
        $content = is_array($event['content'] ?? null) ? $event['content'] : [];
        $referenced = [
            $content['url'] ?? null,
            $content['info']['thumbnail_url'] ?? null,
        ];
        if (($event['type'] ?? '') !== 'm.room.message' || !in_array($mxc, $referenced, true)) {
            throw new chat_exception(chat_exception::NOACCESS, null, 'Media not referenced by event ' . $eventid);
        }

        $cache->set($key, $content);
        return $content;
    }

    /**
     * Verify and stream a media item to the browser. Does not return.
     *
     * @param string $eventid The event id.
     * @param string $server Server part of the mxc URI.
     * @param string $mediaid Media id part of the mxc URI.
     * @param string $filename Suggested file name.
     * @param bool $thumb Whether to serve a thumbnail.
     * @throws chat_exception
     */
    public function serve(string $eventid, string $server, string $mediaid, string $filename, bool $thumb): void {
        $content = $this->verify($eventid, $server, $mediaid);
        $isimage = ($content['msgtype'] ?? '') === 'm.image';
        if ($thumb && !$isimage) {
            $thumb = false;
        }

        $response = $this->chat->download_media($server, $mediaid, $thumb);
        $this->stream($response, $filename, $isimage);
    }

    /**
     * Send a downloaded response to the browser.
     *
     * Only known image types are shown inline; everything else is a download
     * with a generic content type so that nothing can be executed in the
     * Moodle origin.
     *
     * @param ResponseInterface $response The homeserver response.
     * @param string $filename Suggested file name.
     * @param bool $isimage Whether the event is an image message.
     */
    protected function stream(ResponseInterface $response, string $filename, bool $isimage): void {
        $filename = clean_filename($filename) ?: 'file';
        $mimetype = strtolower(trim(explode(';', $response->getHeaderLine('Content-Type'))[0]));
        $inline = $isimage && in_array($mimetype, self::INLINE_TYPES, true);
        if (!$inline) {
            $mimetype = 'application/octet-stream';
        }

        \core\session\manager::write_close();
        header('Content-Type: ' . $mimetype);
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $filename . '"');
        header('Cache-Control: private, max-age=' . DAYSECS);
        header('Accept-Ranges: none');
        if ($response->hasHeader('Content-Length')) {
            header('Content-Length: ' . $response->getHeaderLine('Content-Length'));
        }

        $body = $response->getBody();
        while (!$body->eof()) {
            echo $body->read(65536);
            flush();
        }
        exit;
    }
}
