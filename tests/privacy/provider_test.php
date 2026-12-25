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

namespace mod_studynote\privacy;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_studynote\local\grading;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/studynote/tests/studynote_testcase.php');

/**
 * Tests for the privacy provider.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_studynote\privacy\provider
 */
final class provider_test extends \mod_studynote\studynote_testcase {
    /** @var \stdClass A second learner */
    private \stdClass $other;

    /** @var \context Context of the notebook */
    private \context $context;

    /**
     * Two learners with notes, feedback and grades.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->context = \context_module::instance($this->activity->cmid);
        $given = ['isshared' => 1, 'graderid' => $this->teacher->id];
        $this->note($this->learner, $given + ['content' => 'mine', 'feedback' => 'for me']);
        $this->note($this->other, $given + ['content' => 'theirs', 'feedback' => 'for them']);
        $this->setUser($this->teacher);
        grading::save_grade($this->notebook(), (int) $this->learner->id, 70.0);
        grading::save_grade($this->notebook(), (int) $this->other->id, 80.0);
        $this->setAdminUser();
    }

    /**
     * People are found in every role.
     */
    public function test_find(): void {
        foreach ([$this->learner, $this->other, $this->teacher] as $user) {
            $ids = provider::get_contexts_for_userid((int) $user->id)->get_contextids();
            $this->assertEquals([$this->context->id], $ids);
        }
        $stranger = $this->getDataGenerator()->create_user();
        $this->assertCount(0, provider::get_contexts_for_userid((int) $stranger->id));
        $userlist = new userlist($this->context, 'mod_studynote');
        provider::get_users_in_context($userlist);
        $expected = [$this->learner->id, $this->other->id, $this->teacher->id];
        $this->assertEqualsCanonicalizing($expected, $userlist->get_userids());
    }

    /**
     * Learners get their notes, teachers the feedback they gave.
     */
    public function test_export(): void {
        $export = function (\stdClass $user): string {
            writer::reset();
            provider::export_user_data(new approved_contextlist($user, 'mod_studynote', [$this->context->id]));
            return json_encode(writer::with_context($this->context)->get_data([]));
        };
        $data = $export($this->learner);
        $this->assertStringContainsString('mine', $data);
        $this->assertStringContainsString('for me', $data);
        $this->assertStringContainsString('70.0', $data);
        $this->assertStringNotContainsString('them', $data);
        $data = $export($this->teacher);
        $this->assertStringContainsString('for me', $data);
        $this->assertStringContainsString('for them', $data);
        $this->assertStringNotContainsString('mine', $data);

        set_user_preference(\mod_studynote\output\drawer::PREFERENCE, 1, $this->learner);
        provider::export_user_preferences((int) $this->learner->id);
        $preferences = writer::with_context(\context_system::instance())->get_user_preferences('mod_studynote');
        $this->assertObjectHasProperty(\mod_studynote\output\drawer::PREFERENCE, $preferences);
    }

    /**
     * Deleting a learner leaves the others alone, deleting a teacher leaves the feedback.
     */
    public function test_delete(): void {
        global $DB;
        provider::delete_data_for_user(new approved_contextlist($this->learner, 'mod_studynote', [$this->context->id]));
        $this->assertSame(['theirs'], $DB->get_fieldset_select('studynote_entries', 'content', ''));
        $this->assertSame(['for them'], $DB->get_fieldset_select('studynote_feedback', 'commenttext', ''));
        $this->assertSame(1, $DB->count_records('studynote_grades'));

        provider::delete_data_for_users(new approved_userlist($this->context, 'mod_studynote', [$this->teacher->id]));
        $this->assertSame(1, $DB->count_records('studynote_feedback', ['graderid' => 0]));
        $this->assertSame(1, $DB->count_records('studynote_grades', ['graderid' => 0]));

        provider::delete_data_for_all_users_in_context($this->context);
        foreach (['studynote_entries', 'studynote_feedback', 'studynote_grades'] as $table) {
            $this->assertSame(0, $DB->count_records($table));
        }
        $this->assertSame(1, $DB->count_records('studynote'));
    }

    /**
     * Every described text exists.
     */
    public function test_metadata(): void {
        $collection = provider::get_metadata(new \core_privacy\local\metadata\collection('mod_studynote'));
        $this->assertCount(6, $collection->get_collection());
        foreach ($collection->get_collection() as $item) {
            foreach (array_merge([$item->get_summary()], array_values($item->get_privacy_fields() ?? [])) as $string) {
                $this->assertTrue(get_string_manager()->string_exists($string, 'mod_studynote'), $string);
            }
        }
    }
}
