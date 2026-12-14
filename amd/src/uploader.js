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
 * File picking and multipart upload to the plugin's upload endpoint.
 *
 * core/ajax cannot send multipart bodies, so the upload goes to upload.php
 * which answers in the same JSON shape as the web services.
 *
 * @module     block_matrixchat/uploader
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Config from 'core/config';

/**
 * An error in the shape of the exceptions of core/ajax.
 *
 * @param {string} errorcode Error code, a string key of the plugin where one exists.
 * @param {string} message Technical message, for the console.
 * @returns {Error}
 */
const uploadError = (errorcode, message) => Object.assign(new Error(message), {errorcode});

export default class Uploader {
    /**
     * @param {HTMLInputElement} input The hidden file input.
     * @param {Object} options
     * @param {string} options.uploadUrl
     * @param {number} options.courseId
     * @param {number} options.maxBytes
     * @param {Function} options.onFile Called with the chosen File.
     * @param {Function} options.onTooLarge Called with the File when it exceeds maxBytes.
     */
    constructor(input, {uploadUrl, courseId, maxBytes, onFile, onTooLarge}) {
        this.input = input;
        this.uploadUrl = uploadUrl;
        this.courseId = courseId;
        this.maxBytes = maxBytes;
        this.onFile = onFile;
        this.onTooLarge = onTooLarge;

        this.input.addEventListener('change', () => {
            const file = this.input.files && this.input.files[0];
            this.input.value = '';
            if (!file) {
                return;
            }
            if (this.maxBytes > 0 && file.size > this.maxBytes) {
                this.onTooLarge(file);
                return;
            }
            this.onFile(file);
        });
    }

    /**
     * Open the file dialog. The input's accept attribute lists the allowed file types.
     */
    pick() {
        this.input.click();
    }

    /**
     * Upload a file and post it to the room.
     *
     * @param {File} file
     * @param {string} txnId
     * @returns {Promise<Object>} Resolves with {eventid}; rejects with an exception-like object.
     */
    async upload(file, txnId) {
        const body = new FormData();
        body.append('file', file, file.name);
        body.append('courseid', String(this.courseId));
        body.append('txnid', txnId);
        body.append('sesskey', Config.sesskey);

        let response;
        try {
            response = await fetch(this.uploadUrl, {method: 'POST', body, credentials: 'same-origin'});
        } catch (error) {
            throw uploadError('error:homeserverunreachable', error.message);
        }
        let data = null;
        try {
            data = await response.json();
        } catch (error) {
            data = null;
        }
        if (!response.ok || !data || data.error || !data.eventid) {
            // An exception of Moodle arrives as {error: <message>, errorcode: <code>}.
            throw uploadError(
                (data && (data.errorcode || data.error)) || `http_${response.status}`,
                (data && (data.message || data.error)) || response.statusText,
            );
        }
        return data;
    }
}
