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

use core\context\module as context_module;

/**
 * One study notebook activity with everything the services need to know about it.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class notebook {
    /** @var int Id of the activity */
    public readonly int $id;

    /**
     * Constructor.
     *
     * @param \stdClass $activity
     * @param \cm_info $cm
     * @param \stdClass $course
     * @param context_module $context
     */
    private function __construct(
        /** @var \stdClass Record of the activity */
        public readonly \stdClass $activity,
        /** @var \cm_info Course module */
        public readonly \cm_info $cm,
        /** @var \stdClass Course */
        public readonly \stdClass $course,
        /** @var context_module Context */
        public readonly context_module $context,
    ) {
        $this->id = (int) $activity->id;
    }

    /**
     * Loads the notebook of a course module.
     *
     * @param \cm_info $cm
     * @return self
     */
    public static function from_cm(\cm_info $cm): self {
        global $DB;
        $activity = $DB->get_record('studynote', ['id' => $cm->instance], '*', MUST_EXIST);
        return new self($activity, $cm, $cm->get_course(), context_module::instance($cm->id));
    }

    /**
     * Loads a notebook by its id.
     *
     * @param int $id
     * @return self
     */
    public static function from_id(int $id): self {
        [, $cm] = get_course_and_cm_from_instance($id, 'studynote');
        return self::from_cm($cm);
    }

    /**
     * Whether the current user has a capability in the activity.
     *
     * @param string $name Short name such as "grade"
     * @return bool
     */
    public function can(string $name): bool {
        return has_capability("mod/studynote:{$name}", $this->context);
    }
}
