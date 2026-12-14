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
 * Full screen image viewer of the chat.
 *
 * Built on a modal <dialog> (focus trap, Escape, top layer). The thumbnail
 * already shown in the chat is displayed at once and replaced by the original
 * when it has loaded. Previous and next (buttons, arrow keys, swipe) move
 * through the images of the loaded history, oldest first. On close the focus
 * returns to the image in the chat.
 *
 * Motion: everything eases out (it starts at once), opening is a little slower
 * than closing, arrow keys switch without animation, and with reduced motion
 * only the fades remain.
 *
 * @module     block_matrixchat/lightbox
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';
import Templates from 'core/templates';

const SELECTORS = {
    IMAGE_LINK: '[data-region="message"] a.block_matrixchat-media-image',
    MESSAGE: '[data-region="message"]',
    SENDER_NAME: '.block_matrixchat-sendername',
    SENDER_AVATAR: '.block_matrixchat-avatar img',
    TIME: 'time',
    CLOSE: '[data-action="viewer-close"]',
    PREV: '[data-action="viewer-prev"]',
    NEXT: '[data-action="viewer-next"]',
    KEEP_OPEN: 'a, button, [data-region="viewer-image"], [data-region="viewer-name"], [data-region="viewer-time"],'
        + ' [data-region="viewer-filename"], [data-region="viewer-filesize"]',
};

const CLASSES = {
    LOADING: 'block_matrixchat-viewer-loading',
    PAGE_OPEN: 'block_matrixchat-viewer-open',
};

/** Strong ease-out. Never ease-in: it delays the start, which is the moment the user watches. */
const EASE_OUT = 'cubic-bezier(0.23, 1, 0.32, 1)';
/** Milliseconds of the animations: the viewer leaves faster than it arrives. */
const DURATION = {OPEN: 280, CLOSE: 200, STEP: 200};
/** Horizontal distance in pixels that counts as a swipe. */
const SWIPE_DISTANCE = 50;
/** A quick flick is enough: a shorter distance (pixels) at this speed (pixels per millisecond). */
const FLICK_DISTANCE = 20;
const FLICK_VELOCITY = 0.3;
/** Empty image source. */
const BLANK = 'data:,';

export default class Lightbox {
    /**
     * @param {HTMLElement} log The message log; its images form the gallery.
     */
    constructor(log) {
        this.log = log;
        this.dialog = null;
        this.current = null;
        this.opener = null;
        this.natural = {width: 0, height: 0};
        this.loadToken = 0;
        this.swipe = null;
        this.closing = false;
        this.onResize = () => this.layout();
    }

    /**
     * Whether the user asked the system for less motion.
     *
     * @returns {boolean}
     */
    static reducedMotion() {
        return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    }

    /**
     * Whether a link points to a viewable image (not an image that is still uploading).
     *
     * @param {HTMLAnchorElement} link
     * @returns {boolean}
     */
    static isViewable(link) {
        const href = link.getAttribute('href');
        return !!href && href !== '#';
    }

    /**
     * The image links of the loaded history, oldest first.
     *
     * @returns {HTMLAnchorElement[]}
     */
    items() {
        return Array.from(this.log.querySelectorAll(SELECTORS.IMAGE_LINK)).filter(Lightbox.isViewable);
    }

    /**
     * Open the viewer on an image of the chat.
     *
     * @param {HTMLAnchorElement} link The image link in the chat.
     * @returns {Promise<void>}
     */
    async open(link) {
        if (!Lightbox.isViewable(link)) {
            return;
        }
        await this.ensureDialog();
        if (this.dialog.open) {
            this.show(link);
            return;
        }
        this.opener = link;
        this.closing = false;
        document.documentElement.classList.add(CLASSES.PAGE_OPEN);
        this.dialog.showModal();
        window.addEventListener('resize', this.onResize);
        this.show(link);
        this.animateOpen(link);
    }

    /**
     * Render the dialog on first use and wire up its events.
     *
     * @returns {Promise<void>}
     */
    async ensureDialog() {
        if (this.dialog) {
            return;
        }
        const {html, js} = await Templates.renderForPromise('block_matrixchat/viewer', {});
        const template = document.createElement('template');
        template.innerHTML = html.trim();
        this.dialog = template.content.firstElementChild;
        document.body.append(this.dialog);
        Templates.runTemplateJS(js);

        const region = (name) => this.dialog.querySelector(`[data-region="${name}"]`);
        this.shade = region('viewer-shade');
        this.chrome = Array.from(this.dialog.querySelectorAll('[data-region="viewer-chrome"]'));
        this.stage = region('viewer-stage');
        this.image = region('viewer-image');
        this.avatar = region('viewer-avatar');
        this.avatarFallback = region('viewer-avatar-fallback');
        this.name = region('viewer-name');
        this.time = region('viewer-time');
        this.counter = region('viewer-counter');
        this.download = region('viewer-download');
        this.openLink = region('viewer-open');
        this.filename = region('viewer-filename');
        this.filesize = region('viewer-filesize');
        this.announce = region('viewer-announce');
        this.closeButton = this.dialog.querySelector(SELECTORS.CLOSE);
        this.prevButton = this.dialog.querySelector(SELECTORS.PREV);
        this.nextButton = this.dialog.querySelector(SELECTORS.NEXT);
        this.navButtons = [this.prevButton, this.nextButton];

        this.dialog.addEventListener('cancel', (event) => {
            event.preventDefault();
            this.close();
        });
        // Closed by the browser without close(), e.g. a repeated Escape.
        this.dialog.addEventListener('close', () => this.cleanup());
        this.dialog.addEventListener('click', (event) => this.handleClick(event));
        this.dialog.addEventListener('keydown', (event) => this.handleKeydown(event));
        this.stage.addEventListener('pointerdown', (event) => this.startSwipe(event));
        this.stage.addEventListener('pointerup', (event) => this.endSwipe(event));
        this.stage.addEventListener('pointercancel', () => {
            this.swipe = null;
        });
    }

    /**
     * Buttons, and a click on the dark area around the image closes the viewer.
     *
     * @param {MouseEvent} event
     */
    handleClick(event) {
        const target = event.target;
        if (target.closest(SELECTORS.CLOSE)) {
            this.close();
        } else if (target.closest(SELECTORS.PREV)) {
            this.step(-1);
        } else if (target.closest(SELECTORS.NEXT)) {
            this.step(1);
        } else if (!target.closest(SELECTORS.KEEP_OPEN)) {
            this.close();
        }
    }

    /**
     * Arrow keys move through the images (mirrored in right-to-left languages).
     *
     * @param {KeyboardEvent} event
     */
    handleKeydown(event) {
        if (event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) {
            return;
        }
        const forward = document.dir === 'rtl' ? 'ArrowLeft' : 'ArrowRight';
        const backward = document.dir === 'rtl' ? 'ArrowRight' : 'ArrowLeft';
        // No animation for the keyboard: it would only slow down paging through the images.
        if (event.key === forward) {
            event.preventDefault();
            this.step(1, false);
        } else if (event.key === backward) {
            event.preventDefault();
            this.step(-1, false);
        }
    }

    /**
     * Remember where and when a touch or pen gesture started. A second finger (pinch) cancels it.
     *
     * @param {PointerEvent} event
     */
    startSwipe(event) {
        if (event.pointerType === 'mouse' || !event.isPrimary) {
            this.swipe = null;
            return;
        }
        this.swipe = {x: event.clientX, y: event.clientY, time: event.timeStamp};
    }

    /**
     * A mostly horizontal swipe moves to the previous or next image: either far enough or a quick flick.
     *
     * @param {PointerEvent} event
     */
    endSwipe(event) {
        if (!this.swipe || !event.isPrimary) {
            return;
        }
        const dx = event.clientX - this.swipe.x;
        const dy = event.clientY - this.swipe.y;
        const elapsed = Math.max(1, event.timeStamp - this.swipe.time);
        this.swipe = null;
        const distance = Math.abs(dx);
        const flick = distance >= FLICK_DISTANCE && distance / elapsed >= FLICK_VELOCITY;
        if ((distance < SWIPE_DISTANCE && !flick) || distance < Math.abs(dy) * 1.5) {
            return;
        }
        const direction = dx < 0 ? 1 : -1;
        this.step(document.dir === 'rtl' ? -direction : direction);
    }

    /**
     * Move to the previous (-1) or next (1) image.
     *
     * @param {number} delta
     * @param {boolean} animate Whether the new image slides in (buttons and swipe) or just appears (keyboard).
     */
    step(delta, animate = true) {
        const items = this.items();
        const index = items.indexOf(this.current);
        const target = index < 0 ? null : items[index + delta];
        if (!target) {
            return;
        }
        this.show(target);
        if (!animate || !this.image.animate) {
            return;
        }
        const offset = (document.dir === 'rtl' ? -delta : delta) * 32;
        const frames = Lightbox.reducedMotion()
            ? [{opacity: 0}, {opacity: 1}]
            : [{opacity: 0, transform: `translateX(${offset}px)`}, {opacity: 1, transform: 'none'}];
        this.image.animate(frames, {duration: DURATION.STEP, easing: EASE_OUT});
    }

    /**
     * Show an image: thumbnail first, the original as soon as it has loaded.
     *
     * @param {HTMLAnchorElement} link
     */
    show(link) {
        this.current = link;
        const items = this.items();
        const index = items.indexOf(link);
        const thumb = link.querySelector('img');
        const url = link.href;

        const width = parseInt(thumb ? thumb.getAttribute('width') : '', 10) || 0;
        const height = parseInt(thumb ? thumb.getAttribute('height') : '', 10) || 0;
        this.natural = width && height
            ? {width, height}
            : {width: thumb ? thumb.naturalWidth : 0, height: thumb ? thumb.naturalHeight : 0};
        this.image.alt = thumb ? thumb.alt : '';
        this.image.src = thumb && (thumb.currentSrc || thumb.src) ? (thumb.currentSrc || thumb.src) : url;
        this.layout();

        this.fillDetails(link, url);
        this.updateNavigation(index, items.length, link.dataset.name || '');
        this.load(url);
        this.preload([items[index - 1], items[index + 1]]);
    }

    /**
     * Sender, time, file name and the download and open links.
     *
     * @param {HTMLAnchorElement} link
     * @param {string} url Address of the original.
     */
    fillDetails(link, url) {
        const message = link.closest(SELECTORS.MESSAGE);
        const sender = message ? message.querySelector(SELECTORS.SENDER_NAME) : null;
        const avatar = message ? message.querySelector(SELECTORS.SENDER_AVATAR) : null;
        const time = message ? message.querySelector(SELECTORS.TIME) : null;

        this.name.textContent = sender ? sender.textContent.trim() : '';
        if (avatar) {
            this.avatar.src = avatar.currentSrc || avatar.src;
        }
        this.avatar.hidden = !avatar;
        this.avatarFallback.hidden = !!avatar;
        this.time.replaceChildren();
        if (time) {
            const stamp = document.createElement('time');
            stamp.dateTime = time.dateTime;
            // Date and time in the Moodle timezone of the user, as rendered by the server.
            stamp.textContent = (time.title || time.textContent).trim();
            this.time.append(stamp);
        }

        this.filename.textContent = link.dataset.name || '';
        this.filesize.textContent = link.dataset.size || '';
        this.filesize.hidden = !link.dataset.size;
        this.download.href = url;
        this.download.setAttribute('download', link.dataset.name || '');
        this.openLink.href = url;
    }

    /**
     * Counter, previous and next buttons and the announcement for screen readers.
     *
     * @param {number} index
     * @param {number} total
     * @param {string} name
     * @returns {Promise<void>}
     */
    async updateNavigation(index, total, name) {
        const multiple = total > 1 && index >= 0;
        this.counter.hidden = !multiple;
        this.navButtons.forEach((button) => {
            button.hidden = !multiple;
        });
        this.prevButton.disabled = index <= 0;
        this.nextButton.disabled = index < 0 || index >= total - 1;
        if (document.activeElement && document.activeElement.disabled) {
            (this.prevButton.disabled ? this.nextButton : this.prevButton).focus();
            if (document.activeElement.disabled) {
                this.closeButton.focus();
            }
        }

        const current = this.current;
        const a = {index: index + 1, total, name};
        const [counter, announcement] = await Promise.all([
            getString('viewercounter', 'block_matrixchat', a),
            getString('viewerposition', 'block_matrixchat', a),
        ]);
        if (this.current !== current) {
            return;
        }
        this.counter.textContent = multiple ? counter : '';
        this.announce.textContent = multiple ? announcement : name;
    }

    /**
     * Load the original and swap it in when it is ready; a slow load shows a spinner.
     *
     * @param {string} url
     */
    load(url) {
        const token = ++this.loadToken;
        this.dialog.classList.add(CLASSES.LOADING);
        const loader = new Image();
        loader.onload = () => {
            if (token !== this.loadToken) {
                return;
            }
            if (loader.naturalWidth && loader.naturalHeight) {
                this.natural = {width: loader.naturalWidth, height: loader.naturalHeight};
            }
            this.image.src = url;
            this.layout();
            this.dialog.classList.remove(CLASSES.LOADING);
        };
        loader.onerror = () => {
            if (token === this.loadToken) {
                this.dialog.classList.remove(CLASSES.LOADING);
            }
        };
        loader.src = url;
    }

    /**
     * Warm the browser cache with the neighbouring originals.
     *
     * @param {Array<HTMLAnchorElement|undefined>} links
     */
    preload(links) {
        links.filter(Boolean).forEach((link) => {
            const image = new Image();
            image.src = link.href;
        });
    }

    /**
     * Fit the image into the stage without enlarging it beyond its own size.
     */
    layout() {
        const {width, height} = this.natural;
        const stage = this.stage.getBoundingClientRect();
        if (!width || !height || !stage.width || !stage.height) {
            this.image.style.width = '';
            this.image.style.height = '';
            return;
        }
        const scale = Math.min(1, stage.width / width, stage.height / height);
        this.image.style.width = `${Math.round(width * scale)}px`;
        this.image.style.height = `${Math.round(height * scale)}px`;
    }

    /**
     * Transform that places the viewer image over a thumbnail.
     *
     * @param {HTMLElement} thumb
     * @returns {string|null}
     */
    transformTo(thumb) {
        const from = thumb.getBoundingClientRect();
        const to = this.image.getBoundingClientRect();
        if (!from.width || !from.height || !to.width || !to.height) {
            return null;
        }
        const dx = (from.left + from.width / 2) - (to.left + to.width / 2);
        const dy = (from.top + from.height / 2) - (to.top + to.height / 2);
        return `translate(${dx}px, ${dy}px) scale(${from.width / to.width}, ${from.height / to.height})`;
    }

    /**
     * Whether a thumbnail is visible in the scrolled log.
     *
     * @param {HTMLElement|null} thumb
     * @returns {boolean}
     */
    isVisible(thumb) {
        if (!thumb || !thumb.isConnected) {
            return false;
        }
        const rect = thumb.getBoundingClientRect();
        const log = this.log.getBoundingClientRect();
        return rect.width > 0 && rect.bottom > log.top && rect.top < log.bottom
            && rect.bottom > 0 && rect.top < window.innerHeight;
    }

    /**
     * Grow the image out of its thumbnail and fade the shade in. With reduced motion everything only fades.
     *
     * @param {HTMLAnchorElement} link
     */
    animateOpen(link) {
        if (!this.image.animate) {
            return;
        }
        const options = {duration: DURATION.OPEN, easing: EASE_OUT};
        [this.shade, ...this.chrome, ...this.navButtons].forEach((element) => {
            element.animate([{opacity: 0}, {opacity: 1}], options);
        });
        if (Lightbox.reducedMotion()) {
            this.image.animate([{opacity: 0}, {opacity: 1}], options);
            return;
        }
        const thumb = link.querySelector('img');
        const transform = thumb ? this.transformTo(thumb) : null;
        const frames = transform
            ? [{transform}, {transform: 'none'}]
            : [{opacity: 0, transform: 'scale(0.96)'}, {opacity: 1, transform: 'none'}];
        this.image.animate(frames, options);
    }

    /**
     * Close the viewer, shrinking the image back into its thumbnail when it is visible.
     * With reduced motion everything only fades.
     *
     * @returns {Promise<void>}
     */
    async close() {
        if (!this.dialog || !this.dialog.open || this.closing) {
            return;
        }
        this.closing = true;
        this.loadToken++;
        if (this.image.animate) {
            const reduced = Lightbox.reducedMotion();
            const options = {duration: DURATION.CLOSE, easing: EASE_OUT, fill: 'forwards'};
            const thumb = this.current ? this.current.querySelector('img') : null;
            const transform = !reduced && this.isVisible(thumb) ? this.transformTo(thumb) : null;
            const fadeOut = reduced ? {opacity: 0} : {opacity: 0, transform: 'scale(0.96)'};
            const animations = [this.shade, ...this.chrome, ...this.navButtons].map((element) =>
                element.animate([{opacity: 1}, {opacity: 0}], options));
            animations.push(this.image.animate(
                transform ? [{transform: 'none'}, {transform}] : [{opacity: 1}, fadeOut],
                options
            ));
            await Promise.all(animations.map((animation) => animation.finished.catch(() => null)));
        }
        this.dialog.close();
    }

    /**
     * Reset the viewer after it was closed and return the focus to the image in the chat.
     */
    cleanup() {
        if (!this.dialog) {
            return;
        }
        this.loadToken++;
        this.dialog.getAnimations({subtree: true}).forEach((animation) => animation.cancel());
        this.dialog.classList.remove(CLASSES.LOADING);
        document.documentElement.classList.remove(CLASSES.PAGE_OPEN);
        window.removeEventListener('resize', this.onResize);
        this.image.src = BLANK;

        const target = [this.current, this.opener].find((link) => link && link.isConnected);
        this.current = null;
        this.opener = null;
        this.closing = false;
        if (target) {
            const thumb = target.querySelector('img');
            target.focus({preventScroll: this.isVisible(thumb)});
        }
    }
}
