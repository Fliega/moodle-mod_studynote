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

declare(strict_types=1);

namespace mod_studynote\output;

use core\output\paging_bar;
use core\output\renderable;
use core\output\renderer_base;
use core\output\templatable;
use mod_studynote\ai\assistant;
use mod_studynote\local\grading;
use mod_studynote\local\notebook;
use mod_studynote\local\presenter;

/**
 * Review queue of teachers: shared notes by learner, with comments and grades.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class review_page implements renderable, templatable {
    /** @var int Notes on one page */
    private const PERPAGE = 20;

    /** @var \stdClass Filter for the queue */
    private readonly \stdClass $filter;

    /**
     * Constructor.
     *
     * @param notebook $notebook
     * @param int $page
     * @param int $userid
     * @param string $section Number of a section, "all" or "course"
     * @param string $status waiting, done or all
     */
    public function __construct(
        /** @var notebook Notebook */
        private readonly notebook $notebook,
        /** @var int Number of the page */
        private readonly int $page,
        int $userid,
        string $section,
        string $status,
    ) {
        $this->filter = (object) [
            'userid' => $userid,
            'section' => match (true) {
                $section === 'course' => -1,
                ctype_digit($section) => (int) $section,
                default => null,
            },
            'status' => in_array($status, ['all', 'done'], true) ? $status : 'waiting',
        ];
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        [$entries, $total] = grading::queue($this->notebook, $this->filter, max(0, $this->page), self::PERPAGE);
        $section = $this->filter->section;
        $params = [
            'id' => $this->notebook->cm->id,
            'user' => $this->filter->userid,
            'section' => $section === null ? 'all' : ($section < 0 ? 'course' : $section),
            'status' => $this->filter->status,
        ];
        $url = new \moodle_url('/mod/studynote/view.php', $params);
        return [
            'studynoteid' => $this->notebook->id,
            'userid' => (int) $GLOBALS['USER']->id,
            'cmid' => $this->notebook->cm->id,
            'actionurl' => (new \moodle_url('/mod/studynote/view.php'))->out(false),
            'learners' => $this->options(grading::learners($this->notebook), $this->filter->userid),
            'sections' => $this->options($this->sections(), (string) $params['section']),
            'statuses' => $this->options([
                'waiting' => get_string('statuswaiting', 'mod_studynote'),
                'done' => get_string('statusdone', 'mod_studynote'),
                'all' => get_string('statusall', 'mod_studynote'),
            ], $this->filter->status),
            'total' => $total,
            'people' => $this->people($entries, $output),
            'pagingbar' => $output->render(new paging_bar($total, max(0, $this->page), self::PERPAGE, $url)),
            'prompturl' => $this->notebook->can('manageprompts')
                ? (new \moodle_url('/mod/studynote/prompts.php', ['id' => $this->notebook->cm->id]))->out(false) : '',
        ];
    }

    /**
     * Puts the notes below their authors.
     *
     * @param \stdClass[] $entries Sorted by author
     * @param renderer_base $output
     * @return array
     */
    private function people(array $entries, renderer_base $output): array {
        $grades = grading::grades($this->notebook, array_unique(array_column($entries, 'userid')));
        $assistant = new assistant($this->notebook);
        $hasai = $assistant->is_available('feedback');
        $people = [];
        foreach ($entries as $entry) {
            $userid = (int) $entry->userid;
            if (!isset($people[$userid])) {
                $user = \user_picture::unalias($entry, null, 'userpicid', 'user');
                $user->id = $userid;
                $people[$userid] = [
                    'userid' => $userid,
                    'fullname' => fullname($user),
                    'picture' => $output->user_picture($user, ['courseid' => $this->notebook->course->id, 'size' => 35]),
                    'notes' => [],
                ] + $this->grade_field($grades[$userid] ?? null);
            }
            $people[$userid]['notes'][] = presenter::note($this->notebook, $entry, false) + [
                'comment' => (string) $entry->commenttext,
                'hasai' => $hasai,
            ];
        }
        return array_values($people);
    }

    /**
     * Field for the grade of a learner.
     *
     * @param string|null $grade
     * @return array
     */
    private function grade_field(?string $grade): array {
        $max = (int) $this->notebook->activity->grade;
        if ($max === 0) {
            return ['graded' => false];
        }
        if ($max > 0) {
            $value = $grade === null ? '' : format_float((float) $grade, 2, false, true);
            return ['graded' => true, 'points' => ['value' => $value, 'max' => $max]];
        }
        $items = $this->options(make_grades_menu($max), $grade === null ? '' : (string) (int) $grade);
        return ['graded' => true, 'scale' => ['items' => $items]];
    }

    /**
     * Sections with activities.
     *
     * @return string[] Names, not escaped
     */
    private function sections(): array {
        $modinfo = get_fast_modinfo($this->notebook->course);
        $sections = ['all' => get_string('allsections', 'mod_studynote'), 'course' => get_string('coursenotes', 'mod_studynote')];
        foreach (array_keys($modinfo->get_sections()) as $number) {
            $section = $modinfo->get_section_info($number);
            if ($section->uservisible) {
                $name = get_section_name($this->notebook->course, $section);
                $sections[$number] = html_entity_decode($name, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }
        return $sections;
    }

    /**
     * Options of a select field.
     *
     * @param string[] $names By value
     * @param int|string $selected
     * @return array
     */
    private function options(array $names, int|string $selected): array {
        $options = [];
        foreach ($names as $value => $name) {
            $options[] = ['value' => $value, 'name' => $name, 'selected' => (string) $value === (string) $selected];
        }
        return $options;
    }
}
