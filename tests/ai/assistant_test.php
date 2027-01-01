<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace mod_studynote\ai;

use core_ai\aiactions\base as ai_action;
use core_ai\aiactions\generate_text;
use core_ai\aiactions\responses\response_generate_text;
use core_ai\aiactions\responses\response_summarise_text;
use core_ai\aiactions\summarise_text;
use core_ai\manager;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/studynote/tests/studynote_testcase.php');

/**
 * Tests for the assistant. No request leaves the server.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_studynote\ai\assistant
 */
final class assistant_test extends \mod_studynote\studynote_testcase {
    /** @var string[] Texts sent to the provider */
    private array $sent = [];

    /**
     * Sets a provider up and answers for it.
     *
     * @param string $answer Empty for a failure
     */
    private function provide(string $answer): void {
        global $DB;
        if (method_exists(manager::class, 'create_provider_instance')) {
            \core\di::get(manager::class)->create_provider_instance(
                classname: '\aiprovider_openai\provider',
                name: 'Test',
                enabled: true,
                config: ['apikey' => 'x'],
            );
        } else {
            set_config('enabled', 1, 'aiprovider_openai');
            set_config('apikey', 'x', 'aiprovider_openai');
            \core_plugin_manager::reset_caches();
        }
        $builder = $this->getMockBuilder(manager::class)->onlyMethods(['process_action']);
        if (method_exists(manager::class, '__construct')) {
            $builder->setConstructorArgs([$DB]);
        }
        $manager = $builder->getMock();
        $manager->method('process_action')->willReturnCallback(function (ai_action $action) use ($answer) {
            $this->sent[] = $action->get_configuration('prompttext');
            $class = $action instanceof summarise_text ? response_summarise_text::class : response_generate_text::class;
            if ($answer === '') {
                $error = ['success' => false, 'errorcode' => 500, 'errormessage' => 'secret detail'];
                // Later versions of Moodle need a name for the error as well.
                $named = property_exists(\core_ai\aiactions\responses\response_base::class, 'error');
                return new $class(...$error, ...($named ? ['error' => 'broken'] : []));
            }
            $response = new $class(success: true);
            $response->set_response_data(['generatedcontent' => $answer]);
            return $response;
        });
        \core\di::set(manager::class, $manager);
    }

    /**
     * Accepts the AI policy for the current user.
     */
    private function accept(): void {
        global $USER;
        manager::user_policy_accepted((int) $USER->id, \context_system::instance()->id);
    }

    /**
     * Without a provider nothing is offered.
     */
    public function test_unavailable(): void {
        $this->setUser($this->learner);
        $assistant = new assistant($this->notebook());
        foreach (['summarise', 'cards', 'feedback'] as $action) {
            $this->assertFalse($assistant->is_available($action));
        }
        $this->accept();
        $this->expectExceptionMessage(get_string('error:aiunavailable', 'mod_studynote'));
        $assistant->summarise(0);
    }

    /**
     * A provider is not enough without the capability.
     */
    public function test_capability(): void {
        global $DB;
        $this->provide('x');
        $this->setUser($this->learner);
        $this->assertTrue((new assistant($this->notebook()))->is_available('cards'));
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('mod/studynote:useai', CAP_PROHIBIT, $roleid, \context_system::instance(), true);
        $this->assertFalse((new assistant($this->notebook()))->is_available('cards'));
    }

    /**
     * Nothing is sent before the policy is accepted.
     */
    public function test_policy(): void {
        $this->provide('x');
        $this->note($this->learner);
        $this->setUser($this->learner);
        try {
            (new assistant($this->notebook()))->summarise((int) $this->page->cmid);
            $this->fail('The policy was not checked');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:aipolicy', $e->errorcode);
        }
        $this->assertSame([], $this->sent);
    }

    /**
     * A summary comes from the own notes on this activity, and its HTML is cleaned.
     */
    public function test_summarise(): void {
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->note($other, ['content' => 'foreign note']);
        $this->note($this->learner, ['content' => '<p>own note</p>', 'quotedtext' => 'own quote']);
        $this->note($this->learner, ['content' => 'general note', 'cmid' => 0]);
        $this->provide("**Short** <script>alert(1)</script> ![x](https://evil.example/?note=own)");
        $this->setUser($this->learner);
        $this->accept();
        $html = (new assistant($this->notebook()))->summarise((int) $this->page->cmid);
        $this->assertStringContainsString('<strong>Short</strong>', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('evil.example', $html, 'A picture would send text of the notes elsewhere');
        $this->assertStringContainsString('own note', $this->sent[0]);
        $this->assertStringContainsString('own quote', $this->sent[0]);
        $this->assertStringNotContainsString('foreign', $this->sent[0]);
        $this->assertStringNotContainsString('general', $this->sent[0]);
    }

    /**
     * Without notes nothing is sent.
     */
    public function test_no_notes(): void {
        $this->provide('x');
        $this->setUser($this->learner);
        $this->accept();
        $this->expectExceptionMessage(get_string('error:ainonotes', 'mod_studynote'));
        (new assistant($this->notebook()))->cards((int) $this->page->cmid);
    }

    /**
     * Drafts of feedback need a shared note, and the name of its author is not sent.
     */
    public function test_feedback(): void {
        $generator = $this->getDataGenerator();
        $user = $generator->create_and_enrol($this->course, 'student', ['firstname' => 'Zebedee', 'lastname' => 'Quill']);
        $shared = $this->note($user, ['content' => 'shared note', 'isshared' => 1]);
        $private = $this->note($user, ['content' => 'private note']);
        $generator->get_plugin_generator('mod_studynote')->create_prompt([
            'studynoteid' => $this->activity->id,
            'cmid' => $this->page->cmid,
            'prompttext' => 'Explain elections',
        ]);
        $this->provide(' Good start. ');
        $this->setUser($this->teacher);
        $this->accept();
        $assistant = new assistant($this->notebook());
        $this->assertSame('Good start.', $assistant->feedback((int) $shared->id));
        $this->assertStringContainsString('shared note', $this->sent[0]);
        $this->assertStringContainsString('Explain elections', $this->sent[0]);
        $this->assertStringNotContainsString('Zebedee', $this->sent[0]);
        $this->assertStringNotContainsString('Quill', $this->sent[0]);
        $this->expectException(\dml_missing_record_exception::class);
        $assistant->feedback((int) $private->id);
    }

    /**
     * Details of a failure stay on the server.
     */
    public function test_failure(): void {
        $this->provide('');
        $this->note($this->learner);
        $this->setUser($this->learner);
        $this->accept();
        try {
            (new assistant($this->notebook()))->summarise((int) $this->page->cmid);
            $this->fail('No error');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:aifailed', $e->errorcode);
            $this->assertStringNotContainsString('secret', $e->getMessage() . $e->debuginfo);
        }
    }

    /**
     * Models wrap their answer in all kinds of text.
     *
     * @dataProvider cards_provider
     * @param string $answer
     * @param array $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('cards_provider')]
    public function test_parse_cards(string $answer, array $expected): void {
        $this->assertSame($expected, assistant::parse_cards($answer));
    }

    /**
     * Answers of models.
     *
     * @return array
     */
    public static function cards_provider(): array {
        $card = ['question' => 'Q', 'options' => [], 'answer' => 'A'];
        return [
            'plain' => [json_encode([$card]), [['question' => 'Q', 'answer' => 'A']]],
            'in a block' => ["Here:\n~~~json\n" . json_encode([$card]) . "\n~~~", [['question' => 'Q', 'answer' => 'A']]],
            'options' => [
                json_encode([['question' => 'Q', 'options' => ['x', 2, ['bad']], 'answer' => 'x']]),
                [['question' => "Q\nA) x\nB) 2", 'answer' => 'x']],
            ],
            'too many' => [json_encode(array_fill(0, 9, $card)), array_fill(0, 3, ['question' => 'Q', 'answer' => 'A'])],
            'incomplete' => [json_encode([['question' => 'Q'], 'text', ['question' => ['x'], 'answer' => 'A']]), []],
            'no list' => ['I cannot do that.', []],
            'broken' => ['[{"question": "Q", ]', []],
            'reversed' => ['] and [', []],
        ];
    }
}
