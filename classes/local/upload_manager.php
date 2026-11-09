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

use core_form\filetypes_util;

/**
 * Validates uploaded files and posts them to the course room.
 *
 * Files are pushed straight to the Matrix media repository with the user's
 * token; nothing is stored in Moodle.
 *
 * @package    block_matrixchat
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class upload_manager {
    /** @var int Default maximum upload size in bytes when the setting is unset. */
    public const DEFAULT_MAX_BYTES = 10 * 1024 * 1024;
    /** @var string Default allowed file types. */
    public const DEFAULT_FILETYPES = 'image,document';

    /** @var string[] Image types the browser renders inline. */
    protected const IMAGE_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/bmp', 'image/avif'];

    /**
     * Constructor.
     *
     * @param course_chat $chat The course chat of the current user.
     */
    public function __construct(
        /** @var course_chat The course chat. */
        protected course_chat $chat,
    ) {
    }

    /**
     * Whether uploads are possible for the current user.
     *
     * @return bool
     */
    public function is_enabled(): bool {
        return $this->chat->can_post() && $this->chat->can_upload();
    }

    /**
     * Effective upload limit in bytes: the smaller of the plugin setting and the homeserver limit.
     *
     * @param bool $askserver Whether to query the homeserver limit (one request, cached per session).
     * @return int
     */
    public function get_max_bytes(bool $askserver = true): int {
        global $CFG;
        $max = (int) get_config('block_matrixchat', 'maxuploadsize');
        if ($max <= 0) {
            $max = self::DEFAULT_MAX_BYTES;
        }
        if (!empty($CFG->maxbytes)) {
            $max = min($max, (int) $CFG->maxbytes);
        }
        if ($askserver) {
            $serverlimit = $this->chat->get_upload_limit();
            if ($serverlimit !== null) {
                $max = min($max, $serverlimit);
            }
        }
        return $max;
    }

    /**
     * Allowed file types as configured (filetypes notation).
     *
     * @return string
     */
    public static function get_allowed_types(): string {
        $types = (string) get_config('block_matrixchat', 'allowedfiletypes');
        return $types === '' ? self::DEFAULT_FILETYPES : $types;
    }

    /**
     * Value for the accept attribute of the file input, built from the allowed types.
     *
     * The browser filter is only a convenience; validate() is the actual check.
     *
     * @return string Comma separated extensions, or an empty string when all types are allowed.
     */
    public static function get_accept(): string {
        $extensions = (new filetypes_util())->expand(self::get_allowed_types());
        if (!$extensions || in_array('*', $extensions, true)) {
            return '';
        }
        return implode(',', $extensions);
    }

    /**
     * Validate a file from $_FILES.
     *
     * @param array $file One entry of $_FILES (keys name, type, tmp_name, error, size).
     * @throws chat_exception
     */
    public function validate(array $file): void {
        $this->chat->require_access('block/matrixchat:post');
        if (!$this->chat->can_upload()) {
            throw new chat_exception(chat_exception::NOACCESS);
        }

        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw new chat_exception(chat_exception::FILETOOLARGE, display_size($this->get_max_bytes()));
        }
        if ($error !== UPLOAD_ERR_OK || empty($file['tmp_name']) || !$this->is_uploaded($file['tmp_name'])) {
            throw new chat_exception(chat_exception::UPLOADFAILED, null, 'PHP upload error ' . $error);
        }

        $filename = clean_filename((string) ($file['name'] ?? ''));
        if ($filename === '' || $filename === '.') {
            throw new chat_exception(chat_exception::UPLOADFAILED, null, 'Empty file name');
        }

        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0) {
            throw new chat_exception(chat_exception::UPLOADFAILED, null, 'Empty file');
        }
        if ($size > $this->get_max_bytes()) {
            throw new chat_exception(chat_exception::FILETOOLARGE, display_size($this->get_max_bytes()));
        }

        $util = new filetypes_util();
        if (!$util->is_allowed_file_type($filename, self::get_allowed_types())) {
            throw new chat_exception(chat_exception::FILETYPENOTALLOWED, $filename);
        }
    }

    /**
     * Validate, upload and post a file.
     *
     * @param array $file One entry of $_FILES.
     * @param string $txnid Client transaction id.
     * @return string The event id.
     * @throws chat_exception
     */
    public function send(array $file, string $txnid): string {
        $this->validate($file);

        $filename = clean_filename((string) $file['name']);
        $mimetype = mimeinfo('type', $filename);
        $content = file_get_contents($file['tmp_name']);
        if ($content === false) {
            throw new chat_exception(chat_exception::UPLOADFAILED, null, 'Cannot read uploaded file');
        }

        $info = ['mimetype' => $mimetype, 'size' => strlen($content)];
        $isimage = false;
        if (in_array($mimetype, self::IMAGE_TYPES, true)) {
            // Corrupt data makes getimagesizefromstring() emit a warning; treat it as "not an image".
            set_error_handler(static fn(): bool => true);
            try {
                $dimensions = getimagesizefromstring($content);
            } finally {
                restore_error_handler();
            }
            if (is_array($dimensions) && !empty($dimensions[0]) && !empty($dimensions[1])) {
                $isimage = true;
                $info['w'] = (int) $dimensions[0];
                $info['h'] = (int) $dimensions[1];
            } else {
                // Not a real image: never let the browser render it inline.
                $mimetype = 'application/octet-stream';
                $info['mimetype'] = $mimetype;
            }
        }

        $mxc = $this->chat->upload_media($content, $mimetype, $filename);

        return $this->chat->send_content([
            'msgtype' => $isimage ? 'm.image' : 'm.file',
            'body' => $filename,
            'filename' => $filename,
            'url' => $mxc,
            'info' => $info,
        ], $txnid);
    }

    /**
     * Whether the path is a genuine PHP upload (overridable in tests).
     *
     * @param string $path The temporary path.
     * @return bool
     */
    protected function is_uploaded(string $path): bool {
        if (defined('PHPUNIT_TEST') && PHPUNIT_TEST) {
            return is_readable($path);
        }
        return is_uploaded_file($path);
    }
}
