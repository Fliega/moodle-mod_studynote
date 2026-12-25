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

namespace mod_studynote\event;

use mod_studynote\local\notebook;

/**
 * What the events about one note have in common.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class note_event extends \core\event\base {
    /**
     * Creates the event.
     *
     * @param notebook $notebook
     * @param \stdClass $entry
     * @return static
     */
    public static function for_entry(notebook $notebook, \stdClass $entry): static {
        $event = static::create([
            'context' => $notebook->context,
            'objectid' => $entry->id,
            'relateduserid' => $entry->userid,
        ]);
        $event->add_record_snapshot('studynote', $notebook->activity);
        return $event;
    }

    /**
     * Address of the activity.
     *
     * @return \moodle_url
     */
    public function get_url(): \moodle_url {
        return new \moodle_url('/mod/studynote/view.php', ['id' => $this->contextinstanceid]);
    }

    /**
     * How a restore finds the note.
     *
     * @return array
     */
    public static function get_objectid_mapping(): array {
        return ['db' => 'studynote_entries', 'restore' => 'studynote_entry'];
    }
}
