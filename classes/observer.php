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

namespace mod_studynote;

use core\event\base;
use core\event\course_module_deleted;
use mod_studynote\local\instance_cache;

/**
 * Keeps the instance cache and the prompts in line with the course.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * An activity was added, changed, hidden or shown.
     *
     * @param base $event
     */
    public static function course_module_changed(base $event): void {
        if ($event->other['modulename'] === 'studynote') {
            instance_cache::purge((int) $event->courseid);
        }
    }

    /**
     * An activity was deleted: its prompts have no place any more. Notes of learners stay.
     *
     * @param course_module_deleted $event
     */
    public static function course_module_deleted(course_module_deleted $event): void {
        global $DB;
        self::course_module_changed($event);
        $DB->delete_records('studynote_prompts', ['cmid' => $event->objectid]);
    }
}
