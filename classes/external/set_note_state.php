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

namespace mod_studynote\external;

use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use mod_studynote\local\notes;
use mod_studynote\local\presenter;

/**
 * Shares an own note, takes it back, or changes whether it is a flashcard.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class set_note_state extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'studynoteid' => new external_value(PARAM_INT, 'Id of the study notebook'),
            'entryid' => new external_value(PARAM_INT, 'Id of the note'),
            'field' => new external_value(PARAM_ALPHA, 'isshared or isflashcard'),
            'value' => new external_value(PARAM_BOOL, 'New value'),
        ]);
    }

    /**
     * Stores the state.
     *
     * @param int $studynoteid
     * @param int $entryid
     * @param string $field
     * @param bool $value
     * @return array
     */
    public static function execute(int $studynoteid, int $entryid, string $field, bool $value): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'studynoteid' => $studynoteid,
            'entryid' => $entryid,
            'field' => $field,
            'value' => $value,
        ]);
        $notebook = self::open($params['studynoteid'], 'addnote');
        $entry = notes::set_state($notebook, $params['entryid'], $params['field'], $params['value']);
        return presenter::note($notebook, $entry);
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return self::note_structure();
    }
}
