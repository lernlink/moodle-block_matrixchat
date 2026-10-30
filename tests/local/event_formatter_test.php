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

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../matrix_test_helper_trait.php');

use block_matrixchat\matrix_test_helper_trait;

/**
 * Tests for the event formatter.
 *
 * @package    block_matrixchat
 * @category   test
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_matrixchat\local\event_formatter
 * @covers     \block_matrixchat\local\user_mapper
 */
final class event_formatter_test extends \advanced_testcase {
    use matrix_test_helper_trait;

    /**
     * Build a formatter for a fresh course.
     *
     * @param string|null $ownmatrixid Matrix id of the current user.
     * @param array $members Joined members.
     * @return array{0: event_formatter, 1: \stdClass} Formatter and course.
     */
    protected function make_formatter(?string $ownmatrixid = null, array $members = []): array {
        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        return [new event_formatter($context, new user_mapper($context), $ownmatrixid, $members), $course];
    }

    /**
     * Plain text is escaped, line breaks kept and URLs linked.
     */
    public function test_plain_text(): void {
        $this->resetAfterTest();
        [$formatter] = $this->make_formatter();

        $html = $formatter->format_plain("Hi <b>there</b>\nSee https://moodle.org/dev, ok?");

        $this->assertSame(
            'Hi &lt;b&gt;there&lt;/b&gt;<br>' . "\n"
            . 'See <a href="https://moodle.org/dev" target="_blank" rel="noopener noreferrer">https://moodle.org/dev</a>, ok?',
            $html,
        );
    }

    /**
     * Formatted bodies are cleaned and reply fallbacks removed.
     */
    public function test_formatted_body(): void {
        $this->resetAfterTest();
        [$formatter] = $this->make_formatter();

        $html = $formatter->format_html(
            '<mx-reply><blockquote>old</blockquote></mx-reply><p onclick="x()">Hello <script>alert(1)</script><em>world</em></p>'
        );

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertStringNotContainsString('old', $html);
        $this->assertStringContainsString('<em>world</em>', $html);
    }

    /**
     * Events are mapped to Moodle users, sorted, and non-message events dropped.
     */
    public function test_format_events(): void {
        $this->resetAfterTest();
        $this->configure_matrix();
        [$formatter, $course] = $this->make_formatter('@me:example.org', [
            '@bot:example.org' => ['display_name' => 'Course bot', 'avatar_url' => null],
        ]);
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Maria', 'lastname' => 'Mustermann']);
        $this->set_matrix_userid($user, '@maria:example.org');

        $events = [
            $this->text_event('$2', '@maria:example.org', 'Second', 1700000100),
            ['type' => 'm.room.member', 'event_id' => '$m', 'sender' => '@maria:example.org', 'origin_server_ts' => 1],
            $this->text_event('$1', '@me:example.org', 'First', 1700000000),
            $this->text_event('$3', '@bot:example.org', 'Bot', 1700000200, ['msgtype' => 'm.notice']),
            $this->text_event('$4', '@ghost:example.org', 'Ghost', 1700000300),
            ['type' => 'm.reaction', 'event_id' => '$r', 'sender' => '@me:example.org', 'origin_server_ts' => 1],
        ];

        $messages = $formatter->format_events($events);

        $this->assertSame(['$1', '$2', '$3', '$4'], array_column($messages, 'id'));

        $this->assertTrue($messages[0]['isown']);
        $this->assertSame('me', $messages[0]['sender']['name']);
        $this->assertSame(event_formatter::KIND_TEXT, $messages[0]['kind']);
        $this->assertSame('First', $messages[0]['html']);
        $this->assertSame(1700000000, $messages[0]['timestamp']);
        $this->assertSame(userdate(1700000000, '%Y-%m-%d'), $messages[0]['daykey']);
        $this->assertNotEmpty($messages[0]['daylabel']);
        $this->assertNotEmpty($messages[0]['timelabel']);
        $this->assertSame(date(DATE_ATOM, 1700000000), $messages[0]['datetime']);

        $this->assertFalse($messages[1]['isown']);
        $this->assertSame((int) $user->id, $messages[1]['sender']['userid']);
        $this->assertSame('Maria Mustermann', $messages[1]['sender']['name']);
        $this->assertNotEmpty($messages[1]['sender']['avatarurl']);

        $this->assertSame(event_formatter::KIND_NOTICE, $messages[2]['kind']);
        $this->assertSame('Course bot', $messages[2]['sender']['name']);
        $this->assertSame(0, $messages[2]['sender']['userid']);

        $this->assertSame('ghost', $messages[3]['sender']['name']);
    }

    /**
     * Redactions, edits and media placeholders.
     */
    public function test_special_events(): void {
        $this->resetAfterTest();
        [$formatter, $course] = $this->make_formatter();

        $redacted = $formatter->format_event([
            'type' => 'm.room.message',
            'event_id' => '$red',
            'sender' => '@a:example.org',
            'origin_server_ts' => 1000,
            'content' => [],
            'unsigned' => ['redacted_because' => ['type' => 'm.room.redaction']],
        ]);
        $this->assertSame(event_formatter::KIND_REDACTED, $redacted['kind']);
        $this->assertSame('', $redacted['html']);

        $edit = $formatter->format_event($this->text_event('$edit', '@a:example.org', '* New', 2000, [
            'm.new_content' => ['msgtype' => 'm.text', 'body' => 'New'],
            'm.relates_to' => ['rel_type' => 'm.replace', 'event_id' => '$orig'],
        ]));
        $this->assertSame('$orig', $edit['replaces']);
        $this->assertSame('New', $edit['html']);

        $original = $this->text_event('$orig', '@a:example.org', 'Old', 1500);
        $original['unsigned'] = ['m.relations' => ['m.replace' => [
            'event_id' => '$edit',
            'content' => ['m.new_content' => ['msgtype' => 'm.text', 'body' => 'Newest']],
        ]]];
        $formatted = $formatter->format_event($original);
        $this->assertTrue($formatted['edited']);
        $this->assertSame('Newest', $formatted['html']);
        $this->assertNull($formatted['replaces']);

        // Attachments without a usable mxc URI (e.g. encrypted) keep the text placeholder.
        $image = $formatter->format_event($this->text_event('$img', '@a:example.org', 'cat.png', 1, ['msgtype' => 'm.image']));
        $this->assertSame(event_formatter::KIND_IMAGE, $image['kind']);
        $this->assertSame(get_string('imagemessage', 'block_matrixchat'), $image['html']);
        $this->assertArrayNotHasKey('media', $image);

        $file = $formatter->format_event($this->text_event('$f', '@a:example.org', 'a<b>.pdf', 1, ['msgtype' => 'm.file']));
        $this->assertSame(event_formatter::KIND_FILE, $file['kind']);
        $this->assertSame('[File: a&lt;b&gt;.pdf]', $file['html']);
        $this->assertArrayNotHasKey('media', $file);

        // Attachments with an mxc URI are described for the media proxy.
        $image = $formatter->format_event($this->text_event('$img2', '@a:example.org', 'cat.png', 1, [
            'msgtype' => 'm.image',
            'url' => 'mxc://matrix.example.org/cat',
            'info' => ['mimetype' => 'image/png', 'size' => 2048, 'w' => 640, 'h' => 480],
        ]));
        $this->assertSame('', $image['html']);
        $this->assertTrue($image['media']['isimage']);
        $this->assertSame('cat.png', $image['media']['name']);
        $this->assertSame(640, $image['media']['width']);
        $this->assertSame(display_size(2048), $image['media']['sizelabel']);
        $this->assertStringContainsString('media.php', $image['media']['url']);
        $this->assertStringContainsString('thumb=1', $image['media']['thumburl']);
        $this->assertStringContainsString('event=%24img2', $image['media']['url']);
        $this->assertStringContainsString('course=' . $course->id, $image['media']['url']);

        $file = $formatter->format_event($this->text_event('$f2', '@a:example.org', 'a<b>.pdf', 1, [
            'msgtype' => 'm.file',
            'filename' => 'notes.pdf',
            'url' => 'mxc://matrix.example.org/pdf',
            'info' => ['mimetype' => 'application/pdf'],
        ]));
        $this->assertFalse($file['media']['isimage']);
        $this->assertSame('notes.pdf', $file['media']['name']);
        $this->assertSame('', $file['media']['thumburl']);
        $this->assertSame('', $file['media']['sizelabel']);

        $weird = $formatter->format_event($this->text_event('$w', '@a:example.org', 'x', 1, ['msgtype' => 'm.location']));
        $this->assertSame(event_formatter::KIND_UNSUPPORTED, $weird['kind']);

        $txn = $this->text_event('$t', '@a:example.org', 'x', 1);
        $txn['unsigned'] = ['transaction_id' => 'abc'];
        $this->assertSame('abc', $formatter->format_event($txn)['txnid']);

        $this->assertNull($formatter->format_event(['type' => 'm.room.message', 'sender' => '@a:example.org']));
    }
}
