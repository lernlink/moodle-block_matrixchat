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
 * Exception thrown by the course chat.
 *
 * The error code is a language string key of block_matrixchat prefixed with
 * "error:". The JavaScript switches on the error code to render a state.
 *
 * @package    block_matrixchat
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class chat_exception extends \moodle_exception {
    /** @var string The chat room is not configured for the course. */
    public const NOTCONFIGURED = 'error:notconfigured';
    /** @var string The user is not enrolled in the course. */
    public const NOTENROLLED = 'error:notenrolled';
    /** @var string The user lacks the capability. */
    public const NOACCESS = 'error:noaccess';
    /** @var string The user has no Matrix account yet. */
    public const NOMATRIXUSER = 'error:nomatrixuser';
    /** @var string The user is not a member of the room and cannot join. */
    public const NOTMEMBER = 'error:notmember';
    /** @var string The homeserver could not be reached. */
    public const UNREACHABLE = 'error:homeserverunreachable';
    /** @var string The homeserver answered with an error. */
    public const MATRIXERROR = 'error:matrixerror';
    /** @var string A user access token could not be obtained. */
    public const TOKENFAILED = 'error:tokenfailed';
    /** @var string The message body is empty. */
    public const EMPTYMESSAGE = 'error:emptymessage';
    /** @var string The message body is too long. */
    public const MESSAGETOOLONG = 'error:messagetoolong';
    /** @var string The pagination cursor is malformed. */
    public const INVALIDCURSOR = 'error:invalidcursor';
    /** @var string The uploaded file exceeds the limit. */
    public const FILETOOLARGE = 'error:filetoolarge';
    /** @var string The uploaded file type is not allowed. */
    public const FILETYPENOTALLOWED = 'error:filetypenotallowed';
    /** @var string The upload failed. */
    public const UPLOADFAILED = 'error:uploadfailed';
    /** @var string The event belongs to somebody else. */
    public const NOTOWNEVENT = 'error:notownevent';
    /** @var string The message cannot be edited (not a plain text message, or deleted). */
    public const NOTEDITABLE = 'error:noteditable';
    /** @var string The reaction key is invalid. */
    public const INVALIDREACTION = 'error:invalidreaction';
    /** @var string The homeserver refused a moderation action (missing Matrix power level). */
    public const MODERATIONFORBIDDEN = 'error:moderationforbidden';
    /** @var string The room is end-to-end encrypted; the server-side proxy cannot read or write it. */
    public const ENCRYPTED = 'error:encrypted';

    /**
     * Constructor.
     *
     * @param string $errorcode One of the class constants.
     * @param mixed $a Placeholder data for the language string.
     * @param string|null $debuginfo Additional debug information (never shown to users without debugging).
     */
    public function __construct(string $errorcode, $a = null, ?string $debuginfo = null) {
        parent::__construct($errorcode, 'block_matrixchat', '', $a, $debuginfo);
    }
}
