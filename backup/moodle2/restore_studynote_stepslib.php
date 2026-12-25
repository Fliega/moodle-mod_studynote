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

use mod_studynote\local\instance_cache;

/**
 * Reads a study notebook from a backup.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_studynote_activity_structure_step extends restore_activity_structure_step {
    /** @var int[] Course modules of the backup by id of the new prompt */
    private array $promptcms = [];

    /** @var array Course module and chapter of the backup by id of the new note */
    private array $entrycms = [];

    /** @var int New id of the note that is being read, 0 if its author is not restored */
    private int $entryid = 0;

    /**
     * Structure of the file.
     *
     * @return restore_path_element[]
     */
    protected function define_structure() {
        $paths = [
            new restore_path_element('studynote', '/activity/studynote'),
            new restore_path_element('studynote_prompt', '/activity/studynote/prompts/prompt'),
        ];
        if ($this->get_setting_value('userinfo')) {
            $paths[] = new restore_path_element('studynote_entry', '/activity/studynote/entries/entry');
            $paths[] = new restore_path_element('studynote_feedback', '/activity/studynote/entries/entry/feedbacks/feedback');
            $paths[] = new restore_path_element('studynote_grade', '/activity/studynote/grades/grade');
        }
        return $this->prepare_activity_structure($paths);
    }

    /**
     * Restores the activity.
     *
     * @param array $data
     */
    protected function process_studynote($data) {
        global $DB;
        $data = (object) $data;
        $data->course = $this->get_courseid();
        $data->grade = (int) $data->grade;
        if ($data->grade < 0) {
            $data->grade = -(int) $this->get_mappingid('scale', abs($data->grade));
        }
        foreach (['completionnotes', 'completionshared'] as $field) {
            $data->$field = max(0, (int) $data->$field);
        }
        $this->apply_activity_instance($DB->insert_record('studynote', $data));
    }

    /**
     * Restores a prompt. Its activity may not exist yet, see after_restore().
     *
     * @param array $data
     */
    protected function process_studynote_prompt($data) {
        global $DB;
        $data = (object) $data;
        $oldid = $data->id;
        $oldcmid = (int) $data->cmid;
        $data->studynoteid = $this->get_new_parentid('studynote');
        // The index allows each activity once, and a negative number can never be a real one.
        $data->cmid = -$oldcmid;
        $newid = $DB->insert_record('studynote_prompts', $data);
        $this->promptcms[$newid] = $oldcmid;
        $this->set_mapping('studynote_prompt', $oldid, $newid);
    }

    /**
     * Restores a note.
     *
     * @param array $data
     */
    protected function process_studynote_entry($data) {
        global $DB;
        $data = (object) $data;
        $oldid = $data->id;
        $userid = (int) $this->get_mappingid('user', $data->userid);
        $this->entryid = 0;
        if (!$userid) {
            return;
        }
        $place = ['cmid' => (int) $data->cmid, 'chapterid' => (int) $data->chapterid];
        $data->studynoteid = $this->get_new_parentid('studynote');
        $data->userid = $userid;
        $data->cmid = 0;
        $data->chapterid = 0;
        // Notes are shown to teachers, and a backup file can come from anywhere.
        $data->content = clean_text((string) $data->content, (int) $data->contentformat);
        $data->isshared = empty($data->isshared) ? 0 : 1;
        $data->isflashcard = empty($data->isflashcard) ? 0 : 1;
        $data->cardbox = max(0, min(count(\mod_studynote\local\notes::INTERVALS) - 1, (int) $data->cardbox));
        $newid = $DB->insert_record('studynote_entries', $data);
        $this->entrycms[$newid] = $place;
        $this->entryid = $newid;
        $this->set_mapping('studynote_entry', $oldid, $newid);
    }

    /**
     * Restores the comment on a note.
     *
     * @param array $data
     */
    protected function process_studynote_feedback($data) {
        global $DB;
        $data = (object) $data;
        $data->entryid = $this->entryid;
        if (!$data->entryid || $DB->record_exists('studynote_feedback', ['entryid' => $data->entryid])) {
            return;
        }
        $data->graderid = (int) $this->get_mappingid('user', $data->graderid);
        $data->commentformat = FORMAT_PLAIN;
        $DB->insert_record('studynote_feedback', $data);
    }

    /**
     * Restores a grade.
     *
     * @param array $data
     */
    protected function process_studynote_grade($data) {
        global $DB;
        $data = (object) $data;
        $data->studynoteid = $this->get_new_parentid('studynote');
        $data->userid = (int) $this->get_mappingid('user', $data->userid);
        $data->graderid = (int) $this->get_mappingid('user', $data->graderid);
        if ($data->userid) {
            $DB->insert_record('studynote_grades', $data);
        }
    }

    /**
     * Files of the description.
     */
    protected function after_execute() {
        $this->add_related_files('mod_studynote', 'intro', null);
        instance_cache::purge((int) $this->get_courseid());
    }

    /**
     * Connects prompts and notes to the restored activities. Only now all of them exist.
     */
    protected function after_restore() {
        global $DB;
        foreach ($this->promptcms as $id => $oldcmid) {
            $cmid = $this->new_cmid($oldcmid);
            if ($cmid) {
                $DB->set_field('studynote_prompts', 'cmid', $cmid, ['id' => $id]);
            } else {
                $DB->delete_records('studynote_prompts', ['id' => $id]);
            }
        }
        foreach ($this->entrycms as $id => $place) {
            $cmid = $this->new_cmid($place['cmid']);
            if (!$cmid) {
                continue;
            }
            $chapterid = $place['chapterid'] ? (int) $this->get_mappingid('book_chapter', $place['chapterid']) : 0;
            $DB->update_record('studynote_entries', (object) ['id' => $id, 'cmid' => $cmid, 'chapterid' => $chapterid]);
        }
        instance_cache::purge((int) $this->get_courseid());
    }

    /**
     * Course module in the new course. Without a mapping the old one counts only if it is in the same course, which is
     * the case when a single activity is duplicated.
     *
     * @param int $oldcmid
     * @return int 0 if there is none
     */
    private function new_cmid(int $oldcmid): int {
        global $DB;
        $cmid = (int) $this->get_mappingid('course_module', $oldcmid);
        if ($cmid || !$oldcmid || !$this->task->is_samesite()) {
            return $cmid;
        }
        return $DB->record_exists('course_modules', ['id' => $oldcmid, 'course' => $this->get_courseid()]) ? $oldcmid : 0;
    }
}
