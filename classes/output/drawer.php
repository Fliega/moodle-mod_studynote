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

use core\output\renderable;
use core\output\renderer_base;
use core\output\templatable;
use mod_studynote\ai\assistant;
use mod_studynote\local\grading;
use mod_studynote\local\notebook;
use mod_studynote\local\prompts;
use mod_studynote\local\source;

/**
 * The notebook drawer on the page of a course or an activity.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class drawer implements renderable, templatable {
    /** @var string User preference that keeps the drawer open from page to page */
    public const PREFERENCE = 'mod_studynote_draweropen';

    /** @var string[] Modules in which selected text can become a quote */
    private const QUOTE_MODULES = ['page', 'book', 'lesson', 'assign'];

    /** @var source Place that new notes belong to */
    private readonly source $source;

    /** @var bool Whether the user writes notes */
    private readonly bool $writes;

    /**
     * Constructor.
     *
     * @param notebook $notebook
     * @param \moodle_page $page
     */
    public function __construct(
        /** @var notebook Notebook */
        private readonly notebook $notebook,
        \moodle_page $page,
    ) {
        $cm = $page->cm;
        $chapterid = $cm && $cm->modname === 'book' ? optional_param('chapterid', 0, PARAM_INT) : 0;
        $this->source = source::from_request($notebook, $cm ? (int) $cm->id : 0, $chapterid);
        $this->writes = $notebook->can('addnote');
    }

    /**
     * Whether the drawer has anything to offer to the current user on this page.
     *
     * @return bool
     */
    public function is_useful(): bool {
        return $this->writes || $this->notebook->can('grade') || $this->notebook->can('manageprompts');
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        global $CFG, $USER;
        $cm = $this->source->cm;
        $data = [
            'studynoteid' => $this->notebook->id,
            'contextid' => $this->notebook->context->id,
            'userid' => $USER->id,
            'cmid' => $cm ? $cm->id : 0,
            'chapterid' => $this->source->chapterid,
            'pageurl' => $this->source->url(),
            'sourcename' => $this->source->label(),
            'sourceplain' => $this->source->plain_label(),
            'sectionname' => $cm ? $this->source->section_name($this->notebook) : '',
            'canquote' => $this->writes && $cm && in_array($cm->modname, self::QUOTE_MODULES, true),
            // From this version on, Boost draws the course index as a card with a gap around it.
            'anchored' => (int) $CFG->branch >= 503,
            'open' => (bool) get_user_preferences(self::PREFERENCE, 0),
            'preference' => self::PREFERENCE,
            'writes' => $this->writes,
            'notebookurl' => $this->url('view.php')->out(false),
        ];
        return $data + ($this->writes ? $this->writer_data() : $this->teacher_data());
    }

    /**
     * Data for people who write notes.
     *
     * @return array
     */
    private function writer_data(): array {
        $assistant = new assistant($this->notebook);
        $summarise = $assistant->is_available('summarise', $this->source->cm);
        $cards = $assistant->is_available('cards', $this->source->cm);
        return [
            'canshare' => $this->notebook->can('sharenote'),
            'exporturl' => $this->url('export.php', ['format' => 'pdf'])->out(false),
            'ai' => $summarise || $cards ? ['summarise' => $summarise, 'cards' => $cards] : false,
        ];
    }

    /**
     * Data for teachers.
     *
     * @return array
     */
    private function teacher_data(): array {
        $cm = $this->source->cm;
        $prompt = $cm ? prompts::get($this->notebook->id, (int) $cm->id) : null;
        $manage = $this->notebook->can('manageprompts');
        $grade = $this->notebook->can('grade');
        return [
            'prompt' => $prompt ? prompts::format($this->notebook, $prompt) : '',
            'prompturl' => $manage ? $this->url('prompts.php', $cm ? ['cm' => $cm->id] : [])->out(false) : '',
            'grades' => $grade,
            'waiting' => $grade ? grading::count_waiting($this->notebook, $cm ? (int) $cm->id : 0) : 0,
        ];
    }

    /**
     * Address of a page of the activity.
     *
     * @param string $script
     * @param array $params
     * @return \moodle_url
     */
    private function url(string $script, array $params = []): \moodle_url {
        return new \moodle_url("/mod/studynote/{$script}", ['id' => $this->notebook->cm->id] + $params);
    }
}
