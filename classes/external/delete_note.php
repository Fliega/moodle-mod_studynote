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
use core_external\external_value;
use mod_studynote\local\notes;

/**
 * Deletes an own note.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class delete_note extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'studynoteid' => new external_value(PARAM_INT, 'Id of the study notebook'),
            'entryid' => new external_value(PARAM_INT, 'Id of the note'),
        ]);
    }

    /**
     * Deletes the note.
     *
     * @param int $studynoteid
     * @param int $entryid
     * @return bool
     */
    public static function execute(int $studynoteid, int $entryid): bool {
        $params = self::validate_parameters(self::execute_parameters(), [
            'studynoteid' => $studynoteid,
            'entryid' => $entryid,
        ]);
        notes::delete(self::open($params['studynoteid'], 'addnote'), $params['entryid']);
        return true;
    }

    /**
     * Result.
     *
     * @return external_value
     */
    public static function execute_returns(): external_value {
        return new external_value(PARAM_BOOL, 'Always true');
    }
}
