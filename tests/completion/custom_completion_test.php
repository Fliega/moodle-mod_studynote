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

namespace mod_studynote\completion;

use mod_studynote\local\notes;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/studynote/tests/studynote_testcase.php');
require_once($CFG->libdir . '/completionlib.php');

/**
 * Tests for completion.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_studynote\completion\custom_completion
 * @covers     \mod_studynote\local\notes
 */
final class custom_completion_test extends \mod_studynote\studynote_testcase {
    /**
     * Completion follows the number of notes in both directions.
     */
    public function test_rules(): void {
        $this->activity = $this->getDataGenerator()->create_module('studynote', [
            'course' => $this->course->id,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionnotes' => 2,
            'completionshared' => 1,
        ]);
        $this->setUser($this->learner);
        $state = function (): int {
            $cm = get_coursemodule_from_id('studynote', $this->activity->cmid);
            $completion = new \completion_info(get_course($this->course->id));
            return (int) $completion->get_data($cm, false, $this->learner->id)->completionstate;
        };
        $first = notes::save($this->notebook(), $this->input());
        $this->assertSame(COMPLETION_INCOMPLETE, $state());
        $second = notes::save($this->notebook(), $this->input());
        $this->assertSame(COMPLETION_INCOMPLETE, $state());
        notes::set_state($this->notebook(), (int) $first->id, 'isshared', true);
        $this->assertSame(COMPLETION_COMPLETE, $state());
        notes::set_state($this->notebook(), (int) $first->id, 'isshared', false);
        $this->assertSame(COMPLETION_INCOMPLETE, $state());
        notes::set_state($this->notebook(), (int) $first->id, 'isshared', true);
        notes::delete($this->notebook(), (int) $second->id);
        $this->assertSame(COMPLETION_INCOMPLETE, $state());

        $rules = new custom_completion($this->notebook()->cm, (int) $this->learner->id);
        $this->assertSame(COMPLETION_INCOMPLETE, $rules->get_state('completionnotes'));
        $this->assertSame(COMPLETION_COMPLETE, $rules->get_state('completionshared'));
        $this->assertSame(custom_completion::get_defined_custom_rules(), array_keys($rules->get_custom_rule_descriptions()));
    }
}
