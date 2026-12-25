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

/**
 * Behat data generator for the study notebook.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_mod_studynote_generator extends behat_generator_base {
    /**
     * Entities.
     *
     * @return array
     */
    protected function get_creatable_entities(): array {
        return [
            'notes' => [
                'singular' => 'note',
                'datagenerator' => 'note',
                'required' => ['studynote', 'user', 'content'],
                'switchids' => ['studynote' => 'studynoteid', 'user' => 'userid', 'activity' => 'cmid'],
            ],
            'prompts' => [
                'singular' => 'prompt',
                'datagenerator' => 'prompt',
                'required' => ['studynote', 'activity', 'prompttext'],
                'switchids' => ['studynote' => 'studynoteid', 'activity' => 'cmid'],
            ],
        ];
    }

    /**
     * Id of a notebook.
     *
     * @param string $idnumber ID number of the activity
     * @return int
     */
    protected function get_studynote_id(string $idnumber): int {
        return (int) $this->get_cm_by_activity_name('studynote', $idnumber)->instance;
    }

    /**
     * Course module of any activity.
     *
     * @param string $idnumber ID number of the activity
     * @return int
     */
    protected function get_activity_id(string $idnumber): int {
        global $DB;
        return (int) $DB->get_field('course_modules', 'id', ['idnumber' => $idnumber], MUST_EXIST);
    }
}
