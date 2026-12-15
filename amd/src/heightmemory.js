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
 * Remembers the height a user gave the message area.
 *
 * The message area carries the resize handle of the browser (CSS "resize: vertical"), like a text
 * area. Dragging it writes a pixel height into the style attribute of the element. This module
 * stores that height in the local storage of the browser, per user and course, and applies it
 * again when the chat is shown the next time.
 *
 * The height is kept in the browser and not on the server because it is a number of pixels that
 * fits one screen: on another device the height from the block settings is the better start.
 * A stored height belongs to the height from the block settings it was dragged away from. Once a
 * teacher changes that setting, everybody starts from the new height again.
 *
 * @module     block_matrixchat/heightmemory
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Pending from 'core/pending';

/** Smallest height in pixels that is applied again; the style sheet sets the same lower limit. */
const MIN_HEIGHT = 120;

/** Milliseconds without a further change after which a dragged height is stored. */
const SAVE_DELAY = 300;

/** A height in whole or fractional pixels, as the browser writes it while the handle is dragged. */
const PIXELS = /^(\d+(?:\.\d+)?)px$/;

export default class HeightMemory {
    /**
     * @param {HTMLElement} log The message area.
     * @param {number} userId Id of the current user.
     * @param {number} courseId Id of the course of the chat.
     */
    constructor(log, userId, courseId) {
        this.log = log;
        this.key = `block_matrixchat/height/${userId}/${courseId}`;
        /** @type {string} The height from the block settings, e.g. "70vh". */
        this.base = log.style.height;
        this.timer = null;
        this.pending = null;
    }

    /**
     * Apply the stored height and store every height the user drags from now on.
     */
    start() {
        this.restore();
        if ('MutationObserver' in window) {
            new MutationObserver(() => this.schedule()).observe(this.log, {attributes: true, attributeFilter: ['style']});
        }
    }

    /**
     * Apply the stored height, unless it was dragged from another height setting.
     */
    restore() {
        const stored = this.read();
        if (!stored || stored.base !== this.base) {
            return;
        }
        // A window can have become smaller since: a message area taller than the window helps nobody.
        const height = Math.max(MIN_HEIGHT, Math.min(stored.height, window.innerHeight));
        this.log.style.height = `${height}px`;
    }

    /**
     * Store the height once the handle has come to rest.
     */
    schedule() {
        if (!this.pending) {
            this.pending = new Pending('block_matrixchat/heightmemory:save');
        }
        window.clearTimeout(this.timer);
        this.timer = window.setTimeout(() => {
            this.save();
            this.pending.resolve();
            this.pending = null;
        }, SAVE_DELAY);
    }

    /**
     * The stored entry.
     *
     * @returns {{base: string, height: number}|null} Null when there is none or it cannot be read.
     */
    read() {
        try {
            const stored = JSON.parse(window.localStorage.getItem(this.key));
            if (stored && typeof stored.base === 'string' && Number.isFinite(stored.height) && stored.height > 0) {
                return stored;
            }
        } catch (error) {
            // The storage is blocked or holds something else: start from the height of the block settings.
        }
        return null;
    }

    /**
     * Store the current height, or forget the stored one when the user is back at the height of the block settings.
     */
    save() {
        const current = this.log.style.height;
        const match = PIXELS.exec(current);
        try {
            if (current === this.base) {
                window.localStorage.removeItem(this.key);
            } else if (match) {
                // Dragged below the lower limit the style attribute holds less than what is shown.
                const height = Math.max(MIN_HEIGHT, Math.round(parseFloat(match[1])));
                window.localStorage.setItem(this.key, JSON.stringify({base: this.base, height}));
            }
        } catch (error) {
            // The storage is full or blocked: the height is simply not remembered.
        }
    }
}
