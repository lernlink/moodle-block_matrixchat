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
 * A non-2xx answer from the Matrix homeserver.
 *
 * @package    block_matrixchat
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class matrix_api_exception extends chat_exception {
    /**
     * Constructor.
     *
     * @param int $httpstatus HTTP status code.
     * @param string $errcode Matrix error code such as M_FORBIDDEN.
     * @param string $error Human readable error from the server.
     * @param string $request Short description of the failed request.
     */
    public function __construct(
        /** @var int HTTP status code. */
        public readonly int $httpstatus,
        /** @var string Matrix error code. */
        public readonly string $errcode,
        /** @var string Server error message. */
        public readonly string $error,
        string $request = '',
    ) {
        parent::__construct(
            chat_exception::MATRIXERROR,
            $errcode,
            "{$request} -> HTTP {$httpstatus} {$errcode}: {$error}",
        );
    }

    /**
     * Whether the access token used was rejected.
     *
     * @return bool
     */
    public function is_unknown_token(): bool {
        return $this->httpstatus === 401 || $this->errcode === matrix_client::ERRCODE_UNKNOWN_TOKEN;
    }

    /**
     * Whether the server does not know the endpoint.
     *
     * @return bool
     */
    public function is_unrecognized(): bool {
        return $this->errcode === matrix_client::ERRCODE_UNRECOGNIZED;
    }

    /**
     * Whether the requested resource (e.g. a state event) does not exist.
     *
     * @return bool
     */
    public function is_not_found(): bool {
        return $this->httpstatus === 404 || $this->errcode === matrix_client::ERRCODE_NOT_FOUND;
    }

    /**
     * Whether the server refused the action for this user.
     *
     * @return bool
     */
    public function is_forbidden(): bool {
        return $this->httpstatus === 403 || $this->errcode === matrix_client::ERRCODE_FORBIDDEN;
    }
}
