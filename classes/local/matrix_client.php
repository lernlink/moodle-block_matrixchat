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

use core\http_client;
use GuzzleHttp\Exception\TransferException;
use Psr\Http\Message\ResponseInterface;

/**
 * Thin wrapper around the Matrix Client-Server API and the Synapse admin API.
 *
 * Every call is made with an explicit access token so that the same client
 * can act as the admin (token from communication_matrix) and as a user.
 * Responses are decoded JSON arrays; HTTP and transport errors are turned
 * into {@see chat_exception}.
 *
 * @package    block_matrixchat
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class matrix_client {
    /** @var int Seconds to wait for the connection. */
    public const CONNECT_TIMEOUT = 5;
    /** @var int Seconds to wait for the whole request. */
    public const REQUEST_TIMEOUT = 15;
    /** @var string Matrix error code returned for an unknown or expired access token. */
    public const ERRCODE_UNKNOWN_TOKEN = 'M_UNKNOWN_TOKEN';
    /** @var string Matrix error code returned for forbidden actions. */
    public const ERRCODE_FORBIDDEN = 'M_FORBIDDEN';
    /** @var string Matrix error code returned for endpoints the server does not know. */
    public const ERRCODE_UNRECOGNIZED = 'M_UNRECOGNIZED';
    /** @var string Matrix error code returned for resources that do not exist. */
    public const ERRCODE_NOT_FOUND = 'M_NOT_FOUND';
    /** @var int Seconds to wait for a media download or upload. */
    public const DOWNLOAD_TIMEOUT = 60;

    /** @var http_client|null HTTP client injected for unit tests. */
    protected static ?http_client $testclient = null;

    /** @var http_client The HTTP client in use. */
    protected http_client $http;

    /**
     * Constructor.
     *
     * @param string $serverurl Base URL of the homeserver without a trailing slash.
     * @param http_client|null $http Optional HTTP client (unit tests inject a mocked one).
     */
    public function __construct(
        /** @var string Base URL of the homeserver. */
        protected string $serverurl,
        ?http_client $http = null,
    ) {
        $this->serverurl = rtrim($serverurl, '/');
        $this->http = $http ?? static::$testclient ?? new http_client();
    }

    /**
     * Create a client for the homeserver configured in the Matrix communication provider.
     *
     * @param http_client|null $http Optional HTTP client.
     * @return self
     * @throws chat_exception When the provider has no homeserver URL.
     */
    public static function from_config(?http_client $http = null): self {
        $serverurl = (string) get_config('communication_matrix', 'matrixhomeserverurl');
        if ($serverurl === '') {
            throw new chat_exception(chat_exception::NOTCONFIGURED);
        }
        return new self($serverurl, $http);
    }

    /**
     * Inject an HTTP client for unit tests.
     *
     * @param http_client|null $client The client, or null to reset.
     */
    public static function set_test_client(?http_client $client): void {
        if (!defined('PHPUNIT_TEST') || !PHPUNIT_TEST) {
            throw new \coding_exception('set_test_client() may only be used in unit tests.');
        }
        static::$testclient = $client;
    }

    /**
     * The homeserver base URL.
     *
     * @return string
     */
    public function get_server_url(): string {
        return $this->serverurl;
    }

    /**
     * Obtain an access token for a user via the Synapse admin API.
     *
     * @see https://element-hq.github.io/synapse/latest/admin_api/user_admin_api.html#login-as-a-user
     * @param string $admintoken The admin access token.
     * @param string $matrixuserid The fully qualified Matrix user id.
     * @param int $validuntilms Unix timestamp in milliseconds at which the token expires.
     * @return string The access token.
     * @throws chat_exception
     */
    public function admin_login_as_user(string $admintoken, string $matrixuserid, int $validuntilms): string {
        $data = $this->request(
            'POST',
            '/_synapse/admin/v1/users/' . rawurlencode($matrixuserid) . '/login',
            $admintoken,
            [],
            ['valid_until_ms' => $validuntilms],
        );
        if (empty($data['access_token']) || !is_string($data['access_token'])) {
            throw new chat_exception(chat_exception::TOKENFAILED, null, 'No access_token in admin login response');
        }
        return $data['access_token'];
    }

    /**
     * Room ids the user has joined.
     *
     * @param string $token User access token.
     * @return string[]
     */
    public function get_joined_rooms(string $token): array {
        $data = $this->request('GET', '/_matrix/client/v3/joined_rooms', $token);
        return array_values(array_filter($data['joined_rooms'] ?? [], 'is_string'));
    }

    /**
     * Join a room the user has been invited to.
     *
     * @param string $token User access token.
     * @param string $roomid The room id.
     * @throws chat_exception
     */
    public function join_room(string $token, string $roomid): void {
        $this->request('POST', '/_matrix/client/v3/join/' . rawurlencode($roomid), $token, [], new \stdClass());
    }

    /**
     * Fetch a page of room events.
     *
     * @see https://spec.matrix.org/latest/client-server-api/#get_matrixclientv3roomsroomidmessages
     * @param string $token User access token.
     * @param string $roomid The room id.
     * @param string $dir "b" for backwards (older) or "f" for forwards (newer).
     * @param string|null $from Pagination token, or null to start from the newest event when $dir is "b".
     * @param int $limit Maximum number of events.
     * @param array $filter RoomEventFilter, e.g. ['types' => ['m.room.message']].
     * @return array With keys "chunk" (events, in the order of $dir), "start" and optionally "end".
     */
    public function get_room_messages(
        string $token,
        string $roomid,
        string $dir,
        ?string $from,
        int $limit,
        array $filter = [],
    ): array {
        $query = [
            'dir' => $dir,
            'limit' => $limit,
        ];
        if ($from !== null && $from !== '') {
            $query['from'] = $from;
        }
        if (!empty($filter)) {
            $query['filter'] = json_encode($filter);
        }
        $data = $this->request(
            'GET',
            '/_matrix/client/v3/rooms/' . rawurlencode($roomid) . '/messages',
            $token,
            $query,
        );
        return [
            'chunk' => array_values(array_filter($data['chunk'] ?? [], 'is_array')),
            'start' => isset($data['start']) && is_string($data['start']) ? $data['start'] : null,
            'end' => isset($data['end']) && is_string($data['end']) ? $data['end'] : null,
        ];
    }

    /**
     * Send a message event to a room.
     *
     * @see https://spec.matrix.org/latest/client-server-api/#put_matrixclientv3roomsroomidsendeventtypetxnid
     * @param string $token User access token.
     * @param string $roomid The room id.
     * @param string $txnid Client generated transaction id, makes retries idempotent.
     * @param array $content The event content, e.g. ['msgtype' => 'm.text', 'body' => '...'].
     * @return string The event id.
     * @throws chat_exception
     */
    public function send_message(string $token, string $roomid, string $txnid, array $content): string {
        return $this->send_event($token, $roomid, 'm.room.message', $txnid, $content);
    }

    /**
     * Send an event of any type to a room.
     *
     * @param string $token User access token.
     * @param string $roomid The room id.
     * @param string $type The event type, e.g. m.reaction.
     * @param string $txnid Client generated transaction id.
     * @param array $content The event content.
     * @return string The event id.
     * @throws chat_exception
     */
    public function send_event(string $token, string $roomid, string $type, string $txnid, array $content): string {
        $data = $this->request(
            'PUT',
            '/_matrix/client/v3/rooms/' . rawurlencode($roomid) . '/send/' . rawurlencode($type) . '/' . rawurlencode($txnid),
            $token,
            [],
            $content,
        );
        if (empty($data['event_id']) || !is_string($data['event_id'])) {
            throw new chat_exception(chat_exception::MATRIXERROR, 'missing event_id');
        }
        return $data['event_id'];
    }

    /**
     * Redact (delete) an event.
     *
     * @see https://spec.matrix.org/latest/client-server-api/#put_matrixclientv3roomsroomidredacteventidtxnid
     * @param string $token User access token.
     * @param string $roomid The room id.
     * @param string $eventid The event to redact.
     * @param string $txnid Client generated transaction id.
     * @return string The id of the redaction event.
     * @throws chat_exception
     */
    public function redact_event(string $token, string $roomid, string $eventid, string $txnid): string {
        $data = $this->request(
            'PUT',
            '/_matrix/client/v3/rooms/' . rawurlencode($roomid) . '/redact/' . rawurlencode($eventid) . '/' . rawurlencode($txnid),
            $token,
            [],
            new \stdClass(),
        );
        if (empty($data['event_id']) || !is_string($data['event_id'])) {
            throw new chat_exception(chat_exception::MATRIXERROR, 'missing event_id');
        }
        return $data['event_id'];
    }

    /**
     * Joined members of a room, keyed by Matrix user id.
     *
     * @param string $token User access token.
     * @param string $roomid The room id.
     * @return array<string, array{display_name: ?string, avatar_url: ?string}>
     */
    public function get_joined_members(string $token, string $roomid): array {
        $data = $this->request(
            'GET',
            '/_matrix/client/v3/rooms/' . rawurlencode($roomid) . '/joined_members',
            $token,
        );
        $members = [];
        foreach ($data['joined'] ?? [] as $matrixuserid => $info) {
            if (!is_string($matrixuserid)) {
                continue;
            }
            $members[$matrixuserid] = [
                'display_name' => isset($info['display_name']) && is_string($info['display_name']) ? $info['display_name'] : null,
                'avatar_url' => isset($info['avatar_url']) && is_string($info['avatar_url']) ? $info['avatar_url'] : null,
            ];
        }
        return $members;
    }

    /**
     * Whether end-to-end encryption is enabled in a room (an m.room.encryption state event exists).
     *
     * Encryption cannot be turned off again once it is on.
     *
     * @param string $token User access token.
     * @param string $roomid The room id.
     * @return bool
     * @throws chat_exception
     */
    public function is_room_encrypted(string $token, string $roomid): bool {
        try {
            $this->request(
                'GET',
                '/_matrix/client/v3/rooms/' . rawurlencode($roomid) . '/state/m.room.encryption/',
                $token,
            );
        } catch (matrix_api_exception $e) {
            if ($e->is_not_found()) {
                return false;
            }
            throw $e;
        }
        return true;
    }

    /**
     * Fetch a single event of a room.
     *
     * @param string $token User access token.
     * @param string $roomid The room id.
     * @param string $eventid The event id.
     * @return array The raw event.
     * @throws chat_exception
     */
    public function get_event(string $token, string $roomid, string $eventid): array {
        return $this->request(
            'GET',
            '/_matrix/client/v3/rooms/' . rawurlencode($roomid) . '/event/' . rawurlencode($eventid),
            $token,
        );
    }

    /**
     * Maximum upload size accepted by the homeserver, in bytes.
     *
     * @param string $token User access token.
     * @return int|null Null when the server does not announce a limit.
     */
    public function get_media_config(string $token): ?int {
        try {
            $data = $this->request('GET', '/_matrix/client/v1/media/config', $token);
        } catch (matrix_api_exception $e) {
            if (!$e->is_unrecognized()) {
                throw $e;
            }
            // Homeserver without authenticated media (spec < 1.11).
            $data = $this->request('GET', '/_matrix/media/v3/config', $token);
        }
        $size = $data['m.upload.size'] ?? null;
        return is_int($size) && $size > 0 ? $size : null;
    }

    /**
     * Upload content to the media repository.
     *
     * @param string $token User access token.
     * @param string $content The raw file content.
     * @param string $mimetype The content type.
     * @param string $filename The file name.
     * @return string The mxc:// URI.
     * @throws chat_exception
     */
    public function upload_media(string $token, string $content, string $mimetype, string $filename): string {
        $response = $this->send('POST', '/_matrix/media/v3/upload', $token, [
            'query' => ['filename' => $filename],
            'headers' => ['Content-Type' => $mimetype],
            'body' => $content,
        ]);
        $data = $this->decode($response, 'POST /_matrix/media/v3/upload');
        if (empty($data['content_uri']) || !is_string($data['content_uri'])) {
            throw new chat_exception(chat_exception::MATRIXERROR, 'missing content_uri');
        }
        return $data['content_uri'];
    }

    /**
     * Download media (or a thumbnail of it) from the media repository.
     *
     * Uses the authenticated media endpoints (spec 1.11) and falls back to the
     * legacy ones for older homeservers.
     *
     * @param string $token User access token.
     * @param string $server The server name part of the mxc URI.
     * @param string $mediaid The media id part of the mxc URI.
     * @param int|null $thumbwidth Thumbnail width, null for the original.
     * @param int|null $thumbheight Thumbnail height, null for the original.
     * @return ResponseInterface A streamed response with status 2xx.
     * @throws chat_exception
     */
    public function download_media(
        string $token,
        string $server,
        string $mediaid,
        ?int $thumbwidth = null,
        ?int $thumbheight = null,
    ): ResponseInterface {
        $suffix = rawurlencode($server) . '/' . rawurlencode($mediaid);
        $options = ['stream' => true, 'timeout' => self::DOWNLOAD_TIMEOUT];
        if ($thumbwidth !== null && $thumbheight !== null) {
            $options['query'] = ['width' => $thumbwidth, 'height' => $thumbheight, 'method' => 'scale'];
            $paths = ['/_matrix/client/v1/media/thumbnail/' . $suffix, '/_matrix/media/v3/thumbnail/' . $suffix];
        } else {
            $paths = ['/_matrix/client/v1/media/download/' . $suffix, '/_matrix/media/v3/download/' . $suffix];
        }

        $response = $this->send('GET', $paths[0], $token, $options);
        if ($response->getStatusCode() === 404 && $this->is_unrecognized_response($response)) {
            $response = $this->send('GET', $paths[1], $token, $options);
        }
        $status = $response->getStatusCode();
        if ($status < 200 || $status >= 300) {
            $this->decode($response, 'GET ' . $paths[0]);
        }
        return $response;
    }

    /**
     * Fetch the user's fully read marker of a room.
     *
     * @param string $token User access token.
     * @param string $matrixuserid The user's Matrix id.
     * @param string $roomid The room id.
     * @return string|null The event id, or null when none is set.
     */
    public function get_read_marker(string $token, string $matrixuserid, string $roomid): ?string {
        try {
            $data = $this->request(
                'GET',
                '/_matrix/client/v3/user/' . rawurlencode($matrixuserid) . '/rooms/' . rawurlencode($roomid)
                    . '/account_data/m.fully_read',
                $token,
            );
        } catch (matrix_api_exception $e) {
            if ($e->httpstatus === 404) {
                return null;
            }
            throw $e;
        }
        return isset($data['event_id']) && is_string($data['event_id']) ? $data['event_id'] : null;
    }

    /**
     * Set the fully read marker and send a read receipt.
     *
     * @param string $token User access token.
     * @param string $roomid The room id.
     * @param string $eventid The event id read up to.
     */
    public function set_read_marker(string $token, string $roomid, string $eventid): void {
        $this->request(
            'POST',
            '/_matrix/client/v3/rooms/' . rawurlencode($roomid) . '/read_markers',
            $token,
            [],
            ['m.fully_read' => $eventid, 'm.read' => $eventid],
        );
    }

    /**
     * Number of rooms the homeserver knows (Synapse admin API).
     *
     * Used as a check that the admin API answers with this token before single rooms are looked up.
     *
     * @param string $admintoken Access token of a server admin.
     * @return int
     * @throws chat_exception When the admin API is not usable.
     */
    public function admin_count_rooms(string $admintoken): int {
        $path = '/_synapse/admin/v1/rooms';
        $data = $this->request('GET', $path, $admintoken, ['limit' => 1]);
        if (!isset($data['total_rooms']) || !is_numeric($data['total_rooms'])) {
            throw new matrix_api_exception(200, 'HTTP_200', 'Unexpected response of the room list', 'GET ' . $path);
        }
        return (int) $data['total_rooms'];
    }

    /**
     * Whether the homeserver knows a room (Synapse admin API).
     *
     * Only the explicit answer "room not found" counts as missing; every other error is passed on, so
     * that an unreachable server or a rejected token is never mistaken for a missing room.
     *
     * @param string $admintoken Access token of a server admin.
     * @param string $roomid The room id.
     * @return bool
     * @throws chat_exception
     */
    public function admin_room_exists(string $admintoken, string $roomid): bool {
        try {
            $this->request('GET', '/_synapse/admin/v1/rooms/' . rawurlencode($roomid), $admintoken);
        } catch (matrix_api_exception $e) {
            if ($e->httpstatus === 404 && $e->errcode === self::ERRCODE_NOT_FOUND) {
                return false;
            }
            throw $e;
        }
        return true;
    }

    /**
     * Perform a request and decode the JSON response.
     *
     * @param string $method HTTP method.
     * @param string $path Path starting with a slash.
     * @param string $token Bearer token.
     * @param array $query Query parameters.
     * @param array|\stdClass|null $body JSON body, or null for no body.
     * @return array Decoded JSON body.
     * @throws chat_exception On transport errors and non-2xx responses.
     */
    public function request(string $method, string $path, string $token, array $query = [], $body = null): array {
        $options = ['headers' => ['Accept' => 'application/json']];
        if (!empty($query)) {
            $options['query'] = $query;
        }
        if ($body !== null) {
            $options['json'] = $body;
        }
        return $this->decode($this->send($method, $path, $token, $options), $method . ' ' . $path);
    }

    /**
     * Perform a request and return the raw response.
     *
     * @param string $method HTTP method.
     * @param string $path Path starting with a slash.
     * @param string $token Bearer token.
     * @param array $options Guzzle request options (headers are merged with the authorization header).
     * @return ResponseInterface
     * @throws chat_exception On transport errors.
     */
    protected function send(string $method, string $path, string $token, array $options = []): ResponseInterface {
        $options['headers'] = array_merge(['Authorization' => 'Bearer ' . $token], $options['headers'] ?? []);
        $options['http_errors'] = false;
        $options['connect_timeout'] = self::CONNECT_TIMEOUT;
        $options['timeout'] = $options['timeout'] ?? self::REQUEST_TIMEOUT;

        try {
            return $this->http->request($method, $this->serverurl . $path, $options);
        } catch (TransferException $e) {
            throw new chat_exception(chat_exception::UNREACHABLE, null, $e->getMessage());
        }
    }

    /**
     * Whether a response is a Matrix M_UNRECOGNIZED error (endpoint unknown to the server).
     *
     * @param ResponseInterface $response The response.
     * @return bool
     */
    protected function is_unrecognized_response(ResponseInterface $response): bool {
        $data = json_decode((string) $response->getBody(), true);
        return is_array($data) && ($data['errcode'] ?? '') === self::ERRCODE_UNRECOGNIZED;
    }

    /**
     * Decode a response, converting Matrix errors into exceptions.
     *
     * @param ResponseInterface $response The response.
     * @param string $request Short description of the request for debug info.
     * @return array
     * @throws chat_exception
     */
    protected function decode(ResponseInterface $response, string $request): array {
        $status = $response->getStatusCode();
        $raw = (string) $response->getBody();
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            $data = [];
        }

        if ($status >= 200 && $status < 300) {
            return $data;
        }

        $errcode = isset($data['errcode']) && is_string($data['errcode']) ? $data['errcode'] : 'HTTP_' . $status;
        $error = isset($data['error']) && is_string($data['error']) ? $data['error'] : '';
        throw new matrix_api_exception($status, $errcode, $error, $request);
    }
}
