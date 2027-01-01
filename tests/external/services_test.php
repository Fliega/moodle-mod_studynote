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

namespace mod_studynote\external;

use core_external\external_api;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/studynote/tests/studynote_testcase.php');

/**
 * Tests for the web services, called the way a browser calls them.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_studynote\external\base
 * @covers     \mod_studynote\external\delete_note
 * @covers     \mod_studynote\external\get_flashcards
 * @covers     \mod_studynote\external\get_notes
 * @covers     \mod_studynote\external\review_flashcard
 * @covers     \mod_studynote\external\run_ai_action
 * @covers     \mod_studynote\external\save_feedback
 * @covers     \mod_studynote\external\save_grade
 * @covers     \mod_studynote\external\save_note
 * @covers     \mod_studynote\external\set_note_state
 */
final class services_test extends \mod_studynote\studynote_testcase {
    /**
     * Calls a service.
     *
     * @param string $name
     * @param array $args
     * @return array data, or errorcode
     */
    private function call(string $name, array $args): array {
        $_POST['sesskey'] = sesskey();
        $args += ['studynoteid' => $this->activity->id];
        $result = external_api::call_external_function("mod_studynote_{$name}", $args, true);
        return $result['error'] ? ['errorcode' => $result['exception']->errorcode] : ['data' => $result['data']];
    }

    /**
     * The whole way of a note.
     */
    public function test_note(): void {
        $this->getDataGenerator()->get_plugin_generator('mod_studynote')->create_prompt([
            'studynoteid' => $this->activity->id,
            'cmid' => $this->page->cmid,
            'prompttext' => '<p>Why?</p><script>x</script>',
        ]);
        $this->setUser($this->learner);
        $this->assertSame(['saved' => false], $this->call('save_note', ['note' => []])['data']);
        $result = $this->call('save_note', ['note' => [
            'cmid' => $this->page->cmid,
            'content' => '<p>n&lt;30</p>',
            'quotedtext' => 'a < b & c',
        ]])['data'];
        $this->assertTrue($result['saved']);
        $id = $result['note']['id'];
        $this->assertSame('a < b & c', $result['note']['quotedtext']);
        $this->assertFalse($result['note']['isshared']);

        $shared = $this->call('set_note_state', ['entryid' => $id, 'field' => 'isshared', 'value' => 1]);
        $this->assertTrue($shared['data']['isshared']);
        $this->call('set_note_state', ['entryid' => $id, 'field' => 'isflashcard', 'value' => 1]);
        $error = $this->call('set_note_state', ['entryid' => $id, 'field' => 'userid', 'value' => 1]);
        $this->assertSame('invalidparameter', $error['errorcode']);

        $data = $this->call('get_notes', ['cmid' => $this->page->cmid])['data'];
        $this->assertStringContainsString('Why?', $data['prompt']);
        $this->assertStringNotContainsString('script', $data['prompt']);
        $this->assertSame([$id], array_column($data['notes'], 'id'));
        $this->assertSame([], $this->call('get_notes', [])['data']['notes']);

        $cards = $this->call('get_flashcards', [])['data'];
        $this->assertSame('a < b & c', $cards[0]['front']);
        $this->assertTrue($cards[0]['due']);
        $this->assertSame(1, $this->call('review_flashcard', ['entryid' => $id, 'known' => 1])['data']['days']);
        $this->assertFalse($this->call('get_flashcards', [])['data'][0]['due']);

        $this->setUser($this->teacher);
        $this->assertTrue($this->call('save_feedback', ['entryid' => $id, 'comment' => 'n<30 is right'])['data']);
        $this->assertTrue($this->call('save_grade', ['userid' => $this->learner->id, 'grade' => 90])['data']);
        $this->assertTrue($this->call('save_grade', ['userid' => $this->learner->id, 'grade' => null])['data']);

        $this->setUser($this->learner);
        $feedback = $this->call('get_notes', ['cmid' => $this->page->cmid])['data']['notes'][0]['feedback'];
        $this->assertStringContainsString('n&lt;30 is right', $feedback);
        $this->assertTrue($this->call('delete_note', ['entryid' => $id])['data']);
        $this->assertSame([], $this->call('get_notes', ['cmid' => $this->page->cmid])['data']['notes']);
    }

    /**
     * Two windows, called like the page does it.
     */
    public function test_two_windows(): void {
        $this->setUser($this->learner);
        $note = $this->call('save_note', ['note' => ['content' => 'Old']])['data']['note'];
        $listed = $this->call('get_notes', [])['data']['notes'][0];
        $this->assertSame($note['version'], $listed['version']);
        $args = ['id' => $note['id'], 'version' => $note['version']];
        $first = $this->call('save_note', ['note' => $args + ['content' => 'One']])['data']['note'];
        $second = $this->call('save_note', ['note' => $args + ['content' => 'Two']])['data']['note'];
        $this->assertSame($note['id'], $first['id']);
        $this->assertNotSame($note['id'], $second['id']);
        $again = $this->call('save_note', ['note' => ['content' => 'Two', 'again' => 1]])['data']['note'];
        $this->assertSame($second['id'], $again['id']);
    }

    /**
     * Roles reach only the services made for them.
     */
    public function test_access(): void {
        $note = $this->note($this->learner, ['isshared' => 1, 'isflashcard' => 1]);
        $calls = [
            'get_notes' => [[], 'learner'],
            'save_note' => [['note' => ['content' => 'x']], 'learner'],
            'set_note_state' => [['entryid' => $note->id, 'field' => 'isshared', 'value' => 1], 'learner'],
            'get_flashcards' => [[], 'learner'],
            'review_flashcard' => [['entryid' => $note->id, 'known' => 1], 'learner'],
            'save_feedback' => [['entryid' => $note->id, 'comment' => 'x'], 'teacher'],
            'save_grade' => [['userid' => $this->learner->id, 'grade' => 5], 'teacher'],
            'delete_note' => [['entryid' => $note->id], 'learner'],
        ];
        $stranger = $this->getDataGenerator()->create_user();
        foreach ($calls as $name => [$args, $role]) {
            $wrong = $role === 'learner' ? $this->teacher : $this->learner;
            $this->setUser($wrong);
            $this->assertSame('nopermissions', $this->call($name, $args)['errorcode'], $name);
            $this->setUser($stranger);
            $this->assertSame('requireloginerror', $this->call($name, $args)['errorcode'], $name);
            $this->setGuestUser();
            $this->assertArrayHasKey('errorcode', $this->call($name, $args), $name);
            $this->setUser($this->$role);
            $this->assertArrayHasKey('data', $this->call($name, $args), $name);
        }
    }

    /**
     * A hidden notebook is closed.
     */
    public function test_hidden(): void {
        set_coursemodule_visible($this->activity->cmid, 0);
        $this->setUser($this->learner);
        $this->assertSame('requireloginerror', $this->call('get_notes', [])['errorcode']);
    }

    /**
     * The action of the assistant has to be known, and feedback is for teachers.
     */
    public function test_ai_access(): void {
        $note = $this->note($this->learner, ['isshared' => 1]);
        $this->setUser($this->learner);
        $this->assertSame('invalidparameter', $this->call('run_ai_action', ['action' => 'other'])['errorcode']);
        $error = $this->call('run_ai_action', ['action' => 'feedback', 'entryid' => $note->id]);
        $this->assertSame('nopermissions', $error['errorcode']);
        $this->assertSame('error:aiunavailable', $this->call('run_ai_action', ['action' => 'summarise'])['errorcode']);
        $this->setUser($this->teacher);
        $this->assertSame('nopermissions', $this->call('run_ai_action', ['action' => 'summarise'])['errorcode']);
    }
}
