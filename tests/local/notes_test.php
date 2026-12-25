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
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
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
}
