<?php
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

namespace block_matrixchat\output;

use renderable;
use renderer_base;
use templatable;

/**
 * A state message shown instead of the chat (not configured, not enrolled, ...).
 *
 * @package    block_matrixchat
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notice implements renderable, templatable {
    /**
     * Constructor.
     *
     * @param string $state State key; the message is the language string "state:<key>".
     * @param string $type Bootstrap alert type: info, warning or danger.
     */
    public function __construct(
        /** @var string State key. */
        protected string $state,
        /** @var string Alert type. */
        protected string $type = 'info',
    ) {
    }

    /**
     * Template context.
     *
     * @param renderer_base $output The renderer.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        return [
            'state' => $this->state,
            'type' => $this->type,
            'message' => get_string('state:' . $this->state, 'block_matrixchat'),
            'retry' => false,
        ];
    }
}
