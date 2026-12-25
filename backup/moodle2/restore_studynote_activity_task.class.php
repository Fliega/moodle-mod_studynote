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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/studynote/backup/moodle2/restore_studynote_stepslib.php');

/**
 * Restore of a study notebook.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_studynote_activity_task extends restore_activity_task {
    /**
     * There are no settings of its own.
     */
    protected function define_my_settings() {
    }

    /**
     * Steps of the restore.
     */
    protected function define_my_steps() {
        $this->add_step(new restore_studynote_activity_structure_step('studynote_structure', 'studynote.xml'));
    }

    /**
     * Texts with links that have to be changed.
     *
     * @return restore_decode_content[]
     */
    public static function define_decode_contents() {
        return [
            new restore_decode_content('studynote', ['intro'], 'studynote'),
            new restore_decode_content('studynote_prompts', ['prompttext'], 'studynote_prompt'),
            new restore_decode_content('studynote_entries', ['content'], 'studynote_entry'),
        ];
    }

    /**
     * Rules for links to the activity.
     *
     * @return restore_decode_rule[]
     */
    public static function define_decode_rules() {
        return [
            new restore_decode_rule('STUDYNOTEVIEWBYID', '/mod/studynote/view.php?id=$1', 'course_module'),
            new restore_decode_rule('STUDYNOTEINDEX', '/mod/studynote/index.php?id=$1', 'course'),
        ];
    }

    /**
     * Rules for old logs. There are none.
     *
     * @return restore_log_rule[]
     */
    public static function define_restore_log_rules() {
        return [];
    }
}
