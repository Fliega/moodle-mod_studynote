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

namespace mod_studynote\hook;

use mod_studynote\local\instance_cache;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/studynote/tests/studynote_testcase.php');

/**
 * Tests for the drawer on the pages of a course.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_studynote\hook\output_callbacks
 * @covers     \mod_studynote\local\instance_cache
 * @covers     \mod_studynote\observer
 * @covers     \mod_studynote\output\drawer
 */
final class drawer_test extends \mod_studynote\studynote_testcase {
    /**
     * What the hook adds to a page.
     *
     * @param int $cmid 0 for the page of the course
     * @param string $layout
     * @param string $type
     * @param \stdClass|null $course
     * @return string
     */
    private function footer(int $cmid = 0, string $layout = 'incourse', string $type = 'x', ?\stdClass $course = null): string {
        global $PAGE;
        $PAGE = new \moodle_page();
        if ($cmid) {
            $PAGE->set_cm(get_fast_modinfo($this->course)->get_cm($cmid));
        } else {
            $PAGE->set_course($course ?? $this->course);
        }
        $PAGE->set_url('/course/view.php', ['id' => $this->course->id]);
        $PAGE->set_pagelayout($layout);
        $PAGE->set_pagetype($type);
        $hook = new \core\hook\output\before_footer_html_generation($PAGE->get_renderer('core'));
        output_callbacks::before_footer($hook);
        return $hook->get_output();
    }

    /**
     * Learners get an editor, teachers a panel.
     */
    public function test_roles(): void {
        $this->note($this->learner, ['isshared' => 1]);
        $this->setUser($this->learner);
        $html = $this->footer((int) $this->page->cmid);
        $this->assertStringContainsString('mod_studynote-composer', $html);
        $this->assertStringContainsString('data-source="Raft &amp; Paxos"', $html);
        $this->assertStringContainsString('data-canquote="1"', $html);
        $this->assertStringNotContainsString('mod_studynote-airesult', $html);
        $this->assertStringContainsString('data-canquote=""', $this->footer());

        $this->setUser($this->teacher);
        $html = $this->footer((int) $this->page->cmid);
        $this->assertStringNotContainsString('mod_studynote-composer', $html);
        $this->assertStringContainsString(get_string('waitinghere', 'mod_studynote', 1), $html);
        $this->assertStringContainsString('prompts.php', $html);
    }

    /**
     * Pages without a drawer.
     */
    public function test_excluded(): void {
        $this->setUser($this->learner);
        $this->assertNotSame('', $this->footer());
        $this->assertSame('', $this->footer(0, 'embedded'));
        $this->assertSame('', $this->footer(0, 'secure'));
        $this->assertSame('', $this->footer(0, 'incourse', 'mod-quiz-attempt'));
        set_config('showinquiz', 1, 'mod_studynote');
        $this->assertNotSame('', $this->footer(0, 'incourse', 'mod-quiz-attempt'));
        $this->assertSame('', $this->footer(0, 'standard', 'site-index', get_site()));
        $this->assertSame('', $this->footer(0, 'incourse', 'x', $this->getDataGenerator()->create_course()));
        $this->setGuestUser();
        $this->assertSame('', $this->footer());
        $this->setUser(null);
        $this->assertSame('', $this->footer());
    }

    /**
     * Courses without a notebook cost no query.
     */
    public function test_no_queries(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $this->setUser($this->learner);
        $this->assertSame([], instance_cache::get((int) $course->id));
        \cache_helper::purge_all();
        instance_cache::get((int) $course->id);
        $before = $DB->perf_get_reads();
        for ($i = 0; $i < 5; $i++) {
            $this->assertNull(instance_cache::resolve($course));
        }
        $this->assertSame(0, $DB->perf_get_reads() - $before);
    }

    /**
     * The cache follows changes of the course.
     */
    public function test_cache(): void {
        $courseid = (int) $this->course->id;
        $this->assertSame([(int) $this->activity->cmid], instance_cache::get($courseid));
        $second = $this->getDataGenerator()->create_module('studynote', ['course' => $courseid]);
        $this->assertSame([(int) $this->activity->cmid, (int) $second->cmid], instance_cache::get($courseid));
        set_coursemodule_visible($this->activity->cmid, 0);
        \core\event\course_module_updated::create_from_cm(get_coursemodule_from_id('', $this->activity->cmid))->trigger();
        $this->assertSame([(int) $second->cmid], instance_cache::get($courseid));
        $this->delete_activity((int) $second->cmid);
        $this->assertSame([], instance_cache::get($courseid));
    }

    /**
     * A notebook that the learner cannot open is skipped.
     */
    public function test_restricted(): void {
        global $DB;
        $second = $this->getDataGenerator()->create_module('studynote', ['course' => $this->course->id]);
        $json = json_encode(\core_availability\tree::get_root_json([
            \availability_date\condition::get_json(\availability_date\condition::DIRECTION_FROM, time() + DAYSECS),
        ]));
        $DB->set_field('course_modules', 'availability', $json, ['id' => $this->activity->cmid]);
        rebuild_course_cache((int) $this->course->id, true);
        $this->setUser($this->learner);
        $this->assertSame((int) $second->cmid, (int) instance_cache::resolve($this->course)->id);
        $this->setUser($this->teacher);
        $this->assertSame((int) $this->activity->cmid, (int) instance_cache::resolve($this->course)->id);
    }

    /**
     * Prompts go with their activity, notes stay.
     */
    public function test_deleted_activity(): void {
        global $DB;
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_studynote');
        $generator->create_prompt(['studynoteid' => $this->activity->id, 'cmid' => $this->page->cmid, 'prompttext' => 'Why?']);
        $this->note($this->learner);
        $this->delete_activity((int) $this->page->cmid);
        $this->assertSame(0, $DB->count_records('studynote_prompts'));
        $this->assertSame(1, $DB->count_records('studynote_entries'));
    }
}
