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
 * Writes a study notebook into a backup.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_studynote_activity_structure_step extends backup_activity_structure_step {
    /**
     * Structure of the file.
     *
     * @return \backup_nested_element
     */
    protected function define_structure() {
        $studynote = new backup_nested_element('studynote', ['id'], [
            'name', 'intro', 'introformat', 'grade', 'completionnotes', 'completionshared', 'timemodified',
        ]);
        $prompts = new backup_nested_element('prompts');
        $prompt = new backup_nested_element('prompt', ['id'], ['cmid', 'prompttext', 'promptformat', 'timemodified']);
        $entries = new backup_nested_element('entries');
        $entry = new backup_nested_element('entry', ['id'], [
            'userid', 'cmid', 'chapterid', 'sectionnum', 'title', 'content', 'contentformat', 'quotedtext', 'mediatimestamp',
            'isshared', 'isflashcard', 'cardbox', 'carddue', 'timecreated', 'timemodified',
        ]);
        $feedbacks = new backup_nested_element('feedbacks');
        $feedback = new backup_nested_element('feedback', ['id'], [
            'graderid', 'commenttext', 'commentformat', 'timecreated', 'timemodified',
        ]);
        $grades = new backup_nested_element('grades');
        $grade = new backup_nested_element('grade', ['id'], ['userid', 'graderid', 'grade', 'timemodified']);

        $studynote->add_child($prompts);
        $prompts->add_child($prompt);
        $studynote->add_child($entries);
        $entries->add_child($entry);
        $entry->add_child($feedbacks);
        $feedbacks->add_child($feedback);
        $studynote->add_child($grades);
        $grades->add_child($grade);

        $studynote->set_source_table('studynote', ['id' => backup::VAR_ACTIVITYID]);
        $prompt->set_source_table('studynote_prompts', ['studynoteid' => backup::VAR_PARENTID], 'id ASC');
        if ($this->get_setting_value('userinfo')) {
            $entry->set_source_table('studynote_entries', ['studynoteid' => backup::VAR_PARENTID], 'id ASC');
            $feedback->set_source_table('studynote_feedback', ['entryid' => backup::VAR_PARENTID], 'id ASC');
            $grade->set_source_table('studynote_grades', ['studynoteid' => backup::VAR_PARENTID], 'id ASC');
        }

        $studynote->annotate_ids('scale', 'grade');
        $entry->annotate_ids('user', 'userid');
        $feedback->annotate_ids('user', 'graderid');
        $grade->annotate_ids('user', 'userid');
        $grade->annotate_ids('user', 'graderid');
        $studynote->annotate_files('mod_studynote', 'intro', null);
        return $this->prepare_activity_structure($studynote);
    }
}
