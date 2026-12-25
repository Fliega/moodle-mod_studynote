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

namespace mod_studynote;

use mod_studynote\local\notebook;
use mod_studynote\local\source;

/**
 * Common parts of the tests: a course with a page, a book and a study notebook.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class studynote_testcase extends \advanced_testcase {
    /** @var \stdClass Course */
    protected \stdClass $course;

    /** @var \stdClass Page */
    protected \stdClass $page;

    /** @var \stdClass Study notebook */
    protected \stdClass $activity;

    /** @var \stdClass Learner */
    protected \stdClass $learner;

    /** @var \stdClass Teacher */
    protected \stdClass $teacher;

    /**
     * Creates the course.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        source::reset_caches();
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course(['enablecompletion' => 1, 'fullname' => 'Distributed systems']);
        $this->page = $generator->create_module('page', ['course' => $this->course->id, 'section' => 1, 'name' => 'Raft & Paxos']);
        $this->activity = $generator->create_module('studynote', ['course' => $this->course->id, 'name' => 'Notebook']);
        $this->learner = $generator->create_and_enrol($this->course, 'student');
        $this->teacher = $generator->create_and_enrol($this->course, 'editingteacher');
    }

    /**
     * The notebook as the current user sees it.
     *
     * @return notebook
     */
    protected function notebook(): notebook {
        return notebook::from_id((int) $this->activity->id);
    }

    /**
     * Deletes an activity.
     *
     * @param int $cmid
     */
    protected function delete_activity(int $cmid): void {
        $class = \core_courseformat\local\cmactions::class;
        if (method_exists($class, 'delete')) {
            \core_courseformat\formatactions::cm($this->course)->delete($cmid);
        } else {
            course_delete_module($cmid);
        }
    }

    /**
     * What a browser sends for a note.
     *
     * @param array $values
     * @return \stdClass
     */
    protected function input(array $values = []): \stdClass {
        return (object) ($values + [
            'id' => 0,
            'cmid' => (int) $this->page->cmid,
            'chapterid' => 0,
            'content' => '<p>Followers become candidates.</p>',
            'contentformat' => FORMAT_HTML,
            'quotedtext' => '',
            'mediatimestamp' => null,
            'isshared' => false,
            'isflashcard' => false,
        ]);
    }

    /**
     * Stores a note.
     *
     * @param \stdClass $user
     * @param array $values
     * @return \stdClass
     */
    protected function note(\stdClass $user, array $values = []): \stdClass {
        $record = $values + ['studynoteid' => $this->activity->id, 'userid' => $user->id, 'cmid' => $this->page->cmid];
        return $this->getDataGenerator()->get_plugin_generator('mod_studynote')->create_note($record);
    }
}
