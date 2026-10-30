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
 * Renders messages into the log: day separators, sender grouping and scroll handling.
 *
 * The log keeps the messages in chronological order. Messages of the same
 * sender within five minutes are grouped (avatar and name hidden), each day
 * starts with a date separator.
 *
 * @module     block_matrixchat/messagelist
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Templates from 'core/templates';

const SELECTORS = {
    MESSAGES: '[data-region="messages"]',
    MESSAGE: '[data-region="message"]',
    SEPARATOR: '[data-region="date-separator"]',
    UNREAD: '[data-region="unread-separator"]',
    STATUS: '[data-region="status"]',
    BODY: '[data-region="body"]',
};

const CLASSES = {
    GROUPED: 'block_matrixchat-message-grouped',
    SENDING: 'block_matrixchat-message-sending',
    UPLOADING: 'block_matrixchat-message-uploading',
    FAILED: 'block_matrixchat-message-failed',
};

/** Seconds within which messages of the same sender are grouped. */
const GROUP_WINDOW = 300;

/** Pixels from the bottom within which the user counts as "at the bottom". */
const BOTTOM_THRESHOLD = 40;

export default class MessageList {
    /**
     * @param {HTMLElement} log The scrollable log element.
     */
    constructor(log) {
        this.log = log;
        this.container = log.querySelector(SELECTORS.MESSAGES);
        this.knownIds = new Set();
    }

    /**
     * Whether the log is scrolled to (or near) the bottom.
     *
     * @returns {boolean}
     */
    isAtBottom() {
        return this.log.scrollHeight - this.log.scrollTop - this.log.clientHeight <= BOTTOM_THRESHOLD;
    }

    /**
     * Scroll to the newest message.
     */
    scrollToBottom() {
        this.log.scrollTop = this.log.scrollHeight;
    }

    /**
     * Whether a message is already shown.
     *
     * @param {string} eventId
     * @returns {boolean}
     */
    has(eventId) {
        return this.knownIds.has(eventId);
    }

    /**
     * Number of shown messages.
     *
     * @returns {number}
     */
    count() {
        return this.container.querySelectorAll(SELECTORS.MESSAGE).length;
    }

    /**
     * Find a message element.
     *
     * @param {string} eventId
     * @returns {HTMLElement|null}
     */
    find(eventId) {
        return this.container.querySelector(`${SELECTORS.MESSAGE}[data-eventid="${CSS.escape(eventId)}"]`);
    }

    /**
     * Append messages (oldest first) at the end of the log.
     *
     * @param {Object[]} messages
     * @returns {Promise<HTMLElement[]>} The appended elements.
     */
    async append(messages) {
        const elements = [];
        for (const message of messages) {
            if (message.replaces) {
                this.applyEdit(message);
                continue;
            }
            if (this.knownIds.has(message.id)) {
                continue;
            }
            const previous = this.lastMessageElement();
            const html = await this.renderChunk([message], previous);
            const fragment = this.toFragment(html);
            elements.push(...fragment.querySelectorAll(SELECTORS.MESSAGE));
            this.container.appendChild(fragment);
            this.knownIds.add(message.id);
        }
        return elements;
    }

    /**
     * Insert older messages (oldest first) at the top, keeping the scroll position stable.
     *
     * @param {Object[]} messages
     * @returns {Promise<void>}
     */
    async prepend(messages) {
        const fresh = messages.filter((message) => !message.replaces && !this.knownIds.has(message.id));
        if (!fresh.length) {
            return;
        }
        const html = await this.renderChunk(fresh, null);
        const fragment = this.toFragment(html);

        const firstExisting = this.firstMessageElement();
        const lastNew = fresh[fresh.length - 1];
        if (firstExisting) {
            // Re-evaluate the grouping and the date separator of the first existing message.
            const existingSeparator = this.separatorBefore(firstExisting);
            if (existingSeparator && existingSeparator.dataset.daykey === lastNew.daykey) {
                existingSeparator.remove();
            }
            firstExisting.classList.toggle(CLASSES.GROUPED, this.shouldGroup(firstExisting, lastNew));
        }

        const previousHeight = this.log.scrollHeight;
        const previousTop = this.log.scrollTop;
        this.container.insertBefore(fragment, this.container.firstChild);
        fresh.forEach((message) => this.knownIds.add(message.id));
        this.log.scrollTop = previousTop + (this.log.scrollHeight - previousHeight);
    }

    /**
     * Replace a locally rendered message by its confirmed version.
     *
     * @param {string} localId
     * @param {string} eventId
     */
    confirm(localId, eventId) {
        const element = this.find(localId);
        if (!element) {
            return;
        }
        element.dataset.eventid = eventId;
        element.classList.remove(CLASSES.SENDING, CLASSES.FAILED);
        const status = element.querySelector(SELECTORS.STATUS);
        if (status) {
            status.innerHTML = '';
        }
        this.knownIds.delete(localId);
        this.knownIds.add(eventId);
    }

    /**
     * Insert the "unread messages" line before the first message after an event.
     *
     * When the event is not shown (it is older than the loaded page) the line
     * goes before the first message.
     *
     * @param {string|null} afterEventId Event id the user has read up to.
     * @returns {Promise<HTMLElement|null>} The separator, or null when everything is read.
     */
    async insertUnreadSeparator(afterEventId) {
        const existing = this.container.querySelector(SELECTORS.UNREAD);
        if (existing) {
            existing.remove();
        }
        let target = null;
        const marker = afterEventId ? this.find(afterEventId) : null;
        if (marker) {
            let next = marker.nextElementSibling;
            while (next && !next.matches(SELECTORS.MESSAGE)) {
                next = next.nextElementSibling;
            }
            target = next;
        } else if (afterEventId) {
            target = this.firstMessageElement();
        }
        if (!target) {
            return null;
        }
        const {html} = await Templates.renderForPromise('block_matrixchat/unread_separator', {});
        const fragment = this.toFragment(html);
        const separator = fragment.querySelector(SELECTORS.UNREAD);
        // Keep the date line above the unread line when both precede the message.
        const before = this.separatorBefore(target) || target;
        this.container.insertBefore(fragment, before);
        return separator;
    }

    /**
     * Scroll so that an element inside the log is at the top of the visible area.
     *
     * @param {HTMLElement} element
     */
    scrollTo(element) {
        this.log.scrollTop = Math.max(0, element.offsetTop - this.log.offsetTop - 8);
    }

    /**
     * Event id of the newest confirmed message, or null.
     *
     * @returns {string|null}
     */
    lastConfirmedEventId() {
        const all = this.container.querySelectorAll(SELECTORS.MESSAGE);
        for (let i = all.length - 1; i >= 0; i--) {
            const id = all[i].dataset.eventid;
            if (id && !id.startsWith('local-')) {
                return id;
            }
        }
        return null;
    }

    /**
     * Replace a locally rendered message by the version received from the server.
     *
     * Server data carries the authoritative time labels and sender details.
     *
     * @param {string} localId
     * @param {Object} message
     * @returns {Promise<void>}
     */
    async replace(localId, message) {
        const element = this.find(localId);
        if (!element) {
            return;
        }
        let previous = element.previousElementSibling;
        while (previous && !previous.matches(SELECTORS.MESSAGE)) {
            previous = previous.previousElementSibling;
        }
        const html = await this.renderChunk([message], previous);
        const fragment = this.toFragment(html);
        const separator = fragment.querySelector(SELECTORS.SEPARATOR);
        if (separator && this.separatorBefore(element)) {
            separator.remove();
        }
        element.replaceWith(fragment);
        this.knownIds.delete(localId);
        this.knownIds.add(message.id);
    }

    /**
     * Mark a locally rendered message as failed.
     *
     * @param {string} localId
     * @returns {Promise<void>}
     */
    async markFailed(localId) {
        const element = this.find(localId);
        if (!element) {
            return;
        }
        element.classList.remove(CLASSES.SENDING, CLASSES.UPLOADING);
        element.classList.add(CLASSES.FAILED);
        const {html, js} = await Templates.renderForPromise('block_matrixchat/message', {
            id: localId, kind: 'text', html: '', sender: {}, failed: true,
        });
        const fragment = this.toFragment(html);
        const status = element.querySelector(SELECTORS.STATUS);
        const newStatus = fragment.querySelector(SELECTORS.STATUS);
        if (status && newStatus) {
            status.replaceWith(newStatus);
            Templates.runTemplateJS(js);
        }
    }

    /**
     * Mark a message as sending again (retry).
     *
     * @param {string} localId
     * @param {boolean} [uploading=false] Whether it is a file upload.
     */
    markSending(localId, uploading = false) {
        const element = this.find(localId);
        if (!element) {
            return;
        }
        element.classList.remove(CLASSES.FAILED);
        element.classList.add(uploading ? CLASSES.UPLOADING : CLASSES.SENDING);
        const status = element.querySelector(SELECTORS.STATUS);
        if (status) {
            status.innerHTML = '';
        }
    }

    /**
     * Apply an edit event to the message it replaces, if shown.
     *
     * @param {Object} edit The edit message (with "replaces").
     */
    applyEdit(edit) {
        const element = this.find(edit.replaces);
        if (!element) {
            return;
        }
        const body = element.querySelector(SELECTORS.BODY);
        if (!body) {
            return;
        }
        Templates.renderForPromise('block_matrixchat/message', {...edit, edited: true, redacted: edit.kind === 'redacted'})
            .then(({html}) => {
                const fragment = this.toFragment(html);
                const newBody = fragment.querySelector(SELECTORS.BODY);
                if (newBody) {
                    body.replaceWith(newBody);
                }
                return;
            })
            .catch(() => undefined);
    }

    /**
     * Render a chunk of messages with separators and grouping.
     *
     * @param {Object[]} messages Oldest first.
     * @param {HTMLElement|null} previousElement The message shown before the chunk, if any.
     * @returns {Promise<string>} HTML.
     */
    async renderChunk(messages, previousElement) {
        let previous = previousElement ? {
            sender: previousElement.dataset.sender,
            timestamp: Number(previousElement.dataset.timestamp),
            daykey: previousElement.dataset.daykey,
        } : null;

        const parts = [];
        for (const message of messages) {
            if (!previous || previous.daykey !== message.daykey) {
                const separator = await Templates.renderForPromise('block_matrixchat/date_separator', {
                    daykey: message.daykey,
                    daylabel: message.daylabel,
                });
                parts.push(separator.html);
            }
            const grouped = previous !== null
                && previous.daykey === message.daykey
                && previous.sender === message.sender.matrixid
                && message.timestamp - previous.timestamp < GROUP_WINDOW;
            const rendered = await Templates.renderForPromise('block_matrixchat/message', {
                ...message,
                grouped,
                redacted: message.kind === 'redacted',
                sending: message.state === 'sending',
                uploading: message.state === 'uploading',
                failed: message.state === 'failed',
            });
            parts.push(rendered.html);
            previous = {sender: message.sender.matrixid, timestamp: message.timestamp, daykey: message.daykey};
        }
        return parts.join('');
    }

    /**
     * Whether an existing element should be grouped after a message.
     *
     * @param {HTMLElement} element
     * @param {Object} message
     * @returns {boolean}
     */
    shouldGroup(element, message) {
        return element.dataset.daykey === message.daykey
            && element.dataset.sender === message.sender.matrixid
            && Number(element.dataset.timestamp) - message.timestamp < GROUP_WINDOW;
    }

    /**
     * The separator directly before an element, if any.
     *
     * @param {HTMLElement} element
     * @returns {HTMLElement|null}
     */
    separatorBefore(element) {
        const previous = element.previousElementSibling;
        return previous && previous.matches(SELECTORS.SEPARATOR) ? previous : null;
    }

    /**
     * The last message element.
     *
     * @returns {HTMLElement|null}
     */
    lastMessageElement() {
        const all = this.container.querySelectorAll(SELECTORS.MESSAGE);
        return all.length ? all[all.length - 1] : null;
    }

    /**
     * The first message element.
     *
     * @returns {HTMLElement|null}
     */
    firstMessageElement() {
        return this.container.querySelector(SELECTORS.MESSAGE);
    }

    /**
     * Parse HTML into a fragment.
     *
     * @param {string} html
     * @returns {DocumentFragment}
     */
    toFragment(html) {
        const template = document.createElement('template');
        template.innerHTML = html;
        return template.content;
    }
}
