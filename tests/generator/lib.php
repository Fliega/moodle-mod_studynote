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
 * Test data for the study notebook.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_studynote_generator extends testing_module_generator {
    /**
     * Creates an activity.
     *
     * @param array|\stdClass|null $record
     * @param array|null $options
     * @return \stdClass
     */
    public function create_instance($record = null, ?array $options = null) {
        $record = (array) $record + ['grade' => 100, 'completionnotes' => 0, 'completionshared' => 0];
        return parent::create_instance($record, $options);
    }

    /**
     * Stores a note without events.
     *
     * @param array $record studynoteid and userid; cmid, content and other columns are optional
     * @return \stdClass
     */
    public function create_note(array $record): \stdClass {
        global $DB;
        $time = \core\di::get(\core\clock::class)->time();
        $record += [
            'cmid' => 0,
            'title' => 'Activity',
            'content' => '<p>Text of a note</p>',
            'contentformat' => FORMAT_HTML,
            'timecreated' => $time,
            'timemodified' => $time,
        ];
        $id = $DB->insert_record('studynote_entries', $record);
        if (($record['feedback'] ?? '') !== '') {
            $DB->insert_record('studynote_feedback', [
                'entryid' => $id,
                'graderid' => $record['graderid'] ?? get_admin()->id,
                'commenttext' => $record['feedback'],
                'commentformat' => FORMAT_PLAIN,
                'timecreated' => $time,
                'timemodified' => $time,
            ]);
        }
        return $DB->get_record('studynote_entries', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Stores a prompt.
     *
     * @param array $record studynoteid, cmid and prompttext
     */
    public function create_prompt(array $record): void {
        global $DB;
        $DB->insert_record('studynote_prompts', $record + ['promptformat' => FORMAT_HTML, 'timemodified' => time()]);
    }
}
