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

use core\encryption;

/**
 * Obtains, caches and invalidates per-user Matrix access tokens.
 *
 * Tokens are created through the Synapse admin "login as user" API with the
 * admin token of the Matrix communication provider, encrypted with the site
 * key and stored in an application cache keyed by Moodle user id. They are
 * never exposed to the browser.
 *
 * @package    block_matrixchat
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class token_manager {
    /** @var int Default token lifetime in hours when the setting is unset or invalid. */
    public const DEFAULT_LIFETIME_HOURS = 24;
    /** @var int Seconds subtracted from the lifetime so the cache expires before the token does. */
    public const SAFETY_MARGIN = 5 * MINSECS;

    /** @var \cache The token cache. */
    protected \cache $cache;

    /**
     * Constructor.
     *
     * @param matrix_client $client The Matrix client.
     * @param \cache|null $cache Cache to use (defaults to block_matrixchat/usertokens).
     */
    public function __construct(
        /** @var matrix_client The Matrix client. */
        protected matrix_client $client,
        ?\cache $cache = null,
    ) {
        $this->cache = $cache ?? \cache::make('block_matrixchat', 'usertokens');
    }

    /**
     * Get a valid access token for a user, creating one when needed.
     *
     * @param int $userid Moodle user id.
     * @param string $matrixuserid The user's Matrix id.
     * @return string
     * @throws chat_exception
     */
    public function get_token(int $userid, string $matrixuserid): string {
        $cached = $this->cache->get((string) $userid);
        if (
            is_array($cached)
            && isset($cached['token'], $cached['expires'], $cached['matrixuserid'])
            && $cached['expires'] > time()
            && $cached['matrixuserid'] === $matrixuserid
        ) {
            try {
                return encryption::decrypt($cached['token']);
            } catch (\moodle_exception $e) {
                // Key rotated or data corrupt: fall through and fetch a new token.
                $this->invalidate($userid);
            }
        }

        $token = $this->create_token($matrixuserid);
        $lifetime = $this->get_lifetime();
        $this->cache->set((string) $userid, [
            'token' => encryption::encrypt($token),
            'expires' => time() + $lifetime - self::SAFETY_MARGIN,
            'matrixuserid' => $matrixuserid,
        ]);
        return $token;
    }

    /**
     * Drop the cached token of a user, e.g. after the server rejected it.
     *
     * @param int $userid Moodle user id.
     */
    public function invalidate(int $userid): void {
        $this->cache->delete((string) $userid);
    }

    /**
     * Request a new token from the homeserver.
     *
     * @param string $matrixuserid The user's Matrix id.
     * @return string
     * @throws chat_exception
     */
    protected function create_token(string $matrixuserid): string {
        $admintoken = (string) get_config('communication_matrix', 'matrixaccesstoken');
        if ($admintoken === '') {
            throw new chat_exception(chat_exception::NOTCONFIGURED, null, 'communication_matrix has no admin access token');
        }

        $validuntilms = (time() + $this->get_lifetime()) * 1000;
        try {
            return $this->client->admin_login_as_user($admintoken, $matrixuserid, $validuntilms);
        } catch (matrix_api_exception $e) {
            throw new chat_exception(chat_exception::TOKENFAILED, null, $e->debuginfo);
        }
    }

    /**
     * Token lifetime in seconds, from the admin setting.
     *
     * @return int
     */
    public function get_lifetime(): int {
        $hours = (int) get_config('block_matrixchat', 'tokenlifetime');
        if ($hours < 1 || $hours > 24 * 7) {
            $hours = self::DEFAULT_LIFETIME_HOURS;
        }
        return $hours * HOURSECS;
    }
}
