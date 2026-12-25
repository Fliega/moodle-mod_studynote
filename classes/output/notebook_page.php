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
use mod_studynote\local\notebook;
use mod_studynote\local\notes;
use mod_studynote\local\presenter;

/**
 * All own notes, by section and activity.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notebook_page implements renderable, templatable {
    /** @var int Notes on one page */
    private const PERPAGE = 50;

    /**
     * Constructor.
     *
     * @param notebook $notebook
     * @param int $page
     */
    public function __construct(
        /** @var notebook Notebook */
        private readonly notebook $notebook,
        /** @var int Number of the page */
        private readonly int $page,
    ) {
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        global $USER;
        $groups = self::grouped($this->notebook, notes::all($this->notebook));
        $total = count($groups);
        $page = max(0, min($this->page, intdiv(max(0, $total - 1), self::PERPAGE)));
        $url = new \moodle_url('/mod/studynote/view.php', ['id' => $this->notebook->cm->id, 'tab' => 'notes']);
        $export = new \moodle_url('/mod/studynote/export.php', ['id' => $this->notebook->cm->id]);
        return [
            'studynoteid' => $this->notebook->id,
            'contextid' => $this->notebook->context->id,
            'page' => $page,
            'total' => $total,
            'shared' => notes::count($this->notebook->id, (int) $USER->id, true),
            'groups' => $this->headings(array_slice($groups, $page * self::PERPAGE, self::PERPAGE)),
            'pagingbar' => $output->render(new paging_bar($total, $page, self::PERPAGE, $url)),
            'pdfurl' => (new \moodle_url($export, ['format' => 'pdf']))->out(false),
            'mdurl' => (new \moodle_url($export, ['format' => 'md']))->out(false),
            'txturl' => (new \moodle_url($export, ['format' => 'txt']))->out(false),
            'grade' => $this->grade(),
        ];
    }

    /**
     * Sorts notes in the order of the course: the course itself, then its activities, then activities that are gone.
     *
     * @param notebook $notebook
     * @param \stdClass[] $entries
     * @return \stdClass[]
     */
    public static function grouped(notebook $notebook, array $entries): array {
        $position = array_flip(array_keys(get_fast_modinfo($notebook->course)->get_cms()));
        $order = 0;
        foreach (get_fast_modinfo($notebook->course)->get_sections() as $cmids) {
            foreach ($cmids as $cmid) {
                $position[$cmid] = ++$order;
            }
        }
        $place = fn($entry) => $entry->cmid ? $position[$entry->cmid] ?? PHP_INT_MAX : 0;
        $key = fn($entry) => [$place($entry), $entry->cmid, $entry->timecreated, $entry->id];
        usort($entries, fn($a, $b) => $key($a) <=> $key($b));
        return $entries;
    }

    /**
     * Puts the notes below a heading for each activity.
     *
     * @param \stdClass[] $entries Sorted
     * @return array
     */
    private function headings(array $entries): array {
        $groups = [];
        foreach ($entries as $entry) {
            $key = (int) $entry->cmid;
            $note = presenter::note($this->notebook, $entry);
            $name = $key ? preg_replace('/^$/', '-', $note['sourcename']) : get_string('coursenotes', 'mod_studynote');
            $groups[$key] ??= [
                'name' => $name,
                'section' => $key ? $note['sectionname'] : '',
                'url' => $note['sourceurl'],
                'notes' => [],
            ];
            $groups[$key]['notes'][] = $note;
        }
        return array_values($groups);
    }

    /**
     * The own grade as the gradebook shows it. Hidden grades stay hidden.
     *
     * @return string
     */
    private function grade(): string {
        global $CFG, $USER;
        require_once($CFG->libdir . '/gradelib.php');
        if (!$this->notebook->activity->grade) {
            return '';
        }
        $grades = grade_get_grades($this->notebook->course->id, 'mod', 'studynote', $this->notebook->id, $USER->id);
        $item = reset($grades->items);
        $grade = $item ? $item->grades[$USER->id] ?? null : null;
        return $grade && !$grade->hidden && !$item->hidden && $grade->grade !== null ? (string) $grade->str_long_grade : '';
    }
}
