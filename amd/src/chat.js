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
 * Controller of the course chat block.
 *
 * Loads the history, polls for updates, sends messages, files, reactions and
 * replies with optimistic rendering, deletes own messages and handles the
 * empty, error and access states.
 *
 * @module     block_matrixchat/chat
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';
import ModalDeleteCancel from 'core/modal_delete_cancel';
import ModalEvents from 'core/modal_events';
import Pending from 'core/pending';
import Templates from 'core/templates';
import {add as addToast} from 'core/toast';
import * as Repository from './repository';
import Poller from './poller';
import Composer from './composer';
import MessageList from './messagelist';
import Uploader from './uploader';
import Lightbox from './lightbox';
import SafeArea from './safearea';
import HeightMemory from './heightmemory';

const SELECTORS = {
    LOG: '[data-region="log"]',
    SENTINEL: '[data-region="sentinel"]',
    LOADING_OLDER: '[data-region="loading-older"]',
    STATE: '[data-region="state"]',
    MESSAGES: '[data-region="messages"]',
    COMPOSER: '[data-region="composer"]',
    MEMBERCOUNT: '[data-region="membercount"]',
    ROOMNAME: '[data-region="roomname"]',
    NEW_MESSAGES: '[data-action="scroll-to-bottom"]',
    RETRY_LOAD: '[data-action="retry-load"]',
    TOGGLE_NOTIFICATIONS: '[data-action="toggle-notifications"]',
    RETRY_SEND: '[data-action="retry"]',
    MESSAGE: '[data-region="message"]',
    FILE_INPUT: '[data-region="file-input"]',
    ATTACH: '[data-action="attach"]',
    EMOJI_TOGGLE: '[data-action="toggle-emoji-picker"]',
    REACT: '[data-action="react"]',
    TOGGLE_REACTION: '[data-action="toggle-reaction"]',
    REPLY: '[data-action="reply"]',
    EDIT: '[data-action="edit"]',
    DELETE: '[data-action="delete"]',
    JUMP_TO: '[data-action="jump-to"]',
    IMAGE_LINK: '.block_matrixchat-media-image',
};

/** Milliseconds to wait before sending a read marker. */
const READ_MARKER_DELAY = 1500;

/** Milliseconds the "unread messages" line stays once the user has seen it. */
const UNREAD_LINE_LIFETIME = 10000;

/** Error codes that describe a permanent state rather than a transient failure. */
const PERMANENT_ERRORS = {
    'error:notconfigured': {state: 'notconfigured', type: 'info'},
    'error:notenrolled': {state: 'notenrolled', type: 'info'},
    'error:noaccess': {state: 'noaccess', type: 'warning'},
    'error:notmember': {state: 'noaccess', type: 'warning'},
    'error:nomatrixuser': {state: 'settingup', type: 'info'},
    'error:tokenfailed': {state: 'settingup', type: 'info'},
    'error:encrypted': {state: 'encrypted', type: 'warning'},
};

class Chat {
    /**
     * @param {HTMLElement} root The chat root element.
     * @param {Object} config Configuration from PHP.
     */
    constructor(root, config) {
        this.root = root;
        this.config = config;
        this.log = root.querySelector(SELECTORS.LOG);
        this.stateRegion = root.querySelector(SELECTORS.STATE);
        this.loadingOlder = root.querySelector(SELECTORS.LOADING_OLDER);
        this.newMessagesButton = root.querySelector(SELECTORS.NEW_MESSAGES);
        this.memberCount = root.querySelector(SELECTORS.MEMBERCOUNT);
        this.roomName = root.querySelector(SELECTORS.ROOMNAME);

        // Before the first message is shown: the chat then scrolls to its end in the height the user chose.
        new HeightMemory(this.log, config.self.userid, config.courseId).start();

        this.list = new MessageList(this.log, {
            canPost: config.canPost,
            canEdit: config.canEdit,
            canDelete: config.canDelete,
            canModerate: config.canModerate,
        });
        this.before = null;
        this.since = null;
        this.hasOlder = false;
        this.loadingHistory = false;
        this.pending = new Map();
        this.readMarker = null;
        this.lastMarked = null;
        this.markTimer = null;
        /** @type {boolean} Whether the message area is on screen; without it nothing counts as read. */
        this.inViewport = true;
        /** The "unread messages" line: its observer, whether it is on screen and the timer that removes it. */
        this.unreadObserver = null;
        this.unreadOnScreen = false;
        this.unreadTimer = null;
        this.lightbox = new Lightbox(this.log);
        this.poller = new Poller(() => this.poll(), {interval: config.pollInterval * 1000});

        const composerForm = root.querySelector(SELECTORS.COMPOSER);
        this.composer = composerForm ? new Composer(composerForm, {
            maxLength: config.maxLength,
            onSend: (body, reply) => this.send(body, reply),
            onEdit: (target, body) => this.editMessage(target, body),
            onEditEnd: () => this.list.setEditing(null),
            root,
        }) : null;

        const fileInput = root.querySelector(SELECTORS.FILE_INPUT);
        this.uploader = (config.uploadEnabled && fileInput) ? new Uploader(fileInput, {
            uploadUrl: config.uploadUrl,
            courseId: config.courseId,
            maxBytes: config.maxUploadBytes,
            onFile: (file) => this.sendFile(file),
            onTooLarge: () => this.showTooLarge(),
        }) : null;

        this.registerEvents();
    }

    /**
     * Wire up DOM events.
     */
    registerEvents() {
        this.root.addEventListener('click', (event) => this.handleClick(event));

        this.log.addEventListener('scroll', () => {
            if (this.list.isAtBottom()) {
                this.hideNewMessages();
                this.scheduleMarkRead();
            }
        });
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) {
                this.scheduleMarkRead();
                this.checkUnreadLine();
            }
        });

        if ('IntersectionObserver' in window) {
            // The chat opens at the newest message even when the block is further down the page:
            // the messages are read once the user has scrolled to it, not when the page loads.
            this.inViewport = false;
            new IntersectionObserver((entries) => {
                this.inViewport = entries[entries.length - 1].isIntersecting;
                if (this.inViewport) {
                    this.scheduleMarkRead();
                }
            }, {threshold: 0.5}).observe(this.log);
        }

        const sentinel = this.root.querySelector(SELECTORS.SENTINEL);
        if (sentinel && 'IntersectionObserver' in window) {
            this.observer = new IntersectionObserver((entries) => {
                if (entries.some((entry) => entry.isIntersecting)) {
                    this.loadOlder();
                }
            }, {root: this.log, rootMargin: '80px 0px 0px 0px'});
        }
    }

    /**
     * Delegated click handling for all actions of the block.
     *
     * @param {MouseEvent} event
     */
    handleClick(event) {
        const target = event.target;
        const message = target.closest(SELECTORS.MESSAGE);
        const eventId = message ? message.dataset.eventid : null;

        if (eventId && this.handleMessageAction(target, eventId)) {
            return;
        }
        this.handleBlockAction(target, event);
    }

    /**
     * The actions on one message: retry, reactions, reply, edit and delete.
     *
     * @param {HTMLElement} target The clicked element.
     * @param {string} eventId Event id of the message the click was in.
     * @returns {boolean} Whether the click was one of these actions.
     */
    handleMessageAction(target, eventId) {
        if (target.closest(SELECTORS.RETRY_SEND)) {
            this.retry(eventId);
        } else if (target.closest(SELECTORS.TOGGLE_REACTION)) {
            this.toggleReaction(eventId, target.closest(SELECTORS.TOGGLE_REACTION).dataset.key);
        } else if (target.closest(SELECTORS.REACT) && this.composer) {
            this.composer.pickEmoji((emoji) => this.react(eventId, emoji));
        } else if (target.closest(SELECTORS.REPLY) && this.composer) {
            const quote = this.list.quoteOf(eventId);
            if (quote) {
                this.composer.setReply(quote);
            }
        } else if (target.closest(SELECTORS.EDIT) && this.composer) {
            this.startEdit(eventId);
        } else if (target.closest(SELECTORS.DELETE)) {
            this.confirmDelete(eventId);
        } else {
            return false;
        }
        return true;
    }

    /**
     * The actions that do not belong to one message: loading, notifications, the composer buttons,
     * jumping to a quoted message and opening an image.
     *
     * @param {HTMLElement} target The clicked element.
     * @param {MouseEvent} event
     */
    handleBlockAction(target, event) {
        if (target.closest(SELECTORS.RETRY_LOAD)) {
            this.load();
        } else if (target.closest(SELECTORS.TOGGLE_NOTIFICATIONS)) {
            this.toggleNotifications(target.closest(SELECTORS.TOGGLE_NOTIFICATIONS));
        } else if (target.closest(SELECTORS.NEW_MESSAGES)) {
            this.list.scrollToBottom(true);
            this.hideNewMessages();
        } else if (target.closest(SELECTORS.EMOJI_TOGGLE) && this.composer) {
            this.composer.toggleEmojiPicker();
        } else if (target.closest(SELECTORS.ATTACH) && this.uploader) {
            this.uploader.pick();
        } else if (target.closest(SELECTORS.JUMP_TO)) {
            this.jumpTo(target.closest(SELECTORS.JUMP_TO).dataset.target);
        } else if (target.closest(SELECTORS.IMAGE_LINK) && !event.ctrlKey && !event.metaKey && !event.shiftKey) {
            // Ctrl/Cmd/Shift+click keeps the browser behaviour (new tab or window).
            event.preventDefault();
            this.lightbox.open(target.closest(SELECTORS.IMAGE_LINK));
        }
    }

    /**
     * Initial load of the newest page.
     *
     * @returns {Promise<void>}
     */
    async load() {
        const pending = new Pending('block_matrixchat/chat:load');
        this.poller.stop();
        this.showLoading();
        try {
            const result = await Repository.getMessages(this.config.courseId, '', this.config.pageSize);
            this.applyRoomInfo(result);
            this.before = result.before || null;
            this.since = result.since || null;
            this.hasOlder = this.before !== null;
            this.readMarker = result.readmarker || null;

            this.clearState();
            this.list.reset();
            await this.list.applyRedactions(result.redactions);
            await this.list.append(result.messages);
            await this.list.applyReactions(result.reactions);
            // The chat always opens at the newest message; the line shows where the unread ones start.
            this.watchUnreadLine(await this.list.insertUnreadSeparator(this.readMarker));
            this.list.scrollToBottom();
            if (!result.messages.length) {
                await this.showState('nomessages', 'secondary');
            }
            this.scheduleMarkRead();
            if (this.observer && this.hasOlder) {
                this.observer.observe(this.root.querySelector(SELECTORS.SENTINEL));
            }
            if (this.since) {
                this.poller.start();
            }
        } catch (error) {
            await this.showError(error, true);
        } finally {
            pending.resolve();
        }
    }

    /**
     * Load the page before the oldest shown message.
     *
     * @returns {Promise<void>}
     */
    async loadOlder() {
        if (!this.hasOlder || this.loadingHistory || !this.before) {
            return;
        }
        const pending = new Pending('block_matrixchat/chat:loadOlder');
        this.loadingHistory = true;
        this.loadingOlder.classList.remove('d-none');
        try {
            const result = await Repository.getMessages(this.config.courseId, this.before, this.config.pageSize);
            this.before = result.before || null;
            this.hasOlder = this.before !== null;
            await this.list.applyRedactions(result.redactions);
            await this.list.prepend(result.messages);
            await this.list.applyReactions(result.reactions);
            if (!this.hasOlder && this.observer) {
                this.observer.disconnect();
            }
        } catch (error) {
            // Keep the already loaded history; the next scroll retries.
            window.console.warn('block_matrixchat: loading older messages failed', error);
        } finally {
            this.loadingOlder.classList.add('d-none');
            this.loadingHistory = false;
            pending.resolve();
        }
    }

    /**
     * Fetch updates since the last cursor.
     *
     * @returns {Promise<void>}
     */
    async poll() {
        if (!this.since) {
            return;
        }
        try {
            const result = await Repository.getUpdates(this.config.courseId, this.since);
            this.since = result.since || this.since;
            await this.receive(result.messages);
            await this.list.applyReactions(result.reactions);
            await this.list.applyRedactions(result.redactions);
            this.clearTransientState();
        } catch (error) {
            if (error && PERMANENT_ERRORS[error.errorcode]) {
                this.poller.stop();
                await this.showError(error, false);
                return;
            }
            await this.showError(error, false, true);
            throw error;
        }
    }

    /**
     * Add received messages, honouring the scroll position.
     *
     * @param {Object[]} messages
     * @returns {Promise<void>}
     */
    async receive(messages) {
        if (!messages.length) {
            return;
        }
        const atBottom = this.list.isPinned();
        const fresh = [];
        let confirmed = false;
        for (const message of messages) {
            // A message of ours that is still shown as "sending": swap in the server version.
            const local = message.txnid ? this.pending.get(message.txnid) : null;
            if (local) {
                await this.list.replace(local.localId, message);
                this.pending.delete(message.txnid);
                confirmed = true;
                continue;
            }
            if (this.list.isProvisional(message.id)) {
                // Confirmed by send_message before the poll: swap in the server version, which has the
                // actions (reply, edit, delete) and the correct time label. Not every homeserver returns
                // the transaction id, so this must not depend on it.
                await this.list.replace(message.id, message);
                confirmed = true;
                continue;
            }
            fresh.push(message);
        }
        this.clearState();
        const added = await this.list.append(fresh);
        if (!added.length) {
            if (confirmed) {
                // An own message got its event id: it is the newest one the user has read.
                this.scheduleMarkRead();
            }
            return;
        }
        if (atBottom || fresh.every((message) => message.isown)) {
            this.list.scrollToBottom();
            this.scheduleMarkRead();
        } else {
            this.showNewMessages();
        }
    }

    /**
     * Remove the "unread messages" line some seconds after the user has seen it.
     *
     * Seen means: most of the line is on screen while the browser tab is in front. From then on the
     * countdown runs, also when the line is scrolled away. Not the whole line is asked for, because at
     * the very edge of the log a fraction of a pixel may be cut off.
     *
     * @param {HTMLElement|null} separator The line, or null when there is none.
     */
    watchUnreadLine(separator) {
        if (this.unreadObserver) {
            this.unreadObserver.disconnect();
            this.unreadObserver = null;
        }
        if (this.unreadTimer !== null) {
            clearTimeout(this.unreadTimer);
            this.unreadTimer = null;
        }
        this.unreadOnScreen = false;
        if (!separator || !('IntersectionObserver' in window)) {
            return;
        }
        this.unreadObserver = new IntersectionObserver((entries) => {
            this.unreadOnScreen = entries[entries.length - 1].isIntersecting;
            this.checkUnreadLine();
        }, {threshold: 0.75});
        this.unreadObserver.observe(separator);
    }

    /**
     * Start the countdown of the "unread messages" line if the user can see it now.
     */
    checkUnreadLine() {
        if (!this.unreadObserver || !this.unreadOnScreen || document.hidden) {
            return;
        }
        this.unreadObserver.disconnect();
        this.unreadObserver = null;
        this.unreadTimer = setTimeout(() => {
            this.unreadTimer = null;
            this.list.removeUnreadSeparator();
        }, UNREAD_LINE_LIFETIME);
    }

    /**
     * Send the read marker once the newest message has been visible for a moment.
     */
    scheduleMarkRead() {
        if (this.markTimer !== null) {
            clearTimeout(this.markTimer);
        }
        this.markTimer = setTimeout(() => {
            this.markTimer = null;
            this.markRead();
        }, READ_MARKER_DELAY);
    }

    /**
     * Set the read marker to the newest shown message if the user can see it.
     *
     * @returns {Promise<void>}
     */
    async markRead() {
        if (document.hidden || !this.inViewport || !this.list.isAtBottom()) {
            return;
        }
        const eventId = this.list.lastConfirmedEventId();
        if (!eventId || eventId === this.lastMarked) {
            return;
        }
        this.lastMarked = eventId;
        try {
            await Repository.markRead(this.config.courseId, eventId);
        } catch (error) {
            // Receipts are best effort.
            this.lastMarked = null;
        }
    }

    /**
     * Send a message with optimistic rendering.
     *
     * @param {string} body
     * @param {Object|null} [reply=null] Quote of the message replied to.
     * @returns {Promise<void>}
     */
    async send(body, reply = null) {
        const txnId = this.createTxnId();
        const localId = `local-${txnId}`;
        const message = {
            ...this.localMessage(localId),
            kind: 'text',
            html: this.escape(body).replace(/\n/g, '<br>'),
            state: 'sending',
        };
        if (reply) {
            message.replyto = reply.id;
            message.replyquote = reply;
        }
        this.pending.set(txnId, {localId, body, replyTo: reply ? reply.id : ''});
        this.clearState();
        await this.list.append([message]);
        this.list.scrollToBottom();
        await this.transmit(txnId);
    }

    /**
     * Upload a file with optimistic rendering.
     *
     * @param {File} file
     * @returns {Promise<void>}
     */
    async sendFile(file) {
        const txnId = this.createTxnId();
        const localId = `local-${txnId}`;
        const isImage = file.type.startsWith('image/');
        const message = {
            ...this.localMessage(localId),
            kind: isImage ? 'image' : 'file',
            html: '',
            media: {
                name: file.name,
                url: '#',
                thumburl: isImage ? URL.createObjectURL(file) : '',
                isimage: isImage,
                sizelabel: this.formatSize(file.size),
                width: 0,
                height: 0,
            },
            state: 'uploading',
        };
        this.pending.set(txnId, {localId, file});
        this.clearState();
        await this.list.append([message]);
        this.list.scrollToBottom();
        await this.transmit(txnId);
    }

    /**
     * Skeleton of a message shown before the server confirms it.
     *
     * @param {string} localId
     * @returns {Object}
     */
    localMessage(localId) {
        const now = Math.floor(Date.now() / 1000);
        return {
            id: localId,
            timestamp: now,
            datetime: new Date(now * 1000).toISOString(),
            timelabel: new Date(now * 1000).toLocaleTimeString([], {hour: '2-digit', minute: '2-digit'}),
            fulltimelabel: new Date(now * 1000).toLocaleString(),
            daykey: this.lastDayKey() || new Date().toISOString().slice(0, 10),
            daylabel: '',
            sender: {...this.config.self},
            isown: true,
            edited: false,
        };
    }

    /**
     * Retry a failed message.
     *
     * @param {string} localId
     * @returns {Promise<void>}
     */
    async retry(localId) {
        const txnId = localId.replace(/^local-/, '');
        const entry = this.pending.get(txnId);
        if (!entry) {
            return;
        }
        this.list.markSending(localId, Boolean(entry.file));
        await this.transmit(txnId);
    }

    /**
     * Call the web service (or upload endpoint) for a pending message.
     *
     * @param {string} txnId
     * @returns {Promise<void>}
     */
    async transmit(txnId) {
        const entry = this.pending.get(txnId);
        if (!entry) {
            return;
        }
        const pending = new Pending('block_matrixchat/chat:send');
        try {
            const result = entry.file
                ? await this.uploader.upload(entry.file, txnId)
                : await Repository.sendMessage(this.config.courseId, entry.body, txnId, entry.replyTo || '');
            if (this.pending.has(txnId)) {
                this.list.confirm(entry.localId, result.eventid);
                this.pending.delete(txnId);
                // The own message has its event id now: it is the newest one the user has read.
                this.scheduleMarkRead();
            }
            this.poller.resetBackoff();
            this.poller.pollNow();
        } catch (error) {
            if (error && PERMANENT_ERRORS[error.errorcode]) {
                await this.showError(error, false);
            } else if (error && error.errorcode && error.errorcode.startsWith('error:file')) {
                // Validation errors of uploads are final: drop the message and explain.
                await this.showState('upload', 'warning', false, error.message);
                this.stateRegion.dataset.transient = '1';
                const element = this.list.find(entry.localId);
                if (element) {
                    element.remove();
                }
                this.pending.delete(txnId);
                return;
            }
            await this.list.markFailed(entry.localId);
        } finally {
            pending.resolve();
        }
    }

    /**
     * Add a reaction to a message.
     *
     * @param {string} eventId
     * @param {string} key
     * @returns {Promise<void>}
     */
    async react(eventId, key) {
        if (this.list.ownReactionId(eventId, key)) {
            return;
        }
        const pending = new Pending('block_matrixchat/chat:react');
        try {
            const result = await Repository.react(this.config.courseId, eventId, key, this.createTxnId());
            await this.list.addReaction({
                id: result.eventid,
                targetid: eventId,
                key,
                sender: {matrixid: 'self', name: await getString('you', 'block_matrixchat')},
                isown: true,
                timestamp: Math.floor(Date.now() / 1000),
            });
        } catch (error) {
            await this.showError(error, false, true);
        } finally {
            pending.resolve();
        }
    }

    /**
     * Put the text of an own message into the composer for editing.
     *
     * @param {string} eventId
     */
    startEdit(eventId) {
        const text = this.list.textOf(eventId);
        if (text === null) {
            return;
        }
        this.composer.setEdit({id: eventId, text});
        this.list.setEditing(eventId);
    }

    /**
     * Save the new text of an own message.
     *
     * The message shows the new text at once; the next poll brings the version formatted by the server.
     * When saving fails, the composer gets the text back so that nothing typed is lost.
     *
     * @param {Object} target The edited message: {id, text}.
     * @param {string} body The new text.
     * @returns {Promise<void>}
     */
    async editMessage(target, body) {
        if (body === target.text) {
            return;
        }
        const pending = new Pending('block_matrixchat/chat:edit');
        try {
            await Repository.editMessage(this.config.courseId, target.id, body, this.createTxnId());
            this.list.applyEdit({
                replaces: target.id,
                kind: 'text',
                html: this.escape(body).replace(/\n/g, '<br>'),
                sender: {},
                editable: true,
                text: body,
            });
            this.poller.pollNow();
        } catch (error) {
            await this.showError(error, false, true);
            if (this.list.textOf(target.id) !== null) {
                this.composer.setEdit(target, body);
                this.list.setEditing(target.id);
            }
        } finally {
            pending.resolve();
        }
    }

    /**
     * Add or remove the user's reaction with a key.
     *
     * @param {string} eventId
     * @param {string} key
     * @returns {Promise<void>}
     */
    async toggleReaction(eventId, key) {
        const own = this.list.ownReactionId(eventId, key);
        if (!own) {
            await this.react(eventId, key);
            return;
        }
        const pending = new Pending('block_matrixchat/chat:unreact');
        try {
            await Repository.redactEvent(this.config.courseId, own, this.createTxnId());
            await this.list.removeReaction(own);
        } catch (error) {
            await this.showError(error, false, true);
        } finally {
            pending.resolve();
        }
    }

    /**
     * Ask for confirmation, then delete an own message.
     *
     * @param {string} eventId
     * @returns {Promise<void>}
     */
    async confirmDelete(eventId) {
        const element = this.list.find(eventId);
        const own = !element || element.classList.contains('block_matrixchat-message-own');
        const sender = element ? element.querySelector('.block_matrixchat-sendername') : null;
        const modal = await ModalDeleteCancel.create({
            title: getString('deletemessage', 'block_matrixchat'),
            body: own ? getString('deletemessageconfirm', 'block_matrixchat')
                : getString('deleteothermessageconfirm', 'block_matrixchat', sender ? sender.textContent.trim() : ''),
            show: true,
            removeOnClose: true,
        });
        modal.getRoot().on(ModalEvents.delete, () => {
            this.deleteMessage(eventId);
        });
    }

    /**
     * Delete a message: an own one, or (moderators) one of another participant.
     *
     * @param {string} eventId
     * @returns {Promise<void>}
     */
    async deleteMessage(eventId) {
        const pending = new Pending('block_matrixchat/chat:delete');
        try {
            await Repository.redactEvent(this.config.courseId, eventId, this.createTxnId());
            await this.list.markRedacted(eventId);
        } catch (error) {
            await this.showError(error, false, true);
        } finally {
            pending.resolve();
        }
    }

    /**
     * Turn the notifications about this chat on or off.
     *
     * @param {HTMLButtonElement} button The bell button; aria-pressed holds the current state.
     * @returns {Promise<void>}
     */
    async toggleNotifications(button) {
        const pending = new Pending('block_matrixchat/chat:notifications');
        const wanted = button.getAttribute('aria-pressed') !== 'true';
        button.disabled = true;
        try {
            const result = await Repository.setNotifications(this.config.courseId, wanted);
            button.setAttribute('aria-pressed', result.enabled ? 'true' : 'false');
            await addToast(await getString(result.enabled ? 'notificationson' : 'notificationsoff', 'block_matrixchat'));
        } catch (error) {
            await this.showError(error, false, true);
        } finally {
            button.disabled = false;
            pending.resolve();
        }
    }

    /**
     * Scroll to a shown message and highlight it.
     *
     * @param {string} eventId
     */
    jumpTo(eventId) {
        const element = this.list.find(eventId);
        if (!element) {
            return;
        }
        this.list.scrollTo(element, true);
        this.list.highlight(element);
        element.focus({preventScroll: true});
    }

    /**
     * Tell the user the chosen file exceeds the limit.
     *
     * @returns {Promise<void>}
     */
    async showTooLarge() {
        const text = await getString('error:filetoolarge', 'block_matrixchat', this.formatSize(this.config.maxUploadBytes));
        await this.showState('toolarge', 'warning', false, text);
        this.stateRegion.dataset.transient = '1';
    }

    /**
     * Human readable file size.
     *
     * @param {number} bytes
     * @returns {string}
     */
    formatSize(bytes) {
        if (bytes >= 1048576) {
            return `${(bytes / 1048576).toFixed(1)} MB`;
        }
        if (bytes >= 1024) {
            return `${Math.round(bytes / 1024)} KB`;
        }
        return `${bytes} B`;
    }

    /**
     * Update header information from a get_messages result.
     *
     * @param {Object} result
     */
    applyRoomInfo(result) {
        if (result.room && this.roomName && result.room.name) {
            this.roomName.textContent = result.room.name;
        }
        if (result.room && this.memberCount) {
            const count = result.room.membercount;
            const promise = count === 1
                ? getString('membercountone', 'block_matrixchat')
                : getString('membercount', 'block_matrixchat', count);
            promise.then((text) => {
                this.memberCount.textContent = text;
                return;
            }).catch(() => undefined);
        }
        if (this.composer) {
            this.composer.setEnabled(Boolean(result.canpost));
        }
    }

    /**
     * Show the loading indicator in the state region.
     */
    showLoading() {
        this.stateRegion.classList.remove('d-none');
    }

    /**
     * Show a state notice.
     *
     * @param {string} state Language string key suffix ("state:<state>").
     * @param {string} type Bootstrap alert type.
     * @param {boolean} [retry=false] Show a retry button.
     * @param {string} [message] Message text overriding the language string.
     * @returns {Promise<void>}
     */
    async showState(state, type, retry = false, message = null) {
        const text = message || await getString(`state:${state}`, 'block_matrixchat');
        const {html, js} = await Templates.renderForPromise('block_matrixchat/notice', {state, type, message: text, retry});
        Templates.replaceNodeContents(this.stateRegion, html, js);
        this.stateRegion.classList.remove('d-none');
        this.stateRegion.dataset.transient = retry ? '1' : '';
    }

    /**
     * Render an error from a web service call.
     *
     * @param {Object} error The rejection.
     * @param {boolean} retry Offer a retry of the initial load.
     * @param {boolean} [transient=false] Whether the notice disappears on the next successful poll.
     * @returns {Promise<void>}
     */
    async showError(error, retry, transient = false) {
        const code = error && error.errorcode;
        const permanent = PERMANENT_ERRORS[code];
        if (permanent) {
            if (this.composer) {
                this.composer.setEnabled(false);
            }
            await this.showState(permanent.state, permanent.type, false);
            return;
        }
        if (code === 'error:homeserverunreachable' || code === 'error:matrixerror' || !code) {
            await this.showState('unreachable', 'warning', retry);
        } else {
            await this.showState('unreachable', 'warning', retry, error.message);
        }
        this.stateRegion.dataset.transient = transient ? '1' : '';
    }

    /**
     * Hide the state region.
     */
    clearState() {
        this.stateRegion.classList.add('d-none');
        this.stateRegion.innerHTML = '';
        this.stateRegion.dataset.transient = '';
    }

    /**
     * Hide a transient error notice after a successful poll.
     */
    clearTransientState() {
        if (this.stateRegion.dataset.transient === '1') {
            this.clearState();
        }
    }

    /**
     * Show the "new messages" pill.
     */
    showNewMessages() {
        this.newMessagesButton.classList.remove('d-none');
    }

    /**
     * Hide the "new messages" pill.
     */
    hideNewMessages() {
        this.newMessagesButton.classList.add('d-none');
    }

    /**
     * Day key of the newest shown message, if any.
     *
     * @returns {string|null}
     */
    lastDayKey() {
        const last = this.list.lastMessageElement();
        return last ? last.dataset.daykey : null;
    }

    /**
     * Random transaction id.
     *
     * @returns {string}
     */
    createTxnId() {
        if (window.crypto && window.crypto.randomUUID) {
            return window.crypto.randomUUID().replace(/-/g, '');
        }
        return `${Date.now().toString(36)}${Math.random().toString(36).slice(2, 12)}`;
    }

    /**
     * Escape text for HTML.
     *
     * @param {string} text
     * @returns {string}
     */
    escape(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
}

/**
 * Initialise a chat block.
 *
 * @param {Object} config
 * @param {string} config.rootId Id of the chat root element.
 * @param {number} config.courseId
 * @param {number} config.pollInterval Seconds.
 * @param {number} config.pageSize
 * @param {number} config.maxLength
 * @param {boolean} config.canPost
 * @param {boolean} config.canEdit Whether the user may edit own text messages.
 * @param {boolean} config.canDelete Whether the user may delete own messages.
 * @param {boolean} config.canModerate Whether the user may delete messages of others.
 * @param {Object} config.self The user as message sender: matrixid, userid, name, avatarurl.
 * @param {boolean} config.avoidPageButtons Whether the block makes room for buttons pinned to the window corner.
 * @param {boolean} config.uploadEnabled
 * @param {string} config.uploadUrl
 * @param {number} config.maxUploadBytes
 */
export const init = (config) => {
    const root = document.getElementById(config.rootId);
    if (!root || root.dataset.initialised) {
        return;
    }
    root.dataset.initialised = '1';
    if (config.avoidPageButtons) {
        // The whole block, not only the chat inside it, keeps clear of the buttons pinned to the window corner.
        new SafeArea(root.closest('.block') || root).start();
    }
    const chat = new Chat(root, config);
    chat.load();
};
