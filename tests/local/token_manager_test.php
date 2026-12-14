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

/**
 * Tests for the per-user token manager.
 *
 * @package    block_matrixchat
 * @category   test
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\block_matrixchat\local\token_manager::class)]
final class token_manager_test extends \advanced_testcase {
    use matrix_test_helper_trait;

    /**
     * Reset the mocked client.
     */
    protected function tearDown(): void {
        $this->reset_matrix_mock();
        parent::tearDown();
    }

    /**
     * Tokens are fetched once, stored encrypted and reused.
     */
    public function test_token_is_cached_encrypted(): void {
        $this->resetAfterTest();
        $this->configure_matrix();
        $client = new matrix_client($this->homeserverurl, $this->mock_matrix([
            $this->json(200, ['access_token' => 'secret-user-token']),
        ]));
        $cache = \cache::make('block_matrixchat', 'usertokens');
        $manager = new token_manager($client, $cache);

        $this->assertSame('secret-user-token', $manager->get_token(42, '@alice:example.org'));
        $this->assertSame('secret-user-token', $manager->get_token(42, '@alice:example.org'));
        $this->assertCount(1, $this->history, 'The second call must be served from the cache');

        $stored = $cache->get('42');
        $this->assertIsArray($stored);
        $this->assertStringNotContainsString('secret-user-token', $stored['token']);
        $this->assertSame('@alice:example.org', $stored['matrixuserid']);
        $this->assertGreaterThan(time(), $stored['expires']);
        $this->assertLessThanOrEqual(time() + $manager->get_lifetime(), $stored['expires']);

        $body = json_decode((string) $this->history[0]['request']->getBody(), true);
        $this->assertGreaterThan(time() * 1000, $body['valid_until_ms']);
    }

    /**
     * Invalidating drops the cached token; a changed Matrix id also forces a new token.
     */
    public function test_invalidate_and_matrixid_change(): void {
        $this->resetAfterTest();
        $this->configure_matrix();
        $client = new matrix_client($this->homeserverurl, $this->mock_matrix([
            $this->json(200, ['access_token' => 'token-1']),
            $this->json(200, ['access_token' => 'token-2']),
            $this->json(200, ['access_token' => 'token-3']),
        ]));
        $manager = new token_manager($client, \cache::make('block_matrixchat', 'usertokens'));

        $this->assertSame('token-1', $manager->get_token(1, '@alice:example.org'));
        $manager->invalidate(1);
        $this->assertSame('token-2', $manager->get_token(1, '@alice:example.org'));
        $this->assertSame('token-3', $manager->get_token(1, '@alice2:example.org'));
        $this->assertCount(3, $this->history);
    }

    /**
     * Expired cache entries are not used.
     */
    public function test_expired_token_is_refreshed(): void {
        $this->resetAfterTest();
        $this->configure_matrix();
        $client = new matrix_client($this->homeserverurl, $this->mock_matrix([
            $this->json(200, ['access_token' => 'fresh']),
        ]));
        $cache = \cache::make('block_matrixchat', 'usertokens');
        $cache->set('7', [
            'token' => \core\encryption::encrypt('stale'),
            'expires' => time() - 1,
            'matrixuserid' => '@bob:example.org',
        ]);
        $manager = new token_manager($client, $cache);

        $this->assertSame('fresh', $manager->get_token(7, '@bob:example.org'));
    }

    /**
     * A rejected admin login becomes a token failure, a missing admin token a configuration error.
     */
    public function test_failures(): void {
        $this->resetAfterTest();
        $this->configure_matrix();
        $client = new matrix_client($this->homeserverurl, $this->mock_matrix([
            $this->json(403, ['errcode' => 'M_FORBIDDEN', 'error' => 'not admin']),
        ]));
        $manager = new token_manager($client, \cache::make('block_matrixchat', 'usertokens'));

        try {
            $manager->get_token(1, '@alice:example.org');
            $this->fail('Expected exception');
        } catch (chat_exception $e) {
            $this->assertSame(chat_exception::TOKENFAILED, $e->errorcode);
        }

        set_config('matrixaccesstoken', '', 'communication_matrix');
        try {
            $manager->get_token(1, '@alice:example.org');
            $this->fail('Expected exception');
        } catch (chat_exception $e) {
            $this->assertSame(chat_exception::NOTCONFIGURED, $e->errorcode);
        }
    }

    /**
     * The lifetime setting is clamped to sane values.
     */
    public function test_lifetime_setting(): void {
        $this->resetAfterTest();
        $client = new matrix_client($this->homeserverurl, $this->mock_matrix([]));
        $manager = new token_manager($client, \cache::make('block_matrixchat', 'usertokens'));

        set_config('tokenlifetime', 2, 'block_matrixchat');
        $this->assertSame(2 * HOURSECS, $manager->get_lifetime());
        set_config('tokenlifetime', 0, 'block_matrixchat');
        $this->assertSame(token_manager::DEFAULT_LIFETIME_HOURS * HOURSECS, $manager->get_lifetime());
        set_config('tokenlifetime', 9999, 'block_matrixchat');
        $this->assertSame(token_manager::DEFAULT_LIFETIME_HOURS * HOURSECS, $manager->get_lifetime());
    }
}
