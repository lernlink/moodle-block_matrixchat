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

namespace block_matrixchat\external;

use block_matrixchat\local\chat_exception;
use block_matrixchat\local\course_chat;
use core_external\external_api;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Shared plumbing of the chat external functions.
 *
 * @package    block_matrixchat
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class chat_function extends external_api {
    /**
     * Validate the course context and build the course chat of the current user.
     *
     * The room is resolved from the course id on the server; the client never names a room.
     *
     * @param int $courseid The course id.
     * @return course_chat
     * @throws chat_exception When the user is not allowed into the course.
     */
    protected static function prepare(int $courseid): course_chat {
        $context = \context_course::instance($courseid);
        try {
            self::validate_context($context);
        } catch (\require_login_exception $e) {
            if (!isloggedin() || isguestuser()) {
                throw $e;
            }
            throw new chat_exception(chat_exception::NOTENROLLED, null, $e->getMessage());
        }
        return course_chat::for_course($courseid);
    }

    /**
     * Structure of a single message as sent to the browser.
     *
     * @return external_single_structure
     */
    protected static function message_structure(): external_single_structure {
        return new external_single_structure([
            'id' => new external_value(PARAM_RAW, 'Matrix event id'),
            'kind' => new external_value(PARAM_ALPHA, 'text, notice, image, file, redacted or unsupported'),
            'html' => new external_value(PARAM_RAW, 'Sanitised HTML of the message body'),
            'timestamp' => new external_value(PARAM_INT, 'Unix timestamp of the event'),
            'datetime' => new external_value(PARAM_RAW, 'ISO 8601 timestamp for the time element'),
            'timelabel' => new external_value(PARAM_TEXT, 'Localised time of day'),
            'fulltimelabel' => new external_value(PARAM_TEXT, 'Localised date and time'),
            'daykey' => new external_value(PARAM_RAW, 'Day of the event in the user timezone, YYYY-MM-DD'),
            'daylabel' => new external_value(PARAM_TEXT, 'Localised date for the day separator'),
            'sender' => new external_single_structure([
                'matrixid' => new external_value(PARAM_RAW, 'Matrix user id of the sender'),
                'userid' => new external_value(PARAM_INT, 'Moodle user id of the sender, 0 when unknown'),
                'name' => new external_value(PARAM_TEXT, 'Display name of the sender'),
                'avatarurl' => new external_value(PARAM_URL, 'Avatar URL, empty when unknown'),
            ]),
            'isown' => new external_value(PARAM_BOOL, 'Whether the current user sent the message'),
            'edited' => new external_value(PARAM_BOOL, 'Whether the message has been edited'),
            'editable' => new external_value(PARAM_BOOL, 'Whether it is an own plain text message that can be edited'),
            'text' => new external_value(PARAM_RAW, 'Plain text of an editable message, for the composer', VALUE_OPTIONAL),
            'media' => new external_single_structure([
                'name' => new external_value(PARAM_FILE, 'File name'),
                'url' => new external_value(PARAM_URL, 'Download URL through the Moodle media proxy'),
                'thumburl' => new external_value(PARAM_URL, 'Thumbnail URL for images, empty otherwise'),
                'isimage' => new external_value(PARAM_BOOL, 'Whether the attachment is an image'),
                'mimetype' => new external_value(PARAM_RAW, 'Content type as announced by the sender'),
                'size' => new external_value(PARAM_INT, 'Size in bytes, 0 when unknown'),
                'sizelabel' => new external_value(PARAM_TEXT, 'Human readable size'),
                'width' => new external_value(PARAM_INT, 'Image width, 0 when unknown'),
                'height' => new external_value(PARAM_INT, 'Image height, 0 when unknown'),
            ], 'Attachment of image and file messages', VALUE_OPTIONAL),
            'replaces' => new external_value(PARAM_RAW, 'Event id this edit replaces, or null', VALUE_OPTIONAL),
            'replyto' => new external_value(PARAM_RAW, 'Event id this message replies to, or null', VALUE_OPTIONAL),
            'replyquote' => new external_single_structure([
                'id' => new external_value(PARAM_RAW, 'Event id of the quoted message'),
                'name' => new external_value(PARAM_TEXT, 'Sender of the quoted message'),
                'excerpt' => new external_value(PARAM_TEXT, 'Short plain text excerpt'),
            ], 'Quote of the replied-to message when it is part of the same page', VALUE_OPTIONAL),
            'txnid' => new external_value(PARAM_RAW, 'Transaction id when sent by this user session', VALUE_OPTIONAL),
        ]);
    }

    /**
     * Structure of a list of messages.
     *
     * @return external_multiple_structure
     */
    protected static function messages_structure(): external_multiple_structure {
        return new external_multiple_structure(self::message_structure(), 'Messages, oldest first');
    }

    /**
     * Structure of the reactions of a page.
     *
     * @return external_multiple_structure
     */
    protected static function reactions_structure(): external_multiple_structure {
        return new external_multiple_structure(new external_single_structure([
            'id' => new external_value(PARAM_RAW, 'Reaction event id'),
            'targetid' => new external_value(PARAM_RAW, 'Event id of the message reacted to'),
            'key' => new external_value(PARAM_TEXT, 'The reaction, usually an emoji'),
            'sender' => new external_single_structure([
                'matrixid' => new external_value(PARAM_RAW, 'Matrix user id of the sender'),
                'name' => new external_value(PARAM_TEXT, 'Display name of the sender'),
            ]),
            'isown' => new external_value(PARAM_BOOL, 'Whether the current user sent the reaction'),
            'timestamp' => new external_value(PARAM_INT, 'Unix timestamp'),
        ]), 'Reactions, oldest first');
    }

    /**
     * Structure of the redactions of a page.
     *
     * @return external_multiple_structure
     */
    protected static function redactions_structure(): external_multiple_structure {
        return new external_multiple_structure(new external_single_structure([
            'id' => new external_value(PARAM_RAW, 'Redaction event id'),
            'targetid' => new external_value(PARAM_RAW, 'Event id that was deleted'),
        ]), 'Deletions');
    }

    /**
     * Validate a transaction id from the client.
     *
     * @param string $txnid The transaction id.
     * @throws \invalid_parameter_exception
     */
    protected static function validate_txnid(string $txnid): void {
        if ($txnid === '' || \core_text::strlen($txnid) > 64) {
            throw new \invalid_parameter_exception('txnid must be 1 to 64 characters long');
        }
    }
}
