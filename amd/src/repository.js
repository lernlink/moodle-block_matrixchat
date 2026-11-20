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

/**
 * Web service calls of the course chat.
 *
 * @module     block_matrixchat/repository
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';

/**
 * Load a page of history.
 *
 * @param {number} courseId
 * @param {string} before Cursor of the previous page, empty for the newest page.
 * @param {number} limit Page size, 0 for the site default.
 * @returns {Promise<Object>}
 */
export const getMessages = (courseId, before = '', limit = 0) => Ajax.call([{
    methodname: 'block_matrixchat_get_messages',
    args: {courseid: courseId, before, limit},
}])[0];

/**
 * Load events newer than a cursor.
 *
 * @param {number} courseId
 * @param {string} since
 * @returns {Promise<Object>}
 */
export const getUpdates = (courseId, since) => Ajax.call([{
    methodname: 'block_matrixchat_get_updates',
    args: {courseid: courseId, since},
}])[0];

/**
 * Set the read marker of the room.
 *
 * @param {number} courseId
 * @param {string} eventId
 * @returns {Promise<Object>}
 */
export const markRead = (courseId, eventId) => Ajax.call([{
    methodname: 'block_matrixchat_mark_read',
    args: {courseid: courseId, eventid: eventId},
}])[0];

/**
 * Send a text message.
 *
 * @param {number} courseId
 * @param {string} body
 * @param {string} txnId Transaction id, reused on retry so the server deduplicates.
 * @param {string} [replyTo=''] Event id of the message being replied to.
 * @returns {Promise<Object>}
 */
export const sendMessage = (courseId, body, txnId, replyTo = '') => Ajax.call([{
    methodname: 'block_matrixchat_send_message',
    args: {courseid: courseId, body, txnid: txnId, replyto: replyTo},
}])[0];

/**
 * Replace the text of an own message.
 *
 * @param {number} courseId
 * @param {string} eventId The message to edit.
 * @param {string} body The new text.
 * @param {string} txnId
 * @returns {Promise<Object>}
 */
export const editMessage = (courseId, eventId, body, txnId) => Ajax.call([{
    methodname: 'block_matrixchat_edit_message',
    args: {courseid: courseId, eventid: eventId, body, txnid: txnId},
}])[0];

/**
 * React to a message.
 *
 * @param {number} courseId
 * @param {string} eventId
 * @param {string} key
 * @param {string} txnId
 * @returns {Promise<Object>}
 */
export const react = (courseId, eventId, key, txnId) => Ajax.call([{
    methodname: 'block_matrixchat_react',
    args: {courseid: courseId, eventid: eventId, key, txnid: txnId},
}])[0];

/**
 * Delete an own message, attachment or reaction.
 *
 * @param {number} courseId
 * @param {string} eventId
 * @param {string} txnId
 * @returns {Promise<Object>}
 */
export const redactEvent = (courseId, eventId, txnId) => Ajax.call([{
    methodname: 'block_matrixchat_redact_event',
    args: {courseid: courseId, eventid: eventId, txnid: txnId},
}])[0];

/**
 * Turn the notifications about the chat of a course on or off.
 *
 * @param {number} courseId
 * @param {boolean} enabled
 * @returns {Promise<Object>} Resolves with {enabled}.
 */
export const setNotifications = (courseId, enabled) => Ajax.call([{
    methodname: 'block_matrixchat_set_notifications',
    args: {courseid: courseId, enabled},
}])[0];
