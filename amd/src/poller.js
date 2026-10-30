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
 * Visibility-aware polling with exponential backoff.
 *
 * The poll function returns a promise. While it resolves, the base interval
 * is used; after a rejection the delay doubles up to the maximum. Polling
 * pauses while the document is hidden and resumes immediately when it becomes
 * visible again.
 *
 * @module     block_matrixchat/poller
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

export default class Poller {
    /**
     * @param {Function} pollFunction Returns a promise.
     * @param {Object} options
     * @param {number} options.interval Base interval in milliseconds.
     * @param {number} [options.maxInterval] Maximum interval in milliseconds (default five minutes).
     */
    constructor(pollFunction, {interval, maxInterval = 300000}) {
        this.pollFunction = pollFunction;
        this.interval = interval;
        this.maxInterval = maxInterval;
        this.currentInterval = interval;
        this.timer = null;
        this.running = false;
        this.inFlight = false;
        this.onVisibilityChange = this.handleVisibilityChange.bind(this);
    }

    /**
     * Start polling.
     */
    start() {
        if (this.running) {
            return;
        }
        this.running = true;
        document.addEventListener('visibilitychange', this.onVisibilityChange);
        this.schedule();
    }

    /**
     * Stop polling.
     */
    stop() {
        this.running = false;
        document.removeEventListener('visibilitychange', this.onVisibilityChange);
        this.clearTimer();
    }

    /**
     * Reset the backoff, e.g. after a successful user action.
     */
    resetBackoff() {
        this.currentInterval = this.interval;
    }

    /**
     * Run a poll now (if none is in flight) and reschedule.
     *
     * @returns {Promise<void>}
     */
    async pollNow() {
        this.clearTimer();
        await this.tick();
    }

    /**
     * Handle tab visibility changes.
     */
    handleVisibilityChange() {
        if (!this.running) {
            return;
        }
        if (document.hidden) {
            this.clearTimer();
        } else {
            this.resetBackoff();
            this.pollNow();
        }
    }

    /**
     * Schedule the next tick.
     */
    schedule() {
        this.clearTimer();
        if (!this.running || document.hidden) {
            return;
        }
        this.timer = setTimeout(() => this.tick(), this.currentInterval);
    }

    /**
     * Execute one poll.
     *
     * @returns {Promise<void>}
     */
    async tick() {
        if (!this.running || this.inFlight) {
            return;
        }
        this.inFlight = true;
        try {
            await this.pollFunction();
            this.currentInterval = this.interval;
        } catch (error) {
            this.currentInterval = Math.min(this.currentInterval * 2, this.maxInterval);
        } finally {
            this.inFlight = false;
            this.schedule();
        }
    }

    /**
     * Clear the pending timer.
     */
    clearTimer() {
        if (this.timer !== null) {
            clearTimeout(this.timer);
            this.timer = null;
        }
    }
}
