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
 * Loads the history, polls for updates, sends messages with optimistic
 * rendering and handles the empty, error and access states.
 *
 * @module     block_matrixchat/chat
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';
import Pending from 'core/pending';
import Templates from 'core/templates';
import * as Repository from './repository';
import Poller from './poller';
import Composer from './composer';
import MessageList from './messagelist';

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
    RETRY_SEND: '[data-action="retry"]',
    MESSAGE: '[data-region="message"]',
};

/** Error codes that describe a permanent state rather than a transient failure. */
const PERMANENT_ERRORS = {
    'error:notconfigured': {state: 'notconfigured', type: 'info'},
    'error:notenrolled': {state: 'notenrolled', type: 'info'},
    'error:noaccess': {state: 'noaccess', type: 'warning'},
    'error:notmember': {state: 'noaccess', type: 'warning'},
    'error:nomatrixuser': {state: 'settingup', type: 'info'},
    'error:tokenfailed': {state: 'settingup', type: 'info'},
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

        this.list = new MessageList(this.log);
        this.before = null;
        this.since = null;
        this.hasOlder = false;
        this.loadingHistory = false;
        this.pending = new Map();
        this.poller = new Poller(() => this.poll(), {interval: config.pollInterval * 1000});

        const composerForm = root.querySelector(SELECTORS.COMPOSER);
        this.composer = composerForm ? new Composer(composerForm, {
            maxLength: config.maxLength,
            onSend: (body) => this.send(body),
        }) : null;

        this.registerEvents();
    }

    /**
     * Wire up DOM events.
     */
    registerEvents() {
        this.root.addEventListener('click', (event) => {
            const retryLoad = event.target.closest(SELECTORS.RETRY_LOAD);
            if (retryLoad) {
                this.load();
                return;
            }
            const retrySend = event.target.closest(SELECTORS.RETRY_SEND);
            if (retrySend) {
                const message = retrySend.closest(SELECTORS.MESSAGE);
                if (message) {
                    this.retry(message.dataset.eventid);
                }
                return;
            }
            if (event.target.closest(SELECTORS.NEW_MESSAGES)) {
                this.list.scrollToBottom();
                this.hideNewMessages();
            }
        });

        this.log.addEventListener('scroll', () => {
            if (this.list.isAtBottom()) {
                this.hideNewMessages();
            }
        });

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

            this.clearState();
            this.list.container.innerHTML = '';
            this.list.knownIds.clear();
            await this.list.append(result.messages);
            this.list.scrollToBottom();
            if (!result.messages.length) {
                await this.showState('nomessages', 'secondary');
            }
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
            await this.list.prepend(result.messages);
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
        const atBottom = this.list.isAtBottom();
        const fresh = [];
        for (const message of messages) {
            // A message of ours that is still shown as "sending": confirm it instead of adding it twice.
            const local = message.txnid ? this.pending.get(message.txnid) : null;
            if (local) {
                await this.list.replace(local.localId, message);
                this.pending.delete(message.txnid);
                continue;
            }
            if (message.txnid && this.list.has(message.id)) {
                // Confirmed by send_message before the poll: swap in the server version for the correct time label.
                await this.list.replace(message.id, message);
                continue;
            }
            fresh.push(message);
        }
        this.clearState();
        const added = await this.list.append(fresh);
        if (!added.length) {
            return;
        }
        if (atBottom || fresh.every((message) => message.isown)) {
            this.list.scrollToBottom();
        } else {
            this.showNewMessages();
        }
    }

    /**
     * Send a message with optimistic rendering.
     *
     * @param {string} body
     * @returns {Promise<void>}
     */
    async send(body) {
        const txnId = this.createTxnId();
        const localId = `local-${txnId}`;
        const now = Math.floor(Date.now() / 1000);
        const message = {
            id: localId,
            kind: 'text',
            html: this.escape(body).replace(/\n/g, '<br>'),
            timestamp: now,
            datetime: new Date(now * 1000).toISOString(),
            timelabel: new Date(now * 1000).toLocaleTimeString([], {hour: '2-digit', minute: '2-digit'}),
            daykey: this.lastDayKey() || new Date().toISOString().slice(0, 10),
            daylabel: '',
            sender: {matrixid: 'self', userid: 0, name: '', avatarurl: ''},
            isown: true,
            edited: false,
            state: 'sending',
        };
        this.pending.set(txnId, {localId, body});
        this.clearState();
        await this.list.append([message]);
        this.list.scrollToBottom();
        await this.transmit(txnId);
    }

    /**
     * Retry a failed message.
     *
     * @param {string} localId
     * @returns {Promise<void>}
     */
    async retry(localId) {
        const txnId = localId.replace(/^local-/, '');
        if (!this.pending.has(txnId)) {
            return;
        }
        this.list.markSending(localId);
        await this.transmit(txnId);
    }

    /**
     * Call the web service for a pending message.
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
            const result = await Repository.sendMessage(this.config.courseId, entry.body, txnId);
            if (this.pending.has(txnId)) {
                this.list.confirm(entry.localId, result.eventid);
                this.pending.delete(txnId);
            }
            this.poller.resetBackoff();
            this.poller.pollNow();
        } catch (error) {
            if (error && PERMANENT_ERRORS[error.errorcode]) {
                await this.showError(error, false);
            }
            await this.list.markFailed(entry.localId);
        } finally {
            pending.resolve();
        }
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
 */
export const init = (config) => {
    const root = document.getElementById(config.rootId);
    if (!root || root.dataset.initialised) {
        return;
    }
    root.dataset.initialised = '1';
    const chat = new Chat(root, config);
    chat.load();
};
