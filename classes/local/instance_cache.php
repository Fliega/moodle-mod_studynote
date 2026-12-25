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

namespace mod_studynote\local;

/**
 * Tells which courses have a study notebook, without a query on pages of courses that have none.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class instance_cache {
    /**
     * Course modules of the visible study notebooks of a course.
     *
     * @param int $courseid
     * @return int[]
     */
    public static function get(int $courseid): array {
        global $DB;
        $cache = \cache::make('mod_studynote', 'courseinstances');
        $cmids = $cache->get($courseid);
        if ($cmids === false) {
            $sql = "SELECT cm.id
                      FROM {course_modules} cm
                      JOIN {modules} m ON m.id = cm.module
                     WHERE cm.course = :courseid AND m.name = :name AND cm.visible = 1 AND cm.deletioninprogress = 0
                  ORDER BY cm.id";
            $cmids = array_map('intval', $DB->get_fieldset_sql($sql, ['courseid' => $courseid, 'name' => 'studynote']));
            $cache->set($courseid, $cmids);
        }
        return $cmids;
    }

    /**
     * The notebook that the drawer uses: the first one the current user can open.
     *
     * @param \stdClass $course
     * @return \cm_info|null
     */
    public static function resolve(\stdClass $course): ?\cm_info {
        $cmids = self::get((int) $course->id);
        if (!$cmids) {
            return null;
        }
        $modinfo = get_fast_modinfo($course);
        foreach ($cmids as $cmid) {
            $cm = $modinfo->cms[$cmid] ?? null;
            if ($cm && $cm->uservisible && has_capability('mod/studynote:view', $cm->context)) {
                return $cm;
            }
        }
        return null;
    }

    /**
     * Forgets what is known about a course.
     *
     * @param int $courseid
     */
    public static function purge(int $courseid): void {
        \cache::make('mod_studynote', 'courseinstances')->delete($courseid);
    }
}
