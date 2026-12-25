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

namespace mod_studynote\local;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/studynote/tests/studynote_testcase.php');
require_once($CFG->libdir . '/gradelib.php');

/**
 * Tests for reviewing and grading.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_studynote\local\grading
 * @covers     \mod_studynote\output\review_page
 */
final class grading_test extends \mod_studynote\studynote_testcase {
    /**
     * Notes in the review queue.
     *
     * @param array $filter
     * @return string[] Texts
     */
    private function queue(array $filter = []): array {
        $filter = (object) ($filter + ['userid' => 0, 'section' => null, 'status' => 'all']);
        [$entries, $total] = grading::queue($this->notebook(), $filter, 0, 50);
        $this->assertCount($total, $entries);
        $texts = array_column($entries, 'content');
        sort($texts);
        return $texts;
    }

    /**
     * Private drafts never appear.
     */
    public function test_queue(): void {
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->note($this->learner, ['content' => 'private']);
        $this->note($this->learner, ['content' => 'waiting', 'isshared' => 1]);
        $this->note($other, ['content' => 'done', 'isshared' => 1, 'feedback' => 'Good']);
        $this->note($other, ['content' => 'course', 'isshared' => 1, 'cmid' => 0]);
        $this->setUser($this->teacher);
        $this->assertSame(['course', 'done', 'waiting'], $this->queue());
        $this->assertSame(['course', 'waiting'], $this->queue(['status' => 'waiting']));
        $this->assertSame(['done'], $this->queue(['status' => 'done']));
        $this->assertSame(['done', 'waiting'], $this->queue(['section' => 1]));
        $this->assertSame(['course'], $this->queue(['section' => -1]));
        $this->assertSame([], $this->queue(['section' => 99]));
        $this->assertSame(['waiting'], $this->queue(['userid' => $this->learner->id]));
        $this->assertSame(1, grading::count_waiting($this->notebook(), (int) $this->page->cmid));

        // Somebody who has left the course is no longer there.
        $enrol = array_values(enrol_get_instances($this->course->id, true))[0];
        enrol_get_plugin('manual')->update_user_enrol($enrol, $other->id, ENROL_USER_SUSPENDED);
        $this->assertSame(['waiting'], $this->queue());
    }

    /**
     * The page of the teacher holds nothing of a private draft, and shows names as text.
     */
    public function test_page(): void {
        global $DB, $PAGE;
        $user = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        // Names from other systems are not always clean.
        $DB->set_field('user', 'firstname', '<b>Eve</b>', ['id' => $user->id]);
        $this->note($user, ['content' => 'secretdraft', 'quotedtext' => 'secretquote']);
        $this->note($user, ['content' => '<p>open</p>', 'quotedtext' => '<i>n<30</i>', 'isshared' => 1]);
        $this->setUser($this->teacher);
        $PAGE->set_url('/mod/studynote/view.php', ['id' => $this->activity->cmid]);
        $output = $PAGE->get_renderer('core');
        $page = new \mod_studynote\output\review_page($this->notebook(), 0, 0, 'all', 'all');
        $html = $output->render_from_template('mod_studynote/grading_hub', $page->export_for_template($output));
        $this->assertStringNotContainsString('secret', $html);
        $this->assertStringContainsString('<p>open</p>', $html);
        $this->assertStringContainsString('&lt;i&gt;n&lt;30&lt;/i&gt;', $html);
        $this->assertStringNotContainsString('<b>Eve</b>', $html);
    }

    /**
     * With separate groups teachers see the members of their groups, and without a group nobody.
     */
    public function test_groups(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $this->activity->cmid]);
        rebuild_course_cache((int) $this->course->id, true);
        $names = ['one', 'two', 'none'];
        $people = [];
        foreach ($names as $name) {
            $people[$name] = $generator->create_and_enrol($this->course, 'student');
            $notes[$name] = $this->note($people[$name], ['content' => $name, 'isshared' => 1]);
            if ($name !== 'none') {
                $groups[$name] = $generator->create_group(['courseid' => $this->course->id]);
                groups_add_member($groups[$name], $people[$name]);
            }
        }
        $tutor = $generator->create_and_enrol($this->course, 'teacher');
        $lonely = $generator->create_and_enrol($this->course, 'teacher');
        groups_add_member($groups['one'], $tutor);

        $this->setUser($this->teacher);
        $this->assertSame(['none', 'one', 'two'], $this->queue());
        $this->assertCount(3, grading::learners($this->notebook()));

        $this->setUser($lonely);
        $this->assertSame([], $this->queue());
        $this->assertSame(0, grading::count_waiting($this->notebook(), (int) $this->page->cmid));

        $this->setUser($tutor);
        $this->assertSame(['one'], $this->queue());
        $this->assertSame([], $this->queue(['userid' => $people['two']->id]));
        $this->assertSame([(int) $people['one']->id], array_keys(grading::learners($this->notebook())));
        $this->assertSame(1, grading::count_waiting($this->notebook(), (int) $this->page->cmid));
        grading::save_feedback($this->notebook(), (int) $notes['one']->id, 'Good');
        foreach (['two', 'none'] as $name) {
            $this->assertFalse(grading::can_review($this->notebook(), (int) $people[$name]->id));
            foreach (['feedback', 'grade'] as $what) {
                try {
                    if ($what === 'grade') {
                        grading::save_grade($this->notebook(), (int) $people[$name]->id, 50.0);
                    } else {
                        grading::save_feedback($this->notebook(), (int) $notes[$name]->id, 'Good');
                    }
                    $this->fail("{$what} for {$name} was allowed");
                } catch (\moodle_exception $e) {
                    $this->assertSame('error:notreviewable', $e->errorcode);
                }
            }
        }
        $this->assertSame(1, $DB->count_records('studynote_feedback'));
        $this->assertSame(0, $DB->count_records('studynote_grades'));
    }

    /**
     * There is one comment for each note. An empty one deletes it.
     */
    public function test_feedback(): void {
        global $DB;
        $note = $this->note($this->learner, ['isshared' => 1]);
        $private = $this->note($this->learner);
        $this->setUser($this->teacher);
        $sink = $this->redirectEvents();
        grading::save_feedback($this->notebook(), (int) $note->id, 'First');
        grading::save_feedback($this->notebook(), (int) $note->id, ' if n<30 <b>good</b> ');
        $this->assertCount(2, $sink->get_events());
        $this->assertSame(1, $DB->count_records('studynote_feedback'));

        $this->setUser($this->learner);
        $entry = notes::get($this->notebook(), (int) $note->id);
        $this->assertSame('if n<30 <b>good</b>', $entry->commenttext);
        $shown = presenter::note($this->notebook(), $entry)['feedback'];
        $this->assertStringContainsString('if n&lt;30 &lt;b&gt;good', $shown);

        $this->setUser($this->teacher);
        grading::save_feedback($this->notebook(), (int) $note->id, '');
        $this->assertSame(0, $DB->count_records('studynote_feedback'));
        $this->expectException(\dml_missing_record_exception::class);
        grading::save_feedback($this->notebook(), (int) $private->id, 'I read this');
    }

    /**
     * Grades reach the gradebook and can be taken back.
     */
    public function test_grade(): void {
        $this->setUser($this->teacher);
        $grade = function (): ?string {
            $grades = grade_get_grades($this->course->id, 'mod', 'studynote', $this->activity->id, $this->learner->id);
            return $grades->items[0]->grades[$this->learner->id]->grade;
        };
        grading::save_grade($this->notebook(), (int) $this->learner->id, 85.5);
        $this->assertEquals(85.5, $grade());
        $this->assertEquals([$this->learner->id => 85.5], grading::grades($this->notebook(), [(int) $this->learner->id]));
        grading::save_grade($this->notebook(), (int) $this->learner->id, null);
        $this->assertNull($grade());
        foreach ([-1.0, 100.5] as $wrong) {
            try {
                grading::save_grade($this->notebook(), (int) $this->learner->id, $wrong);
                $this->fail('A wrong grade was stored');
            } catch (\moodle_exception $e) {
                $this->assertSame('error:invalidgrade', $e->errorcode);
            }
        }
    }

    /**
     * Grades on a scale, and no grades at all.
     */
    public function test_grade_type(): void {
        global $DB;
        $scale = $this->getDataGenerator()->create_scale(['scale' => 'Weak, Good, Strong']);
        $DB->set_field('studynote', 'grade', -$scale->id, ['id' => $this->activity->id]);
        $this->setUser($this->teacher);
        grading::save_grade($this->notebook(), (int) $this->learner->id, 2.0);
        foreach ([0.0, 1.5, 4.0] as $wrong) {
            try {
                grading::save_grade($this->notebook(), (int) $this->learner->id, $wrong);
                $this->fail('A wrong grade was stored');
            } catch (\moodle_exception $e) {
                $this->assertSame('error:invalidgrade', $e->errorcode);
            }
        }
        $DB->set_field('studynote', 'grade', 0, ['id' => $this->activity->id]);
        $this->expectExceptionMessage(get_string('error:nograding', 'mod_studynote'));
        grading::save_grade($this->notebook(), (int) $this->learner->id, 1.0);
    }

    /**
     * Learners see their grade on their page unless it is hidden in the gradebook.
     */
    public function test_own_grade(): void {
        global $PAGE;
        $this->setUser($this->teacher);
        grading::save_grade($this->notebook(), (int) $this->learner->id, 85.0);
        $this->setUser($this->learner);
        $PAGE->set_url('/mod/studynote/view.php', ['id' => $this->activity->cmid]);
        $output = $PAGE->get_renderer('core');
        $shown = fn() => (new \mod_studynote\output\notebook_page($this->notebook(), 0))->export_for_template($output)['grade'];
        $this->assertStringContainsString('85', $shown());
        $item = \grade_item::fetch(['itemmodule' => 'studynote', 'iteminstance' => $this->activity->id]);
        $item->set_hidden(1);
        $this->assertSame('', $shown());
    }
}
