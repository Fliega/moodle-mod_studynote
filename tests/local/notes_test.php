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

namespace mod_studynote\local;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/studynote/tests/studynote_testcase.php');

/**
 * Tests for writing notes.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_studynote\local\notes
 * @covers     \mod_studynote\local\source
 * @covers     \mod_studynote\local\presenter
 */
final class notes_test extends \mod_studynote\studynote_testcase {
    /**
     * A note keeps its place, its first time stamp and nothing dangerous.
     */
    public function test_save(): void {
        $this->setUser($this->learner);
        $sink = $this->redirectEvents();
        $entry = notes::save($this->notebook(), $this->input([
            'content' => '<p onclick="x()">Term n&lt;30 <a href="https://a.test/#studynote-t=252,1">[04:12]</a>'
                . '<script>alert(1)</script></p>',
            'quotedtext' => 'if n<30 then',
            'isshared' => true,
        ]));
        $this->assertSame((int) $this->page->cmid, (int) $entry->cmid);
        $this->assertSame(1, (int) $entry->sectionnum);
        $this->assertSame(252, (int) $entry->mediatimestamp);
        $this->assertSame('if n<30 then', $entry->quotedtext);
        $this->assertStringNotContainsString('script', $entry->content);
        $this->assertStringNotContainsString('onclick', $entry->content);
        $names = array_map(fn($event) => $event::class, $sink->get_events());
        $this->assertContains(\mod_studynote\event\note_created::class, $names);
        $this->assertContains(\mod_studynote\event\note_shared::class, $names);

        $note = presenter::note($this->notebook(), $entry);
        $this->assertSame('Raft &amp; Paxos', $note['sourcename']);
        $this->assertSame('Raft & Paxos', $note['sourceplain']);
        $this->assertSame('04:12', $note['timelabel']);
        $this->assertStringEndsWith('#studynote-t=252', $note['timeurl']);
        $this->assertStringEndsWith('#:~:text=if%20n%3C30%20then', $note['quoteurl']);
    }

    /**
     * Autosave changes the same note, and an empty new note is not stored.
     */
    public function test_save_again(): void {
        global $DB;
        $this->setUser($this->learner);
        $this->assertNull(notes::save($this->notebook(), $this->input(['content' => '<p>&nbsp;</p>'])));
        $first = notes::save($this->notebook(), $this->input());
        $sink = $this->redirectEvents();
        // The place cannot be changed later.
        $second = notes::save($this->notebook(), $this->input(['id' => $first->id, 'content' => '<p>New</p>', 'cmid' => 0]));
        $this->assertSame((int) $first->id, (int) $second->id);
        $this->assertSame((int) $this->page->cmid, (int) $second->cmid);
        $this->assertSame('<p>New</p>', $second->content);
        $this->assertCount(0, $sink->get_events());
        $this->assertSame(1, $DB->count_records('studynote_entries'));
    }

    /**
     * Notes of other people cannot be read, changed or deleted.
     */
    public function test_isolation(): void {
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $note = $this->note($other, ['isshared' => 1, 'isflashcard' => 1]);
        foreach ([$this->learner, $this->teacher] as $user) {
            $this->setUser($user);
            $this->assertSame([], notes::all($this->notebook()));
            $this->assertSame([], notes::flashcards($this->notebook()));
            $calls = [
                fn() => notes::get($this->notebook(), (int) $note->id),
                fn() => notes::save($this->notebook(), $this->input(['id' => $note->id])),
                fn() => notes::set_state($this->notebook(), (int) $note->id, 'isshared', false),
                fn() => notes::delete($this->notebook(), (int) $note->id),
                fn() => notes::review($this->notebook(), (int) $note->id, true),
            ];
            foreach ($calls as $i => $call) {
                try {
                    $call();
                    $this->fail("Call {$i} was allowed");
                } catch (\dml_missing_record_exception $e) {
                    $this->assertStringStartsWith('invalidrecord', $e->errorcode);
                }
            }
        }
    }

    /**
     * A note of another notebook does not open with this one.
     */
    public function test_other_notebook(): void {
        $second = $this->getDataGenerator()->create_module('studynote', ['course' => $this->course->id]);
        $note = $this->note($this->learner, ['studynoteid' => $second->id]);
        $this->setUser($this->learner);
        $this->expectException(\dml_missing_record_exception::class);
        notes::get($this->notebook(), (int) $note->id);
    }

    /**
     * Sharing needs a capability, taking back does not.
     */
    public function test_share(): void {
        global $DB;
        $note = $this->note($this->learner, ['isshared' => 1, 'feedback' => 'Good']);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('mod/studynote:sharenote', CAP_PROHIBIT, $roleid, \context_system::instance(), true);
        $this->setUser($this->learner);
        // Somebody who edits a shared note does not share it again.
        $entry = notes::save($this->notebook(), $this->input(['id' => $note->id, 'isshared' => true]));
        $this->assertSame('Good', $entry->commenttext);
        $entry = notes::set_state($this->notebook(), (int) $note->id, 'isshared', false);
        $this->assertSame(0, (int) $entry->isshared);
        $this->expectException(\required_capability_exception::class);
        notes::set_state($this->notebook(), (int) $note->id, 'isshared', true);
    }

    /**
     * Hidden activities and those of other courses do not become the place of a note.
     */
    public function test_place(): void {
        $generator = $this->getDataGenerator();
        $hidden = $generator->create_module('page', ['course' => $this->course->id, 'visible' => 0, 'name' => 'Secret']);
        $foreign = $generator->create_module('page', ['course' => $generator->create_course()->id, 'name' => 'Secret']);
        $this->setUser($this->learner);
        foreach ([$hidden->cmid, $foreign->cmid, $this->activity->cmid] as $cmid) {
            $entry = notes::save($this->notebook(), $this->input(['cmid' => $cmid]));
            $this->assertSame(0, (int) $entry->cmid);
            $this->assertStringNotContainsString('Secret', $entry->title);
        }
        // An activity that is hidden later keeps the name it had, without a link.
        $entry = notes::save($this->notebook(), $this->input());
        set_coursemodule_visible($this->page->cmid, 0);
        $this->course = get_course($this->course->id);
        $note = presenter::note($this->notebook(), $entry);
        $this->assertSame('', $note['sourceurl']);
        $this->assertSame('Raft &amp; Paxos', $note['sourcename']);
    }

    /**
     * Notes in a book belong to a chapter.
     */
    public function test_chapter(): void {
        $generator = $this->getDataGenerator();
        $book = $generator->create_module('book', ['course' => $this->course->id, 'name' => 'Handbook']);
        $chapters = $generator->get_plugin_generator('mod_book');
        $open = $chapters->create_chapter(['bookid' => $book->id, 'title' => 'Elections', 'pagenum' => 1]);
        $hidden = $chapters->create_chapter(['bookid' => $book->id, 'title' => 'Draft', 'pagenum' => 2, 'hidden' => 1]);
        $this->setUser($this->learner);
        $entry = notes::save($this->notebook(), $this->input(['cmid' => $book->cmid, 'chapterid' => $open->id]));
        $note = presenter::note($this->notebook(), $entry);
        $this->assertSame('Handbook: Elections', $note['sourcename']);
        $this->assertStringContainsString("chapterid={$open->id}", $note['sourceurl']);
        $entry = notes::save($this->notebook(), $this->input(['cmid' => $book->cmid, 'chapterid' => $hidden->id]));
        $this->assertSame(0, (int) $entry->chapterid);
    }

    /**
     * Texts have a limit.
     *
     * @dataProvider too_long_provider
     * @param array $values
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('too_long_provider')]
    public function test_too_long(array $values): void {
        $this->setUser($this->learner);
        $this->expectExceptionMessage(get_string('error:toolong', 'mod_studynote'));
        notes::save($this->notebook(), $this->input($values));
    }

    /**
     * Texts that are too long.
     *
     * @return array
     */
    public static function too_long_provider(): array {
        return [
            'content' => [['content' => str_repeat('ä', notes::MAX_CONTENT + 1)]],
            'quote' => [['quotedtext' => str_repeat('ä', notes::MAX_QUOTE + 1)]],
        ];
    }

    /**
     * A person cannot store any number of notes.
     */
    public function test_too_many(): void {
        global $DB;
        $row = (array) $this->note($this->learner);
        unset($row['id']);
        $DB->insert_records('studynote_entries', array_fill(0, notes::MAX_NOTES - 1, $row));
        $this->setUser($this->learner);
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage((string) notes::MAX_NOTES);
        notes::save($this->notebook(), $this->input());
    }

    /**
     * Cards that are known come back later and later.
     */
    public function test_review(): void {
        $clock = $this->mock_clock_with_frozen();
        $note = $this->note($this->learner, ['isflashcard' => 1]);
        $plain = $this->note($this->learner);
        $this->setUser($this->learner);
        foreach ([1, 3, 7, 16, 35, 35] as $days) {
            $entry = notes::review($this->notebook(), (int) $note->id, true);
            $this->assertSame($clock->time() + $days * DAYSECS, (int) $entry->carddue);
        }
        $entry = notes::review($this->notebook(), (int) $note->id, false);
        $this->assertSame($clock->time(), (int) $entry->carddue);
        $this->assertSame(0, (int) $entry->cardbox);
        $this->expectExceptionMessage(get_string('error:noflashcard', 'mod_studynote'));
        notes::review($this->notebook(), (int) $plain->id, true);
    }

    /**
     * Deleting a note deletes the feedback on it, and only that.
     */
    public function test_delete(): void {
        global $DB;
        $note = $this->note($this->learner, ['feedback' => 'One']);
        $this->note($this->learner, ['feedback' => 'Two']);
        $this->setUser($this->learner);
        $sink = $this->redirectEvents();
        notes::delete($this->notebook(), (int) $note->id);
        $this->assertSame(['Two'], $DB->get_fieldset_select('studynote_feedback', 'commenttext', ''));
        $this->assertInstanceOf(\mod_studynote\event\note_deleted::class, $sink->get_events()[0]);
    }

    /**
     * Positions in a video.
     */
    public function test_time_label(): void {
        $this->assertSame('00:00', presenter::time_label(0));
        $this->assertSame('04:12', presenter::time_label(252));
        $this->assertSame('1:04:12', presenter::time_label(3852));
    }

    /**
     * Two windows show the same note, and both are used for writing. Neither text is lost, and the second one stays private.
     */
    public function test_changed_in_two_windows(): void {
        $note = $this->note($this->learner, ['content' => '<p>Old</p>', 'isshared' => 1]);
        $this->setUser($this->learner);
        $known = notes::version(notes::get($this->notebook(), (int) $note->id));
        $input = ['id' => $note->id, 'version' => $known, 'isshared' => true];
        $first = notes::save($this->notebook(), $this->input(['content' => '<p>First window</p>'] + $input));
        $this->assertSame((int) $note->id, (int) $first->id);
        $second = notes::save($this->notebook(), $this->input(['content' => '<p>Second window</p>'] + $input));
        $this->assertNotSame((int) $note->id, (int) $second->id);
        $this->assertSame('<p>Second window</p>', $second->content);
        $this->assertSame(0, (int) $second->isshared);
        $this->assertSame('<p>First window</p>', notes::get($this->notebook(), (int) $note->id)->content);
        // The same text twice, for example after an answer that got lost, is no conflict.
        $again = notes::save($this->notebook(), $this->input(['content' => '<p>First window</p>'] + $input));
        $this->assertSame((int) $note->id, (int) $again->id);
        $this->assertSame(2, notes::count($this->notebook()->id, (int) $this->learner->id));
    }

    /**
     * Somebody writes on in a window while the note is deleted in another one.
     */
    public function test_deleted_in_another_window(): void {
        $this->setUser($this->learner);
        $entry = notes::save($this->notebook(), $this->input(['isshared' => true]));
        notes::delete($this->notebook(), (int) $entry->id);
        $input = ['id' => $entry->id, 'version' => notes::version($entry), 'content' => '<p>Goes on</p>', 'isshared' => true];
        $copy = notes::save($this->notebook(), $this->input($input));
        $this->assertSame('<p>Goes on</p>', $copy->content);
        $this->assertSame(0, (int) $copy->isshared);
        $this->assertNull(notes::save($this->notebook(), $this->input(['content' => ''] + $input)));
    }

    /**
     * A note that was taken back or shared in another window stays so while somebody writes on here.
     */
    public function test_states_of_another_window(): void {
        $this->setUser($this->learner);
        $entry = notes::save($this->notebook(), $this->input(['isshared' => true]));
        $input = ['id' => $entry->id, 'version' => notes::version($entry), 'content' => '<p>Goes on</p>'];
        notes::set_state($this->notebook(), (int) $entry->id, 'isshared', false);
        notes::set_state($this->notebook(), (int) $entry->id, 'isflashcard', true);
        $saved = notes::save($this->notebook(), $this->input($input + ['isshared' => true]));
        $this->assertSame([(int) $entry->id, 0, 1], [(int) $saved->id, (int) $saved->isshared, (int) $saved->isflashcard]);
        // What is changed in this window counts.
        $input['version'] = notes::version($saved);
        $saved = notes::save($this->notebook(), $this->input($input + ['isshared' => true, 'isflashcard' => true]));
        $this->assertSame([1, 1], [(int) $saved->isshared, (int) $saved->isflashcard]);
    }

    /**
     * A version is no way to the note of another person: the text becomes an own note, and nothing else is told.
     */
    public function test_version_of_another_person(): void {
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $note = $this->note($other, ['content' => '<p>Secret</p>']);
        $this->setUser($this->learner);
        $entry = notes::save($this->notebook(), $this->input(['id' => $note->id, 'version' => 'x:00', 'content' => '<p>Mine</p>']));
        $this->assertSame((int) $this->learner->id, (int) $entry->userid);
        $this->assertNotSame((int) $note->id, (int) $entry->id);
        $this->setUser($other);
        $this->assertSame('<p>Secret</p>', notes::get($this->notebook(), (int) $note->id)->content);
    }

    /**
     * A new note whose answer was lost is sent again. It is stored once, but two equal notes on purpose stay two.
     */
    public function test_sent_again(): void {
        $this->setUser($this->learner);
        $first = notes::save($this->notebook(), $this->input());
        $again = notes::save($this->notebook(), $this->input(['again' => true]));
        $this->assertSame((int) $first->id, (int) $again->id);
        $elsewhere = notes::save($this->notebook(), $this->input(['again' => true, 'cmid' => 0]));
        $this->assertNotSame((int) $first->id, (int) $elsewhere->id);
        $meant = notes::save($this->notebook(), $this->input());
        $this->assertNotSame((int) $first->id, (int) $meant->id);
    }
}
