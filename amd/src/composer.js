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
 * The message composer: input handling, send button state, expand toggle and emoji picker.
 *
 * Enter sends, Shift+Enter inserts a line break. The send button is disabled
 * while the input is empty or whitespace only.
 *
 * @module     block_matrixchat/composer
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import initialiseEmojiPicker from 'core/emoji/picker';

const SELECTORS = {
    INPUT: '[data-region="input"]',
    SEND: '[data-action="send"]',
    EXPAND: '[data-action="toggle-expand"]',
    EMOJI_CONTAINER: '[data-region="emoji-picker-container"]',
    EMOJI_TOGGLE: '[data-action="toggle-emoji-picker"]',
};

const CLASSES = {
    EXPANDED: 'block_matrixchat-composer-expanded',
};

export default class Composer {
    /**
     * @param {HTMLFormElement} form The composer form.
     * @param {Object} options
     * @param {number} options.maxLength Maximum message length.
     * @param {Function} options.onSend Called with the trimmed body; returns a promise.
     * @param {HTMLElement} [options.root] Element containing all emoji toggle buttons (defaults to the form).
     */
    constructor(form, {maxLength, onSend, root = null}) {
        this.form = form;
        this.root = root || form;
        this.input = form.querySelector(SELECTORS.INPUT);
        this.sendButton = form.querySelector(SELECTORS.SEND);
        this.expandButton = form.querySelector(SELECTORS.EXPAND);
        this.emojiContainer = form.querySelector(SELECTORS.EMOJI_CONTAINER);
        this.emojiInitialised = false;
        this.maxLength = maxLength;
        this.onSend = onSend;

        this.form.addEventListener('submit', (event) => {
            event.preventDefault();
            this.submit();
        });
        this.input.addEventListener('input', () => this.updateSendState());
        this.input.addEventListener('keydown', (event) => this.handleKeydown(event));
        if (this.expandButton) {
            this.expandButton.addEventListener('click', () => this.toggleExpand());
        }
        if (this.emojiContainer) {
            document.addEventListener('click', (event) => this.handleDocumentClick(event));
            this.emojiContainer.addEventListener('keydown', (event) => {
                if (event.key === 'Escape') {
                    this.hideEmojiPicker();
                    this.input.focus();
                }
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
     * Enter sends, Shift+Enter inserts a newline.
     *
     * @param {KeyboardEvent} event
     */
    handleKeydown(event) {
        if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
            event.preventDefault();
            this.submit();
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
        this.input.value = '';
        this.updateSendState();
        this.hideEmojiPicker();
        this.input.focus();
        this.onSend(body);
    }

    /**
     * Toggle the expanded composer height.
     */
    toggleExpand() {
        const expanded = this.form.classList.toggle(CLASSES.EXPANDED);
        this.expandButton.setAttribute('aria-expanded', expanded ? 'true' : 'false');
        this.expandButton.setAttribute(
            'aria-label',
            expanded ? this.expandButton.dataset.labelCollapse : this.expandButton.dataset.labelExpand
        );
        this.input.rows = expanded ? 6 : 2;
        this.input.focus();
    }

    /**
     * Show or hide the emoji picker.
     */
    toggleEmojiPicker() {
        if (!this.emojiContainer) {
            return;
        }
        if (this.emojiContainer.classList.contains('d-none')) {
            this.showEmojiPicker();
        } else {
            this.hideEmojiPicker();
            this.input.focus();
        }
    }

    /**
     * Show the emoji picker, initialising it on first use.
     */
    showEmojiPicker() {
        if (!this.emojiInitialised) {
            initialiseEmojiPicker(this.emojiContainer, (emoji) => {
                this.insertAtCursor(emoji);
                this.hideEmojiPicker();
                this.input.focus();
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
        if (event.target.closest(SELECTORS.EMOJI_CONTAINER) || event.target.closest(SELECTORS.EMOJI_TOGGLE)) {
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
        }
    }
}
