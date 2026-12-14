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

namespace block_matrixchat\local;

use communication_matrix\matrix_user_manager;

/**
 * Maps between Matrix user ids and Moodle users.
 *
 * The Matrix communication provider stores each user's Matrix id in a custom
 * profile field (default shortname "matrixuserid"). Lookups are batched.
 *
 * @package    block_matrixchat
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class user_mapper {
    /** @var int Avatar size in pixels requested from the user picture API. */
    public const AVATAR_SIZE = 64;

    /** @var array<string, array|null> Per-instance cache of resolved senders. */
    protected array $resolved = [];

    /**
     * Constructor.
     *
     * @param \context_course $context Course context, used for name display rules.
     * @param bool $withavatars Whether to resolve avatar URLs (needs a page and theme, not available in cron).
     */
    public function __construct(
        /** @var \context_course Course context. */
        protected \context_course $context,
        /** @var bool Whether to resolve avatar URLs (needs a page/theme, not available in cron). */
        protected bool $withavatars = true,
    ) {
    }

    /**
     * The Matrix user id of a Moodle user, or null when none has been created yet.
     *
     * @param int $userid Moodle user id.
     * @return string|null
     */
    public static function get_matrix_userid(int $userid): ?string {
        $matrixuserid = matrix_user_manager::get_matrixid_from_moodle($userid);
        return ($matrixuserid === null || $matrixuserid === '') ? null : $matrixuserid;
    }

    /**
     * Resolve a list of Matrix user ids to Moodle users.
     *
     * @param string[] $matrixuserids Matrix user ids.
     * @return array<string, array{userid: int, fullname: string, avatarurl: string}> Keyed by Matrix id; unknown ids are absent.
     */
    public function resolve(array $matrixuserids): array {
        global $DB, $PAGE;

        $matrixuserids = array_values(array_unique(array_filter($matrixuserids, 'is_string')));
        $missing = array_diff($matrixuserids, array_keys($this->resolved));

        if (!empty($missing)) {
            foreach ($missing as $id) {
                $this->resolved[$id] = null;
            }
            $fieldid = $this->get_profile_field_id();
            if ($fieldid !== null) {
                [$insql, $params] = $DB->get_in_or_equal($missing, SQL_PARAMS_NAMED, 'mx');
                $params['fieldid'] = $fieldid;
                $userfields = \core_user\fields::for_userpic()->including('username')->get_sql('u', false, '', '', false);
                $sql = "SELECT uid.data AS matrixuserid, {$userfields->selects}
                          FROM {user_info_data} uid
                          JOIN {user} u ON u.id = uid.userid
                         WHERE uid.fieldid = :fieldid
                               AND uid.data {$insql}
                               AND u.deleted = 0";
                $records = $DB->get_records_sql($sql, array_merge($params, $userfields->params));
                $canviewfullnames = has_capability('moodle/site:viewfullnames', $this->context);
                foreach ($records as $record) {
                    $matrixuserid = $record->matrixuserid;
                    $user = clone $record;
                    unset($user->matrixuserid);
                    $avatarurl = '';
                    if ($this->withavatars) {
                        $picture = new \user_picture($user);
                        $picture->size = self::AVATAR_SIZE;
                        $avatarurl = $picture->get_url($PAGE)->out(false);
                    }
                    $this->resolved[$matrixuserid] = [
                        'userid' => (int) $user->id,
                        'fullname' => fullname($user, $canviewfullnames),
                        'avatarurl' => $avatarurl,
                    ];
                }
            }
        }

        $result = [];
        foreach ($matrixuserids as $id) {
            if ($this->resolved[$id] !== null) {
                $result[$id] = $this->resolved[$id];
            }
        }
        return $result;
    }

    /**
     * Id of the custom profile field holding Matrix user ids.
     *
     * @return int|null
     */
    protected function get_profile_field_id(): ?int {
        global $DB;
        $shortname = get_config('communication_matrix', 'matrixuserid_field');
        if (empty($shortname)) {
            $shortname = 'matrixuserid';
        }
        $id = $DB->get_field('user_info_field', 'id', ['shortname' => $shortname]);
        return $id ? (int) $id : null;
    }
}
