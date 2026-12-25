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

use mod_studynote\local\grading;
use mod_studynote\local\prompts;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/studynote/tests/studynote_testcase.php');
require_once($CFG->dirroot . '/mod/studynote/lib.php');
require_once($CFG->libdir . '/gradelib.php');

/**
 * Tests for the functions Moodle calls, and for prompts.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::studynote_add_instance
 * @covers     ::studynote_update_instance
 * @covers     ::studynote_delete_instance
 * @covers     ::studynote_reset_userdata
 * @covers     ::studynote_grade_item_update
 * @covers     ::mod_studynote_output_fragment_editor
 * @covers     ::mod_studynote_output_fragment_notebook
 * @covers     \mod_studynote\local\prompts
 */
final class lib_test extends studynote_testcase {
    /**
     * Number of rows in each table of the plugin.
     *
     * @return int[]
     */
    private function rows(): array {
        global $DB;
        $count = fn($name) => $DB->count_records("studynote{$name}");
        return array_map($count, ['', '_prompts', '_entries', '_feedback', '_grades']);
    }

    /**
     * Fills the notebook, and a second one in another course.
     */
    private function fill(): void {
        $generator = $this->getDataGenerator();
        $second = $generator->create_module('studynote', ['course' => $generator->create_course()->id]);
        $plugin = $generator->get_plugin_generator('mod_studynote');
        $plugin->create_prompt(['studynoteid' => $this->activity->id, 'cmid' => $this->page->cmid, 'prompttext' => 'Why?']);
        $this->note($this->learner, ['feedback' => 'Good', 'isshared' => 1]);
        $this->note($this->learner, ['feedback' => 'Good', 'studynoteid' => $second->id]);
        $this->setAdminUser();
        grading::save_grade($this->notebook(), (int) $this->learner->id, 60.0);
    }

    /**
     * Deleting an activity deletes its data only.
     */
    public function test_delete(): void {
        $this->fill();
        $this->assertSame([2, 1, 2, 2, 1], $this->rows());
        $this->delete_activity((int) $this->activity->cmid);
        $this->assertSame([1, 0, 1, 1, 0], $this->rows());
        $this->assertFalse(studynote_delete_instance(0));
    }

    /**
     * A course reset deletes the data of learners and keeps the prompts.
     */
    public function test_reset(): void {
        $this->fill();
        $this->assertSame([], studynote_reset_userdata((object) ['courseid' => $this->course->id]));
        $result = studynote_reset_userdata((object) ['courseid' => $this->course->id, 'reset_studynote' => 1]);
        $this->assertFalse($result[0]['error']);
        $this->assertSame([2, 1, 1, 1, 0], $this->rows());
        $grades = grade_get_grades($this->course->id, 'mod', 'studynote', $this->activity->id, $this->learner->id);
        $this->assertNull($grades->items[0]->grades[$this->learner->id]->grade);
    }

    /**
     * Changing the settings changes the gradebook.
     */
    public function test_update(): void {
        $this->fill();
        $data = (object) ['instance' => $this->activity->id, 'course' => $this->course->id, 'name' => 'New', 'grade' => 50];
        $this->assertTrue(studynote_update_instance($data));
        $item = \grade_item::fetch(['itemmodule' => 'studynote', 'iteminstance' => $this->activity->id]);
        $this->assertSame('New', $item->itemname);
        $this->assertEquals(50, $item->grademax);
        $data = (object) ['instance' => $this->activity->id, 'course' => $this->course->id, 'name' => 'New', 'grade' => 0];
        studynote_update_instance($data);
        $item = \grade_item::fetch(['itemmodule' => 'studynote', 'iteminstance' => $this->activity->id]);
        $this->assertEquals(GRADE_TYPE_NONE, $item->gradetype);
    }

    /**
     * There is one prompt for each activity. An empty one deletes it.
     */
    public function test_prompts(): void {
        $this->setUser($this->teacher);
        $notebook = $this->notebook();
        $targets = prompts::targets($notebook);
        $this->assertSame([(int) $this->page->cmid], array_keys($targets));
        $cm = $targets[(int) $this->page->cmid];
        prompts::save($notebook, $cm, '<p>One</p>', FORMAT_HTML);
        prompts::save($notebook, $cm, '<p>Two</p>', FORMAT_HTML);
        $this->assertSame(['<p>Two</p>'], array_values(array_column(prompts::all($notebook->id), 'prompttext')));
        prompts::save($notebook, $cm, '<p>&nbsp;</p>', FORMAT_HTML);
        $this->assertNull(prompts::get($notebook->id, (int) $cm->id));
        $this->assertNull(prompts::get($notebook->id, 0));
    }

    /**
     * Fragments for learners.
     */
    public function test_fragments(): void {
        global $PAGE;
        $this->note($this->learner, ['content' => '<p>mine</p>']);
        $context = \context_module::instance($this->activity->cmid);
        $this->setUser($this->learner);
        $PAGE->set_url('/mod/studynote/view.php', ['id' => $this->activity->cmid]);
        $this->assertStringContainsString('<textarea', mod_studynote_output_fragment_editor(['context' => $context]));
        $this->assertStringContainsString('<p>mine</p>', mod_studynote_output_fragment_notebook(['context' => $context]));
        $this->setUser($this->teacher);
        $this->expectException(\required_capability_exception::class);
        mod_studynote_output_fragment_editor(['context' => $context]);
    }
}
