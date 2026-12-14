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

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../matrix_test_helper_trait.php');

use block_matrixchat\matrix_test_helper_trait;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;

/**
 * Tests for the Matrix client wrapper.
 *
 * @package    block_matrixchat
 * @category   test
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\block_matrixchat\local\matrix_client::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\block_matrixchat\local\matrix_api_exception::class)]
final class matrix_client_test extends \advanced_testcase {
    use matrix_test_helper_trait;

    /**
     * Reset the mocked client.
     */
    protected function tearDown(): void {
        $this->reset_matrix_mock();
        parent::tearDown();
    }

    /**
     * Admin login sends the right request and returns the token.
     */
    public function test_admin_login_as_user(): void {
        $this->resetAfterTest();
        $client = new matrix_client('http://matrix.example.org/', $this->mock_matrix([
            $this->json(200, ['access_token' => 'user-token', 'device_id' => 'X']),
        ]));

        $token = $client->admin_login_as_user('admin-token', '@alice:example.org', 1700000000000);

        $this->assertSame('user-token', $token);
        $this->assertCount(1, $this->history);
        $request = $this->history[0]['request'];
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame(
            'http://matrix.example.org/_synapse/admin/v1/users/%40alice%3Aexample.org/login',
            (string) $request->getUri(),
        );
        $this->assertSame('Bearer admin-token', $request->getHeaderLine('Authorization'));
        $this->assertSame(['valid_until_ms' => 1700000000000], json_decode((string) $request->getBody(), true));
    }

    /**
     * Admin login without a token in the answer fails.
     */
    public function test_admin_login_without_token(): void {
        $this->resetAfterTest();
        $client = new matrix_client('http://matrix.example.org', $this->mock_matrix([$this->json(200, ['foo' => 'bar'])]));

        $this->expectException(chat_exception::class);
        $this->expectExceptionMessage(get_string(chat_exception::TOKENFAILED, 'block_matrixchat'));
        $client->admin_login_as_user('admin-token', '@alice:example.org', 1);
    }

    /**
     * The messages endpoint receives direction, limit, cursor and filter.
     */
    public function test_get_room_messages(): void {
        $this->resetAfterTest();
        $client = new matrix_client('http://matrix.example.org', $this->mock_matrix([
            $this->json(200, ['chunk' => [['event_id' => '$1']], 'start' => 's', 'end' => 'e']),
            $this->json(200, ['chunk' => []]),
        ]));

        $page = $client->get_room_messages('user-token', '!room:example.org', 'b', 'cursor', 20, ['types' => ['m.room.message']]);
        $this->assertSame([['event_id' => '$1']], $page['chunk']);
        $this->assertSame('s', $page['start']);
        $this->assertSame('e', $page['end']);

        $request = $this->history[0]['request'];
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame('/_matrix/client/v3/rooms/%21room%3Aexample.org/messages', $request->getUri()->getPath());
        parse_str($request->getUri()->getQuery(), $query);
        $this->assertSame('b', $query['dir']);
        $this->assertSame('20', $query['limit']);
        $this->assertSame('cursor', $query['from']);
        $this->assertSame(['types' => ['m.room.message']], json_decode($query['filter'], true));
        $this->assertSame('Bearer user-token', $request->getHeaderLine('Authorization'));

        $page = $client->get_room_messages('user-token', '!room:example.org', 'b', null, 20);
        $this->assertSame([], $page['chunk']);
        $this->assertNull($page['start']);
        $this->assertNull($page['end']);
        parse_str($this->history[1]['request']->getUri()->getQuery(), $query);
        $this->assertArrayNotHasKey('from', $query);
        $this->assertArrayNotHasKey('filter', $query);
    }

    /**
     * Sending uses PUT with the transaction id and returns the event id.
     */
    public function test_send_message(): void {
        $this->resetAfterTest();
        $client = new matrix_client('http://matrix.example.org', $this->mock_matrix([
            $this->json(200, ['event_id' => '$sent']),
        ]));

        $eventid = $client->send_message('user-token', '!room:example.org', 'txn1', ['msgtype' => 'm.text', 'body' => 'Hi']);

        $this->assertSame('$sent', $eventid);
        $request = $this->history[0]['request'];
        $this->assertSame('PUT', $request->getMethod());
        $this->assertSame(
            '/_matrix/client/v3/rooms/%21room%3Aexample.org/send/m.room.message/txn1',
            $request->getUri()->getPath(),
        );
        $this->assertSame(['msgtype' => 'm.text', 'body' => 'Hi'], json_decode((string) $request->getBody(), true));
    }

    /**
     * Joined members are normalised.
     */
    public function test_get_joined_members(): void {
        $this->resetAfterTest();
        $client = new matrix_client('http://matrix.example.org', $this->mock_matrix([
            $this->json(200, ['joined' => [
                '@a:example.org' => ['display_name' => 'A', 'avatar_url' => 'mxc://x/y'],
                '@b:example.org' => ['display_name' => null],
            ]]),
        ]));

        $members = $client->get_joined_members('user-token', '!room:example.org');

        $this->assertSame([
            '@a:example.org' => ['display_name' => 'A', 'avatar_url' => 'mxc://x/y'],
            '@b:example.org' => ['display_name' => null, 'avatar_url' => null],
        ], $members);
    }

    /**
     * Matrix errors become matrix_api_exception with the error code.
     */
    public function test_error_responses(): void {
        $this->resetAfterTest();
        $client = new matrix_client('http://matrix.example.org', $this->mock_matrix([
            $this->json(403, ['errcode' => 'M_FORBIDDEN', 'error' => 'You are not invited to this room.']),
            $this->json(401, ['errcode' => 'M_UNKNOWN_TOKEN', 'error' => 'Invalid access token']),
            new \GuzzleHttp\Psr7\Response(502, [], 'Bad gateway'),
        ]));

        try {
            $client->join_room('user-token', '!room:example.org');
            $this->fail('Expected exception');
        } catch (matrix_api_exception $e) {
            $this->assertTrue($e->is_forbidden());
            $this->assertFalse($e->is_unknown_token());
            $this->assertSame(403, $e->httpstatus);
            $this->assertSame('M_FORBIDDEN', $e->errcode);
            $this->assertSame(chat_exception::MATRIXERROR, $e->errorcode);
        }

        try {
            $client->get_joined_rooms('user-token');
            $this->fail('Expected exception');
        } catch (matrix_api_exception $e) {
            $this->assertTrue($e->is_unknown_token());
            $this->assertFalse($e->is_forbidden());
        }

        try {
            $client->get_joined_rooms('user-token');
            $this->fail('Expected exception');
        } catch (matrix_api_exception $e) {
            $this->assertSame(502, $e->httpstatus);
            $this->assertSame('HTTP_502', $e->errcode);
        }
    }

    /**
     * Transport failures become "homeserver unreachable".
     */
    public function test_transport_error(): void {
        $this->resetAfterTest();
        $client = new matrix_client('http://matrix.example.org', $this->mock_matrix([
            new ConnectException('Connection refused', new Request('GET', 'http://matrix.example.org')),
        ]));

        try {
            $client->get_joined_rooms('user-token');
            $this->fail('Expected exception');
        } catch (chat_exception $e) {
            $this->assertSame(chat_exception::UNREACHABLE, $e->errorcode);
            $this->assertNotInstanceOf(matrix_api_exception::class, $e);
        }
    }

    /**
     * The client built from config uses the provider's homeserver URL.
     */
    public function test_from_config(): void {
        $this->resetAfterTest();
        $this->mock_matrix([]);

        try {
            matrix_client::from_config();
            $this->fail('Expected exception');
        } catch (chat_exception $e) {
            $this->assertSame(chat_exception::NOTCONFIGURED, $e->errorcode);
        }

        set_config('matrixhomeserverurl', 'https://chat.example.org/', 'communication_matrix');
        $this->assertSame('https://chat.example.org', matrix_client::from_config()->get_server_url());
    }
}
