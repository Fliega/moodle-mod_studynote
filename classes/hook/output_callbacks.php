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

namespace mod_studynote\hook;

use core\hook\output\before_footer_html_generation;
use mod_studynote\local\instance_cache;
use mod_studynote\local\notebook;
use mod_studynote\output\drawer;

/**
 * Adds the notebook drawer to the pages of a course.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class output_callbacks {
    /** @var string[] Layouts without room for a drawer, or for work that has nothing to do with reading */
    private const EXCLUDED_LAYOUTS = [
        'admin', 'base', 'embedded', 'frametop', 'login', 'maintenance', 'popup', 'print', 'redirect', 'report', 'secure',
    ];

    /** @var string[] Pages on which learners answer a quiz */
    private const QUIZ_PAGES = ['mod-quiz-attempt', 'mod-quiz-summary'];

    /**
     * Adds the drawer. Courses without a study notebook end here after one look into the cache.
     *
     * @param before_footer_html_generation $hook
     */
    public static function before_footer(before_footer_html_generation $hook): void {
        global $PAGE;
        if (!self::is_course_page($PAGE)) {
            return;
        }
        $cm = instance_cache::resolve($PAGE->course);
        if (!$cm) {
            return;
        }
        $drawer = new drawer(notebook::from_cm($cm), $PAGE);
        if ($drawer->is_useful()) {
            $data = $drawer->export_for_template($hook->renderer);
            $hook->add_html($hook->renderer->render_from_template('mod_studynote/drawer', $data));
            $PAGE->requires->js_call_amd('mod_studynote/drawer', 'init');
        }
    }

    /**
     * Whether the page belongs to a course and has room for the drawer.
     *
     * @param \moodle_page $page
     * @return bool
     */
    private static function is_course_page(\moodle_page $page): bool {
        if (during_initial_install() || !isloggedin() || isguestuser() || (int) $page->course->id === (int) SITEID) {
            return false;
        }
        if (in_array($page->pagelayout, self::EXCLUDED_LAYOUTS, true)) {
            return false;
        }
        return !in_array($page->pagetype, self::QUIZ_PAGES, true) || (bool) get_config('mod_studynote', 'showinquiz');
    }
}
