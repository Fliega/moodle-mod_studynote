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

namespace mod_studynote\backup;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/studynote/tests/studynote_testcase.php');
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

/**
 * Tests for backup, restore and duplicates.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \backup_studynote_activity_structure_step
 * @covers     \backup_studynote_activity_task
 * @covers     \restore_studynote_activity_structure_step
 * @covers     \restore_studynote_activity_task
 */
final class restore_test extends \mod_studynote\studynote_testcase {
    /**
     * Copies the course.
     *
     * @param bool $users
     * @return int Id of the copy
     */
    private function copy_course(bool $users): int {
        global $CFG, $USER;
        $CFG->backup_file_logger_level = \backup::LOG_NONE;
        $mode = $users ? \backup::MODE_GENERAL : \backup::MODE_IMPORT;
        $backup = new \backup_controller(
            \backup::TYPE_1COURSE,
            $this->course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            $mode,
            $USER->id,
        );
        $backup->execute_plan();
        $id = $backup->get_backupid();
        $results = $backup->get_results();
        $backup->destroy();
        if ($users) {
            $packer = get_file_packer('application/vnd.moodle.backup');
            $results['backup_destination']->extract_to_pathname($packer, make_backup_temp_directory($id));
        }
        $category = $this->getDataGenerator()->create_category();
        $courseid = \restore_dbops::create_new_course('Copy', 'COPY', $category->id);
        $target = \backup::TARGET_NEW_COURSE;
        $restore = new \restore_controller($id, $courseid, \backup::INTERACTIVE_NO, $mode, $USER->id, $target);
        $this->assertTrue($restore->execute_precheck());
        $restore->execute_plan();
        $restore->destroy();
        return $courseid;
    }

    /**
     * Notes, feedback, grades and prompts belong to the new activities.
     */
    public function test_course(): void {
        global $DB;
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $book = $generator->create_module('book', ['course' => $this->course->id]);
        $chapter = $generator->get_plugin_generator('mod_book')->create_chapter(['bookid' => $book->id, 'title' => 'One']);
        $plugin = $generator->get_plugin_generator('mod_studynote');
        $plugin->create_prompt(['studynoteid' => $this->activity->id, 'cmid' => $this->page->cmid, 'prompttext' => 'Why?']);
        $url = new \moodle_url('/mod/page/view.php', ['id' => $this->page->cmid], 'studynote-t=9');
        $this->note($this->learner, [
            'content' => '<p>first <a href="' . $url->out() . '">x</a></p>',
            'isshared' => 1,
            'feedback' => 'Good',
            'graderid' => $this->teacher->id,
            'quotedtext' => 'quote',
            'mediatimestamp' => 9,
            'cardbox' => 3,
        ]);
        $this->note($this->learner, ['content' => 'second', 'cmid' => $book->cmid, 'chapterid' => $chapter->id]);
        $this->note($this->learner, ['content' => 'third', 'cmid' => 0]);
        \mod_studynote\local\grading::save_grade($this->notebook(), (int) $this->learner->id, 60.0);

        $courseid = $this->copy_course(true);
        $modinfo = get_fast_modinfo($courseid);
        $cmid = fn(string $name) => (int) array_values($modinfo->get_instances_of($name))[0]->id;
        $new = $DB->get_record('studynote', ['course' => $courseid], '*', MUST_EXIST);
        $entries = $DB->get_records('studynote_entries', ['studynoteid' => $new->id], 'id');
        $this->assertCount(3, $entries);
        [$first, $second, $third] = array_values($entries);
        $this->assertSame($cmid('page'), (int) $first->cmid);
        $this->assertStringContainsString("/mod/page/view.php?id={$cmid('page')}#studynote-t=9", $first->content);
        $this->assertSame([1, 9, 3], [(int) $first->isshared, (int) $first->mediatimestamp, (int) $first->cardbox]);
        $this->assertSame((int) $this->learner->id, (int) $first->userid);
        $feedback = $DB->get_record('studynote_feedback', ['entryid' => $first->id], '*', MUST_EXIST);
        $this->assertSame(['Good', (int) $this->teacher->id], [$feedback->commenttext, (int) $feedback->graderid]);
        $this->assertSame($cmid('book'), (int) $second->cmid);
        $newbook = $DB->get_field('course_modules', 'instance', ['id' => $second->cmid]);
        $this->assertTrue($DB->record_exists('book_chapters', ['id' => $second->chapterid, 'bookid' => $newbook]));
        $this->assertSame(0, (int) $third->cmid);
        $prompt = $DB->get_record('studynote_prompts', ['studynoteid' => $new->id], '*', MUST_EXIST);
        $this->assertSame($cmid('page'), (int) $prompt->cmid);
        $this->assertEquals(60, $DB->get_field('studynote_grades', 'grade', ['studynoteid' => $new->id]));
        $this->assertSame([$cmid('studynote')], \mod_studynote\local\instance_cache::get($courseid));
    }

    /**
     * An import takes prompts along, never notes.
     */
    public function test_import(): void {
        global $DB;
        $this->setAdminUser();
        $plugin = $this->getDataGenerator()->get_plugin_generator('mod_studynote');
        $plugin->create_prompt(['studynoteid' => $this->activity->id, 'cmid' => $this->page->cmid, 'prompttext' => 'Why?']);
        $this->note($this->learner, ['isshared' => 1]);
        $courseid = $this->copy_course(false);
        $new = $DB->get_record('studynote', ['course' => $courseid], '*', MUST_EXIST);
        $this->assertSame(1, $DB->count_records('studynote_prompts', ['studynoteid' => $new->id]));
        $this->assertSame(0, $DB->count_records('studynote_entries', ['studynoteid' => $new->id]));
    }

    /**
     * A duplicate in the same course keeps the prompts.
     */
    public function test_duplicate(): void {
        global $DB;
        $this->setAdminUser();
        $plugin = $this->getDataGenerator()->get_plugin_generator('mod_studynote');
        $plugin->create_prompt(['studynoteid' => $this->activity->id, 'cmid' => $this->page->cmid, 'prompttext' => 'Why?']);
        $cm = get_fast_modinfo($this->course)->get_cm($this->activity->cmid);
        if (method_exists(\core_courseformat\local\cmactions::class, 'duplicate')) {
            $copy = \core_courseformat\formatactions::cm($this->course)->duplicate((int) $cm->id);
        } else {
            $copy = duplicate_module($this->course, $cm);
        }
        $prompt = $DB->get_record('studynote_prompts', ['studynoteid' => $copy->instance], '*', MUST_EXIST);
        $this->assertSame((int) $this->page->cmid, (int) $prompt->cmid);
    }
}
