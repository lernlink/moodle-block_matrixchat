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
 * The message composer: input handling, send button state and expand toggle.
 *
 * Enter sends, Shift+Enter inserts a line break. The send button is disabled
 * while the input is empty or whitespace only.
 *
 * @module     block_matrixchat/composer
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const SELECTORS = {
    INPUT: '[data-region="input"]',
    SEND: '[data-action="send"]',
    EXPAND: '[data-action="toggle-expand"]',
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
     */
    constructor(form, {maxLength, onSend}) {
        this.form = form;
        this.input = form.querySelector(SELECTORS.INPUT);
        this.sendButton = form.querySelector(SELECTORS.SEND);
        this.expandButton = form.querySelector(SELECTORS.EXPAND);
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
        }
    }
}
