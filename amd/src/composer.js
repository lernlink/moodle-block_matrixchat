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
 * The message composer: input handling, send button state, emoji picker and
 * reply state.
 *
 * Enter sends, Shift+Enter inserts a line break. The send button is disabled
 * while the input is empty or whitespace only. The input grows with its
 * content up to the maximum height set in the stylesheet, so the buttons next
 * to it stay on its last line.
 *
 * @module     block_matrixchat/composer
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';
import initialiseEmojiPicker from 'core/emoji/picker';

const SELECTORS = {
    INPUT: '[data-region="input"]',
    SEND: '[data-action="send"]',
    EMOJI_CONTAINER: '[data-region="emoji-picker-container"]',
    EMOJI_TOGGLE: '[data-action="toggle-emoji-picker"]',
    REPLY_BAR: '[data-region="reply-bar"]',
    REPLY_LABEL: '[data-region="reply-label"]',
    CANCEL_REPLY: '[data-action="cancel-reply"]',
    SEND_ICON: '.icon',
};

const CLASSES = {
    EDITING: 'block_matrixchat-composer-editing',
    ICON_SEND: 'fa-paper-plane',
    ICON_SAVE: 'fa-check',
};

export default class Composer {
    /**
     * @param {HTMLFormElement} form The composer form.
     * @param {Object} options
     * @param {number} options.maxLength Maximum message length.
     * @param {Function} options.onSend Called with the trimmed body and the reply target (or null).
     * @param {Function} [options.onEdit] Called with the edited message ({id, text}) and the new trimmed body.
     * @param {Function} [options.onEditEnd] Called when editing ends, saved or cancelled.
     * @param {HTMLElement} [options.root] Element containing all emoji toggle buttons (defaults to the form).
     */
    constructor(form, {maxLength, onSend, onEdit = null, onEditEnd = null, root = null}) {
        this.form = form;
        this.root = root || form;
        this.input = form.querySelector(SELECTORS.INPUT);
        this.sendButton = form.querySelector(SELECTORS.SEND);
        this.emojiContainer = form.querySelector(SELECTORS.EMOJI_CONTAINER);
        this.replyBar = form.querySelector(SELECTORS.REPLY_BAR);
        this.replyLabel = form.querySelector(SELECTORS.REPLY_LABEL);
        this.emojiInitialised = false;
        this.emojiCallback = null;
        this.reply = null;
        /** The message being edited ({id, text}), and what was typed before editing started. */
        this.edit = null;
        this.draft = '';
        this.maxLength = maxLength;
        this.onSend = onSend;
        this.onEdit = onEdit;
        this.onEditEnd = onEditEnd;
        this.cancelButton = form.querySelector(SELECTORS.CANCEL_REPLY);
        this.labels = {
            send: this.sendButton.getAttribute('aria-label'),
            cancel: this.cancelButton ? this.cancelButton.getAttribute('aria-label') : '',
        };

        this.form.addEventListener('submit', (event) => {
            event.preventDefault();
            this.submit();
        });
        this.input.addEventListener('input', () => {
            this.updateSendState();
            this.autosize();
        });
        this.input.addEventListener('keydown', (event) => this.handleKeydown(event));
        if (this.emojiContainer) {
            document.addEventListener('click', (event) => this.handleDocumentClick(event));
            // The buttons of the core picker have no type, so inside a form they are submit buttons:
            // choosing an emoji or a category would send the message. Enter in the search field would
            // do the same through the first of these buttons.
            this.emojiContainer.addEventListener('click', (event) => {
                if (event.target.closest('button')) {
                    event.preventDefault();
                }
            });
            this.emojiContainer.addEventListener('keydown', (event) => {
                if (event.key === 'Escape') {
                    this.hideEmojiPicker();
                    this.input.focus();
                } else if (event.key === 'Enter' && event.target.closest('input')) {
                    event.preventDefault();
                }
            });
        }
        if (this.cancelButton) {
            this.cancelButton.addEventListener('click', () => {
                this.clearEdit();
                this.clearReply();
                this.input.focus();
            });
        }
        this.updateSendState();
    }

    /**
     * Current trimmed value.
     *
     * @returns {string}
     */
    getValue() {
        return this.input.value.replace(/\r\n?/g, '\n').trim();
    }

    /**
     * Enable or disable the send button depending on the input.
     */
    updateSendState() {
        const value = this.getValue();
        this.sendButton.disabled = value === '' || value.length > this.maxLength;
    }

    /**
     * Fit the input height to its content; min-height and max-height come from the stylesheet.
     */
    autosize() {
        this.input.style.height = 'auto';
        this.input.style.height = `${this.input.scrollHeight}px`;
    }

    /**
     * Enter sends, Shift+Enter inserts a newline, Escape cancels editing or a reply.
     *
     * @param {KeyboardEvent} event
     */
    handleKeydown(event) {
        if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
            event.preventDefault();
            this.submit();
        } else if (event.key === 'Escape' && this.edit) {
            event.preventDefault();
            this.clearEdit();
        } else if (event.key === 'Escape' && this.reply) {
            event.preventDefault();
            this.clearReply();
        }
    }

    /**
     * Send the current value.
     */
    submit() {
        const body = this.getValue();
        if (body === '' || body.length > this.maxLength) {
            return;
        }
        if (this.edit) {
            const target = this.edit;
            this.clearEdit();
            this.hideEmojiPicker();
            this.input.focus();
            if (this.onEdit) {
                this.onEdit(target, body);
            }
            return;
        }
        const reply = this.reply;
        this.input.value = '';
        this.updateSendState();
        this.autosize();
        this.hideEmojiPicker();
        this.clearReply();
        this.input.focus();
        this.onSend(body, reply);
    }

    /**
     * Start replying to a message.
     *
     * @param {Object} quote {id, name, excerpt}
     * @returns {Promise<void>}
     */
    async setReply(quote) {
        this.clearEdit();
        this.reply = quote;
        if (this.replyBar && this.replyLabel) {
            const label = await getString('replyingto', 'block_matrixchat', quote.name);
            this.replyLabel.textContent = quote.excerpt ? `${label}: ${quote.excerpt}` : label;
            this.replyBar.classList.remove('d-none');
        }
        this.input.focus();
    }

    /**
     * Cancel the reply.
     */
    clearReply() {
        this.reply = null;
        if (this.replyBar) {
            this.replyBar.classList.add('d-none');
        }
    }

    /**
     * Start editing an own message: its text goes into the input, Enter saves, Escape cancels.
     * What was typed before is kept and comes back when editing ends.
     *
     * @param {Object} target The message: {id, text}.
     * @param {string} [value] Text to show instead of the message text (after a failed save).
     * @returns {Promise<void>}
     */
    async setEdit(target, value = target.text) {
        if (!this.edit) {
            this.draft = this.input.value;
        }
        this.clearReply();
        this.edit = target;
        this.form.classList.add(CLASSES.EDITING);
        this.setSendIcon(CLASSES.ICON_SAVE);
        this.input.value = value;
        this.updateSendState();
        this.autosize();
        this.input.focus();
        this.input.setSelectionRange(value.length, value.length);

        const [label, save, cancel] = await Promise.all([
            getString('editingmessage', 'block_matrixchat'),
            getString('saveedit', 'block_matrixchat'),
            getString('canceledit', 'block_matrixchat'),
        ]);
        if (this.edit !== target) {
            // Cancelled or switched to another message while the strings loaded.
            return;
        }
        if (this.replyBar && this.replyLabel) {
            this.replyLabel.textContent = label;
            this.replyBar.classList.remove('d-none');
        }
        this.setLabel(this.sendButton, save);
        this.setLabel(this.cancelButton, cancel);
    }

    /**
     * End editing without saving and give the input back what was typed before.
     */
    clearEdit() {
        if (!this.edit) {
            return;
        }
        this.edit = null;
        this.form.classList.remove(CLASSES.EDITING);
        this.setSendIcon(CLASSES.ICON_SEND);
        this.setLabel(this.sendButton, this.labels.send);
        this.setLabel(this.cancelButton, this.labels.cancel);
        if (this.replyBar) {
            this.replyBar.classList.add('d-none');
        }
        this.input.value = this.draft;
        this.draft = '';
        this.updateSendState();
        this.autosize();
        if (this.onEditEnd) {
            this.onEditEnd();
        }
    }

    /**
     * Set the accessible name and the tooltip of a button.
     *
     * @param {HTMLElement|null} button
     * @param {string} label
     */
    setLabel(button, label) {
        if (button && label) {
            button.setAttribute('aria-label', label);
            button.setAttribute('title', label);
        }
    }

    /**
     * Show the paper plane (send) or the check mark (save an edit) on the send button.
     *
     * @param {string} iconClass
     */
    setSendIcon(iconClass) {
        const icon = this.sendButton.querySelector(SELECTORS.SEND_ICON);
        if (icon) {
            icon.classList.remove(CLASSES.ICON_SEND, CLASSES.ICON_SAVE);
            icon.classList.add(iconClass);
        }
    }

    /**
     * The message currently replied to.
     *
     * @returns {Object|null}
     */
    getReply() {
        return this.reply;
    }

    /**
     * Show or hide the emoji picker (insert mode).
     */
    toggleEmojiPicker() {
        if (!this.emojiContainer) {
            return;
        }
        if (this.emojiContainer.classList.contains('d-none')) {
            this.emojiCallback = null;
            this.showEmojiPicker();
        } else {
            this.hideEmojiPicker();
            this.input.focus();
        }
    }

    /**
     * Open the emoji picker and hand the chosen emoji to a callback instead of the input.
     *
     * @param {Function} callback Receives the emoji.
     */
    pickEmoji(callback) {
        if (!this.emojiContainer) {
            return;
        }
        this.emojiCallback = callback;
        this.showEmojiPicker();
    }

    /**
     * Show the emoji picker, initialising it on first use.
     */
    showEmojiPicker() {
        if (!this.emojiInitialised) {
            initialiseEmojiPicker(this.emojiContainer, (emoji) => {
                const callback = this.emojiCallback;
                this.emojiCallback = null;
                this.hideEmojiPicker();
                if (callback) {
                    callback(emoji);
                } else {
                    this.insertAtCursor(emoji);
                    this.input.focus();
                }
            });
            this.emojiInitialised = true;
        }
        this.emojiContainer.classList.remove('d-none');
        this.setEmojiToggleState(true);
        const search = this.emojiContainer.querySelector('input');
        if (search) {
            search.focus();
        }
    }

    /**
     * Hide the emoji picker.
     */
    hideEmojiPicker() {
        if (!this.emojiContainer || this.emojiContainer.classList.contains('d-none')) {
            return;
        }
        this.emojiContainer.classList.add('d-none');
        this.emojiCallback = null;
        this.setEmojiToggleState(false);
    }

    /**
     * Update aria-expanded on every emoji toggle button of the block.
     *
     * @param {boolean} expanded
     */
    setEmojiToggleState(expanded) {
        this.root.querySelectorAll(SELECTORS.EMOJI_TOGGLE).forEach((button) => {
            button.setAttribute('aria-expanded', expanded ? 'true' : 'false');
        });
    }

    /**
     * Close the picker when clicking outside of it and its toggles.
     *
     * @param {MouseEvent} event
     */
    handleDocumentClick(event) {
        if (this.emojiContainer.classList.contains('d-none')) {
            return;
        }
        if (
            event.target.closest(SELECTORS.EMOJI_CONTAINER)
            || event.target.closest(SELECTORS.EMOJI_TOGGLE)
            || event.target.closest('[data-action="react"]')
        ) {
            return;
        }
        this.hideEmojiPicker();
    }

    /**
     * Insert text at the cursor position of the input.
     *
     * @param {string} text
     */
    insertAtCursor(text) {
        const start = this.input.selectionStart ?? this.input.value.length;
        const end = this.input.selectionEnd ?? start;
        const value = this.input.value;
        this.input.value = value.slice(0, start) + text + value.slice(end);
        const position = start + text.length;
        this.input.setSelectionRange(position, position);
        this.updateSendState();
        this.autosize();
    }

    /**
     * Enable or disable the whole composer.
     *
     * @param {boolean} enabled
     */
    setEnabled(enabled) {
        this.input.disabled = !enabled;
        if (enabled) {
            this.updateSendState();
        } else {
            this.sendButton.disabled = true;
            this.hideEmojiPicker();
            this.clearEdit();
            this.clearReply();
        }
    }
}
