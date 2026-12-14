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
 * Renders messages into the log: day separators, sender grouping, reactions,
 * quotes, deletions and scroll handling.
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
    REACTIONS: '[data-region="reactions"]',
    ACTIONS: '[data-region="actions"]',
    EDIT: '[data-action="edit"]',
    QUOTE: '[data-region="quote"]',
    SENDERNAME: '.block_matrixchat-sendername',
};

const CLASSES = {
    OWN: 'block_matrixchat-message-own',
    GROUPED: 'block_matrixchat-message-grouped',
    SENDING: 'block_matrixchat-message-sending',
    UPLOADING: 'block_matrixchat-message-uploading',
    FAILED: 'block_matrixchat-message-failed',
    REDACTED: 'block_matrixchat-kind-redacted',
    HIGHLIGHT: 'block_matrixchat-message-highlight',
    EDITING: 'block_matrixchat-message-editing',
    QUOTE_MISSING: 'block_matrixchat-quote-missing',
    LEAVING: 'block_matrixchat-unreadseparator-leaving',
};

/** Seconds within which messages of the same sender are grouped. */
const GROUP_WINDOW = 300;

/** Pixels from the bottom within which the user counts as "at the bottom". */
const BOTTOM_THRESHOLD = 40;

/** Milliseconds the "unread messages" line takes to fade out; matches the transition in the stylesheet. */
const FADE_DURATION = 400;

/** Characters of a quoted excerpt built from the DOM. */
const EXCERPT_LENGTH = 120;

export default class MessageList {
    /**
     * @param {HTMLElement} log The scrollable log element.
     * @param {Object} [options]
     * @param {boolean} [options.canPost=false] Whether react/reply actions are rendered.
     * @param {boolean} [options.canEdit=false] Whether own text messages get an edit action.
     * @param {boolean} [options.canDelete=false] Whether own messages get a delete action.
     * @param {boolean} [options.canModerate=false] Whether messages of others get a delete action.
     */
    constructor(log, {canPost = false, canEdit = false, canDelete = false, canModerate = false} = {}) {
        this.log = log;
        this.container = log.querySelector(SELECTORS.MESSAGES);
        this.canPost = canPost;
        this.canEdit = canEdit;
        /** @type {Map<string, string>} Plain text of the own messages that can be edited, by event id. */
        this.texts = new Map();
        this.canDelete = canDelete;
        this.canModerate = canModerate;
        this.knownIds = new Set();
        /** @type {Set<string>} Event ids of own messages still shown as rendered in the browser, without actions. */
        this.provisional = new Set();
        /** @type {Map<string, Object>} Reactions by reaction event id. */
        this.reactions = new Map();
        /** @type {Set<string>} Event ids known to be deleted. */
        this.redacted = new Set();
        /** @type {boolean} Whether the newest message is kept in view while the content changes its height. */
        this.pinned = true;
        this.lastTop = 0;
        this.followBottom();
    }

    /**
     * Keep the end of the newest message in view while the user has not scrolled away from it.
     *
     * The height of the log changes after the chat scrolled: images load late (also lazily, when the
     * block comes into the viewport), fonts arrive, the composer grows. Without this the newest message
     * slides out of view. Only scrolling up releases the pin, growing content never does.
     */
    followBottom() {
        this.log.addEventListener('scroll', () => {
            const top = this.log.scrollTop;
            if (this.isAtBottom()) {
                this.pinned = true;
            } else if (top < this.lastTop) {
                this.pinned = false;
            }
            this.lastTop = top;
        }, {passive: true});

        const restore = () => {
            if (this.pinned && !this.isAtBottom(0)) {
                this.log.scrollTop = this.log.scrollHeight;
                this.lastTop = this.log.scrollTop;
            }
        };
        if ('ResizeObserver' in window) {
            const observer = new ResizeObserver(restore);
            observer.observe(this.log);
            observer.observe(this.container);
        } else {
            // Load events do not bubble, so listen in the capture phase.
            this.log.addEventListener('load', restore, true);
        }
    }

    /**
     * Whether the chat keeps the newest message in view (the user has not scrolled up).
     *
     * @returns {boolean}
     */
    isPinned() {
        return this.pinned || this.isAtBottom();
    }

    /**
     * Whether the log is scrolled to (or near) the bottom.
     *
     * @param {number} [threshold] Distance from the bottom in pixels that still counts.
     * @returns {boolean}
     */
    isAtBottom(threshold = BOTTOM_THRESHOLD) {
        return this.log.scrollHeight - this.log.scrollTop - this.log.clientHeight <= threshold;
    }

    /**
     * Set the scroll position of the log.
     *
     * Scrolling done by the chat itself (first load, a new message, older messages loaded) is instant.
     * Only a jump the user asked for is smooth, and not with reduced motion.
     *
     * @param {number} top
     * @param {boolean} smooth
     */
    setScroll(top, smooth = false) {
        const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (smooth && !reduced && typeof this.log.scrollTo === 'function') {
            this.log.scrollTo({top, behavior: 'smooth'});
        } else {
            this.log.scrollTop = top;
        }
    }

    /**
     * Scroll to the newest message.
     *
     * @param {boolean} smooth Whether to scroll smoothly (a jump the user asked for).
     */
    scrollToBottom(smooth = false) {
        this.pinned = true;
        this.setScroll(this.log.scrollHeight, smooth);
        if (!smooth) {
            this.lastTop = this.log.scrollTop;
        }
    }

    /**
     * Scroll so that an element inside the log is at the top of the visible area.
     *
     * @param {HTMLElement} element
     * @param {boolean} smooth Whether to scroll smoothly (a jump the user asked for).
     */
    scrollTo(element, smooth = false) {
        // A jump away from the newest message: do not pull the view back when content grows.
        this.pinned = false;
        this.setScroll(Math.max(0, element.offsetTop - this.log.offsetTop - 8), smooth);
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
     * Whether a sent message still waits for its version from the server (with actions and the server time).
     *
     * @param {string} eventId
     * @returns {boolean}
     */
    isProvisional(eventId) {
        return this.provisional.has(eventId);
    }

    /**
     * Forget all messages, before the log is filled again.
     */
    reset() {
        this.container.innerHTML = '';
        this.knownIds.clear();
        this.provisional.clear();
        this.texts.clear();
        this.reactions.clear();
        this.redacted.clear();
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
            const added = Array.from(fragment.querySelectorAll(SELECTORS.MESSAGE));
            this.container.appendChild(fragment);
            this.knownIds.add(message.id);
            elements.push(...added);
            await this.afterInsert(added);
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
        const added = Array.from(fragment.querySelectorAll(SELECTORS.MESSAGE));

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
        await this.afterInsert(added);
        this.log.scrollTop = previousTop + (this.log.scrollHeight - previousHeight);
        // Older messages may complete quotes of messages shown before.
        this.resolveQuotes();
    }

    /**
     * Apply pending reactions and deletions to freshly inserted elements.
     *
     * @param {HTMLElement[]} elements
     * @returns {Promise<void>}
     */
    async afterInsert(elements) {
        for (const element of elements) {
            const id = element.dataset.eventid;
            if (this.redacted.has(id)) {
                await this.markRedacted(id);
            } else {
                await this.renderReactions(id);
            }
        }
        this.resolveQuotes(elements);
    }

    /**
     * Insert the "unread messages" line before the first message of somebody else after an event.
     *
     * When the event is not shown (it is older than the loaded page) the search starts at the first
     * message. The user's own messages are never unread: the line skips them, and there is no line
     * when nothing but own messages follows.
     *
     * @param {string|null} afterEventId Event id the user has read up to.
     * @returns {Promise<HTMLElement|null>} The separator, or null when everything is read.
     */
    async insertUnreadSeparator(afterEventId) {
        const existing = this.container.querySelector(SELECTORS.UNREAD);
        if (existing) {
            existing.remove();
        }
        if (!afterEventId) {
            return null;
        }
        const marker = this.find(afterEventId);
        let target = marker ? marker.nextElementSibling : this.firstMessageElement();
        while (target && (!target.matches(SELECTORS.MESSAGE) || target.classList.contains(CLASSES.OWN))) {
            target = target.nextElementSibling;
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
     * Fade out and remove the "unread messages" line, keeping the messages on screen where they are.
     *
     * @returns {Promise<void>}
     */
    async removeUnreadSeparator() {
        const separator = this.container.querySelector(SELECTORS.UNREAD);
        if (!separator) {
            return;
        }
        separator.classList.add(CLASSES.LEAVING);
        await new Promise((resolve) => setTimeout(resolve, FADE_DURATION));
        if (!separator.isConnected) {
            return;
        }
        // The message after the line must not move when the line is above the visible part of the log.
        let anchor = separator.nextElementSibling;
        while (anchor && !anchor.matches(SELECTORS.MESSAGE)) {
            anchor = anchor.nextElementSibling;
        }
        const above = separator.getBoundingClientRect().bottom <= this.log.getBoundingClientRect().top;
        const before = anchor ? anchor.getBoundingClientRect().top : 0;
        separator.remove();
        if (above && anchor && !this.pinned) {
            // Zero where the browser has anchored the scroll position itself.
            this.log.scrollTop += anchor.getBoundingClientRect().top - before;
        }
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
        const added = Array.from(fragment.querySelectorAll(SELECTORS.MESSAGE));
        element.replaceWith(fragment);
        this.knownIds.delete(localId);
        this.provisional.delete(localId);
        this.knownIds.add(message.id);
        await this.afterInsert(added);
    }

    /**
     * Give a locally rendered message its event id once the homeserver has accepted it.
     *
     * The message stays as rendered in the browser, without actions, until the next poll brings the
     * version of the server: see isProvisional() and replace().
     *
     * @param {string} localId
     * @param {string} eventId
     */
    confirm(localId, eventId) {
        const element = this.find(localId);
        if (!element) {
            return;
        }
        this.knownIds.delete(localId);
        const server = this.find(eventId);
        if (server) {
            // A poll was faster than the answer to sending and has added the version of the server already.
            let next = element.nextElementSibling;
            while (next && !next.matches(SELECTORS.MESSAGE)) {
                next = next.nextElementSibling;
            }
            if (next === server) {
                server.classList.toggle(CLASSES.GROUPED, element.classList.contains(CLASSES.GROUPED));
            }
            element.remove();
            return;
        }
        element.dataset.eventid = eventId;
        element.classList.remove(CLASSES.SENDING, CLASSES.UPLOADING, CLASSES.FAILED);
        const status = element.querySelector(SELECTORS.STATUS);
        if (status) {
            status.innerHTML = '';
        }
        this.knownIds.add(eventId);
        this.provisional.add(eventId);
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
     * The plain text of an own message that can be edited.
     *
     * @param {string} eventId
     * @returns {string|null} Null when the message cannot be edited.
     */
    textOf(eventId) {
        return this.texts.has(eventId) ? this.texts.get(eventId) : null;
    }

    /**
     * Mark the message that is being edited in the composer, or none.
     *
     * @param {string|null} eventId
     */
    setEditing(eventId) {
        this.container.querySelectorAll(`.${CLASSES.EDITING}`).forEach((element) => {
            element.classList.remove(CLASSES.EDITING);
        });
        const element = eventId ? this.find(eventId) : null;
        if (element) {
            element.classList.add(CLASSES.EDITING);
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
        if (this.texts.has(edit.replaces)) {
            if (edit.editable && typeof edit.text === 'string') {
                this.texts.set(edit.replaces, edit.text);
            } else {
                // Edited elsewhere into something that cannot be edited here, e.g. formatted text.
                this.texts.delete(edit.replaces);
                const button = element.querySelector(SELECTORS.EDIT);
                if (button) {
                    button.remove();
                }
            }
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
     * Record reactions from a page and render the affected messages.
     *
     * Reactions of messages that are not loaded yet are kept and applied once
     * the message appears.
     *
     * @param {Object[]} reactions
     * @returns {Promise<void>}
     */
    async applyReactions(reactions) {
        const targets = new Set();
        for (const reaction of reactions || []) {
            if (this.redacted.has(reaction.id)) {
                continue;
            }
            this.reactions.set(reaction.id, reaction);
            targets.add(reaction.targetid);
        }
        for (const targetId of targets) {
            await this.renderReactions(targetId);
        }
    }

    /**
     * Add a single reaction (e.g. the one the user just sent).
     *
     * @param {Object} reaction
     * @returns {Promise<void>}
     */
    async addReaction(reaction) {
        this.reactions.set(reaction.id, reaction);
        await this.renderReactions(reaction.targetid);
    }

    /**
     * Remove a reaction by its event id.
     *
     * @param {string} reactionId
     * @returns {Promise<void>}
     */
    async removeReaction(reactionId) {
        const reaction = this.reactions.get(reactionId);
        if (!reaction) {
            return;
        }
        this.reactions.delete(reactionId);
        await this.renderReactions(reaction.targetid);
    }

    /**
     * The reaction event id of the current user for a message and key, if any.
     *
     * @param {string} targetId
     * @param {string} key
     * @returns {string|null}
     */
    ownReactionId(targetId, key) {
        for (const [id, reaction] of this.reactions) {
            if (reaction.targetid === targetId && reaction.key === key && reaction.isown) {
                return id;
            }
        }
        return null;
    }

    /**
     * Re-render the reaction row of a message.
     *
     * @param {string} targetId
     * @returns {Promise<void>}
     */
    async renderReactions(targetId) {
        const element = this.find(targetId);
        if (!element) {
            return;
        }
        const row = element.querySelector(SELECTORS.REACTIONS);
        if (!row) {
            return;
        }
        if (element.classList.contains(CLASSES.REDACTED)) {
            row.innerHTML = '';
            return;
        }
        const groups = new Map();
        for (const reaction of this.reactions.values()) {
            if (reaction.targetid !== targetId) {
                continue;
            }
            const group = groups.get(reaction.key) || {key: reaction.key, count: 0, own: false, names: []};
            group.count++;
            group.own = group.own || reaction.isown;
            group.names.push(reaction.sender.name);
            groups.set(reaction.key, group);
        }
        const list = Array.from(groups.values()).map((group) => ({...group, names: group.names.join(', ')}));
        if (!list.length) {
            row.innerHTML = '';
            return;
        }
        const {html, js} = await Templates.renderForPromise('block_matrixchat/reactions', {
            reactions: list,
            canreact: this.canPost && !element.classList.contains(CLASSES.REDACTED),
        });
        Templates.replaceNodeContents(row, html, js);
    }

    /**
     * Apply deletions from a page.
     *
     * @param {Object[]} redactions
     * @returns {Promise<void>}
     */
    async applyRedactions(redactions) {
        for (const redaction of redactions || []) {
            const target = redaction.targetid;
            if (this.reactions.has(target)) {
                await this.removeReaction(target);
                continue;
            }
            this.redacted.add(target);
            await this.markRedacted(target);
        }
    }

    /**
     * Render a message as deleted.
     *
     * @param {string} eventId
     * @returns {Promise<void>}
     */
    async markRedacted(eventId) {
        this.redacted.add(eventId);
        this.texts.delete(eventId);
        const element = this.find(eventId);
        if (!element || element.classList.contains(CLASSES.REDACTED)) {
            return;
        }
        element.classList.add(CLASSES.REDACTED);
        const {html} = await Templates.renderForPromise('block_matrixchat/message', {
            id: eventId, kind: 'redacted', html: '', sender: {}, redacted: true,
        });
        const fragment = this.toFragment(html);
        const body = element.querySelector(SELECTORS.BODY);
        const newBody = fragment.querySelector(SELECTORS.BODY);
        if (body && newBody) {
            body.replaceWith(newBody);
        }
        [SELECTORS.ACTIONS, SELECTORS.REACTIONS, SELECTORS.QUOTE].forEach((selector) => {
            const node = element.querySelector(selector);
            if (node) {
                node.remove();
            }
        });
        // Reactions to a deleted message are meaningless.
        for (const [id, reaction] of this.reactions) {
            if (reaction.targetid === eventId) {
                this.reactions.delete(id);
            }
        }
    }

    /**
     * Fill quotes whose replied-to message is shown but was not part of the same page.
     *
     * @param {HTMLElement[]} [elements] Elements to check, defaults to all messages.
     */
    resolveQuotes(elements = null) {
        const quotes = elements
            ? elements.flatMap((element) => Array.from(element.querySelectorAll(`${SELECTORS.QUOTE}.${CLASSES.QUOTE_MISSING}`)))
            : Array.from(this.container.querySelectorAll(`${SELECTORS.QUOTE}.${CLASSES.QUOTE_MISSING}`));
        for (const quote of quotes) {
            const target = this.find(quote.dataset.target);
            if (!target) {
                continue;
            }
            const excerpt = this.excerptOf(target);
            if (excerpt === null) {
                continue;
            }
            quote.classList.remove(CLASSES.QUOTE_MISSING);
            quote.textContent = '';
            const name = document.createElement('span');
            name.className = 'block_matrixchat-quotename font-weight-bold fw-bold';
            name.textContent = this.senderNameOf(target);
            const text = document.createElement('span');
            text.className = 'block_matrixchat-quoteexcerpt';
            text.textContent = ' ' + excerpt;
            quote.append(name, text);
        }
    }

    /**
     * Quote data for a shown message.
     *
     * @param {string} eventId
     * @returns {Object|null} {id, name, excerpt} or null when not shown.
     */
    quoteOf(eventId) {
        const element = this.find(eventId);
        if (!element) {
            return null;
        }
        const excerpt = this.excerptOf(element);
        return {id: eventId, name: this.senderNameOf(element), excerpt: excerpt === null ? '' : excerpt};
    }

    /**
     * Plain text excerpt of a message element.
     *
     * @param {HTMLElement} element
     * @returns {string|null}
     */
    excerptOf(element) {
        const body = element.querySelector(SELECTORS.BODY);
        if (!body) {
            return null;
        }
        const image = body.querySelector('img');
        const file = body.querySelector('.block_matrixchat-filename');
        let text = body.textContent;
        if (image) {
            text = image.getAttribute('alt');
        } else if (file) {
            text = file.textContent;
        }
        text = (text || '').replace(/\s+/g, ' ').trim();
        return text.length > EXCERPT_LENGTH ? `${text.slice(0, EXCERPT_LENGTH - 1)}…` : text;
    }

    /**
     * Sender name of a message element.
     *
     * @param {HTMLElement} element
     * @returns {string}
     */
    senderNameOf(element) {
        const name = element.querySelector(SELECTORS.SENDERNAME);
        return name ? name.textContent.trim() : '';
    }

    /**
     * Briefly highlight a message.
     *
     * @param {HTMLElement} element
     */
    highlight(element) {
        element.classList.remove(CLASSES.HIGHLIGHT);
        // Force a reflow so the animation restarts.
        void element.offsetWidth;
        element.classList.add(CLASSES.HIGHLIGHT);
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
            const redacted = message.kind === 'redacted' || this.redacted.has(message.id);
            if (redacted) {
                this.redacted.add(message.id);
            }
            const local = Boolean(message.state);
            const editable = this.canPost && this.canEdit && !redacted && !local
                && Boolean(message.editable) && typeof message.text === 'string';
            if (editable) {
                this.texts.set(message.id, message.text);
            } else {
                this.texts.delete(message.id);
            }
            const rendered = await Templates.renderForPromise('block_matrixchat/message', {
                ...message,
                grouped,
                redacted,
                sending: message.state === 'sending',
                uploading: message.state === 'uploading',
                failed: message.state === 'failed',
                showactions: this.canPost && !redacted && !local,
                canedit: editable,
                candelete: message.isown ? this.canDelete : this.canModerate,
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
