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
 * Keeps the block clear of the buttons that Moodle and themes pin to a bottom corner of the window.
 *
 * Core fixes the footer help button and the link to the communication room to the bottom corner,
 * themes add a "back to top" button there. In a layout where the content reaches the edge of the
 * window these buttons lie on top of the block: on the send button of the chat. This module finds
 * such buttons and gives the block a margin on that side, exactly as wide as the overlap, so the
 * whole block ends before them. Without an overlap nothing is changed.
 *
 * @module     block_matrixchat/safearea
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** Elements that can be a pinned button. */
const CANDIDATES = 'a, button';

/** Our own fixed elements (the image viewer) and Moodle's dialogs are not page furniture. */
const IGNORED = '.block_matrixchat, [class*="block_matrixchat-"], .modal, .popover, .dropdown-menu';

/** Free space between the block and the buttons, in pixels. */
const GAP = 12;

/** Larger fixed elements are bars or panels, not corner buttons. */
const MAX_BUTTON_SIZE = 96;

/** Part of the block width that may be given up at most; beyond that the layout is left alone. */
const MAX_SHARE = 1 / 3;

/** Delays in milliseconds after which the page is searched again for buttons that scripts add late. */
const RESCAN_DELAYS = [1000, 4000];

export default class SafeArea {
    /**
     * @param {HTMLElement} element The element that gets the margin (the block).
     */
    constructor(element) {
        this.element = element;
        /** @type {HTMLElement[]} Fixed links and buttons of the page. */
        this.buttons = [];
        /** @type {HTMLElement|null} The fixed element the block lives in, such as the block drawer. */
        this.overlay = null;
        this.offsets = {left: 0, right: 0};
        this.frame = null;
    }

    /**
     * Start watching the page.
     */
    start() {
        const update = () => this.schedule();
        const rescan = () => {
            this.scan();
            this.schedule();
        };
        window.addEventListener('scroll', update, {passive: true});
        window.addEventListener('resize', rescan, {passive: true});
        window.addEventListener('load', rescan, {once: true});
        // The buttons move with a transition when a drawer opens or closes.
        document.addEventListener('transitionend', update, {passive: true});
        if ('ResizeObserver' in window && this.element.parentElement) {
            new ResizeObserver(update).observe(this.element.parentElement);
        }
        RESCAN_DELAYS.forEach((delay) => setTimeout(rescan, delay));
        rescan();
    }

    /**
     * Collect the fixed links and buttons of the page, visible or not.
     *
     * This reads the computed style of every link and button, so it runs only at the start, on a
     * resize and a few times shortly after the page was loaded. Scrolling only measures the result.
     */
    scan() {
        this.buttons = Array.from(document.querySelectorAll(CANDIDATES)).filter((element) => {
            return window.getComputedStyle(element).position === 'fixed' && !element.closest(IGNORED);
        });
        this.overlay = null;
        for (let parent = this.element.parentElement; parent; parent = parent.parentElement) {
            if (window.getComputedStyle(parent).position === 'fixed') {
                this.overlay = parent;
                break;
            }
        }
    }

    /**
     * Measure in the next animation frame; several events in one frame are measured once.
     */
    schedule() {
        if (this.frame !== null) {
            return;
        }
        this.frame = window.requestAnimationFrame(() => {
            this.frame = null;
            this.update();
        });
    }

    /**
     * Whether a pinned button lies under the fixed element the block lives in.
     *
     * On a small screen the block drawer slides over the page and over its pinned buttons.
     *
     * @param {DOMRect} box Position of the button in the window.
     * @returns {boolean}
     */
    isCovered(box) {
        if (!this.overlay) {
            return false;
        }
        const top = document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2);
        return top !== null && this.overlay.contains(top);
    }

    /**
     * Give the block the margins that keep it clear of the pinned buttons.
     */
    update() {
        const rect = this.element.getBoundingClientRect();
        if (!rect.width) {
            return;
        }
        // The edges the block would have without the margins set earlier.
        const left = rect.left - this.offsets.left;
        const right = rect.right + this.offsets.right;
        const width = right - left;
        const offsets = {left: 0, right: 0};

        this.buttons.forEach((button) => {
            const box = button.getBoundingClientRect();
            const isButton = box.width > 0 && box.height > 0 && box.width <= MAX_BUTTON_SIZE && box.height <= MAX_BUTTON_SIZE;
            // Only buttons in the lower half of the window: that is where the composer ends up.
            if (!isButton || box.top < window.innerHeight / 2 || box.right <= left || box.left >= right) {
                return;
            }
            // A drawer that slides over the page hides the buttons: nothing to keep clear of then.
            if (this.isCovered(box)) {
                return;
            }
            if (box.left + box.width / 2 > left + width / 2) {
                offsets.right = Math.max(offsets.right, Math.ceil(right - box.left + GAP));
            } else {
                offsets.left = Math.max(offsets.left, Math.ceil(box.right - left + GAP));
            }
        });

        ['left', 'right'].forEach((side) => {
            // A button far inside the block is not a corner button: do not squeeze the block for it.
            const offset = offsets[side] > width * MAX_SHARE ? 0 : offsets[side];
            if (offset === this.offsets[side]) {
                return;
            }
            this.offsets[side] = offset;
            const property = side === 'left' ? 'marginLeft' : 'marginRight';
            this.element.style[property] = offset ? `${offset}px` : '';
        });
    }
}
