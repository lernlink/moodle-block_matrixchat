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

namespace block_matrixchat;

use block_matrixchat\local\matrix_client;
use communication_matrix\matrix_room;
use communication_matrix\matrix_user_manager;
use core\http_client;
use core_communication\processor;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;

/**
 * Helpers for block_matrixchat tests: fake Matrix configuration and a mocked HTTP client.
 *
 * @package    block_matrixchat
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait matrix_test_helper_trait {
    /** @var string Fake homeserver URL. */
    protected string $homeserverurl = 'http://matrix.example.org';

    /** @var string Fake admin token. */
    protected string $admintoken = 'admin-token';

    /** @var array Requests recorded by the mocked client. */
    protected array $history = [];

    /** @var MockHandler|null The mock handler. */
    protected ?MockHandler $mockhandler = null;

    /**
     * Enable the communication subsystem with the Matrix provider pointing at a fake server.
     */
    protected function configure_matrix(): void {
        set_config('enablecommunicationsubsystem', 1);
        set_config('matrixhomeserverurl', $this->homeserverurl, 'communication_matrix');
        set_config('matrixhomeservername', 'example.org', 'communication_matrix');
        set_config('matrixaccesstoken', $this->admintoken, 'communication_matrix');
        // Core's own client looks up the supported API versions; answer from the cache so no request is made.
        \cache::make('communication_matrix', 'serverversions')->set(
            sha1($this->homeserverurl),
            (object) ['versions' => ['v1.7'], 'unstable_features' => []],
        );
        matrix_user_manager::create_matrix_user_profile_fields();
    }

    /**
     * Create a course that is bound to a Matrix room.
     *
     * @param string $roomid The Matrix room id.
     * @param string $roomname The room name.
     * @return \stdClass The course.
     */
    protected function create_course_with_room(string $roomid, string $roomname = 'Course room'): \stdClass {
        $course = $this->getDataGenerator()->create_course();
        $processor = processor::create_instance(
            context: \context_course::instance($course->id),
            provider: 'communication_matrix',
            instanceid: (int) $course->id,
            component: 'core_course',
            instancetype: 'coursecommunication',
            roomname: $roomname,
        );
        matrix_room::create_room_record($processor->get_id(), null, $roomid);
        return $course;
    }

    /**
     * Give a user a Matrix id as the provider would.
     *
     * @param \stdClass $user The user.
     * @param string $matrixuserid The Matrix id.
     */
    protected function set_matrix_userid(\stdClass $user, string $matrixuserid): void {
        matrix_user_manager::set_matrix_userid_in_moodle((int) $user->id, $matrixuserid);
    }

    /**
     * Install a mocked HTTP client answering with the given responses in order.
     *
     * @param array $responses Response objects or exceptions.
     * @return http_client
     */
    protected function mock_matrix(array $responses): http_client {
        $this->history = [];
        $this->mockhandler = new MockHandler($responses);
        $stack = HandlerStack::create($this->mockhandler);
        $stack->push(Middleware::history($this->history));
        $client = new http_client(['handler' => $stack]);
        matrix_client::set_test_client($client);
        return $client;
    }

    /**
     * Queue further responses on the current mock.
     *
     * @param array $responses Response objects or exceptions.
     */
    protected function queue_responses(array $responses): void {
        foreach ($responses as $response) {
            $this->mockhandler->append($response);
        }
    }

    /**
     * Build a JSON response.
     *
     * @param int $status HTTP status.
     * @param array|\stdClass $body Body.
     * @return Response
     */
    protected function json(int $status, $body = []): Response {
        return new Response($status, ['Content-Type' => 'application/json'], json_encode($body));
    }

    /**
     * Responses for a user that is already joined to a room, in the order the chat asks for them.
     *
     * @param string $roomid The room id.
     * @return Response[] Admin login, joined_rooms and room encryption (not encrypted) responses.
     */
    protected function session_responses(string $roomid): array {
        return [
            $this->json(200, ['access_token' => 'user-token']),
            $this->json(200, ['joined_rooms' => [$roomid]]),
            $this->not_encrypted(),
        ];
    }

    /**
     * Response of the room encryption check for a room without end-to-end encryption.
     *
     * @return Response
     */
    protected function not_encrypted(): Response {
        return $this->json(404, ['errcode' => 'M_NOT_FOUND', 'error' => 'Event not found.']);
    }

    /**
     * A raw m.room.message event.
     *
     * @param string $eventid Event id.
     * @param string $sender Sender Matrix id.
     * @param string $body Body text.
     * @param int $ts Timestamp in seconds.
     * @param array $extra Extra content keys.
     * @return array
     */
    protected function text_event(string $eventid, string $sender, string $body, int $ts, array $extra = []): array {
        return [
            'type' => 'm.room.message',
            'event_id' => $eventid,
            'sender' => $sender,
            'origin_server_ts' => $ts * 1000,
            'content' => array_merge(['msgtype' => 'm.text', 'body' => $body], $extra),
            'unsigned' => [],
        ];
    }

    /**
     * Recorded request URIs.
     *
     * @return string[]
     */
    protected function requested_uris(): array {
        return array_map(static fn(array $entry): string => (string) $entry['request']->getUri(), $this->history);
    }

    /**
     * Reset the mocked client.
     */
    protected function reset_matrix_mock(): void {
        matrix_client::set_test_client(null);
        $this->history = [];
        $this->mockhandler = null;
    }
}
