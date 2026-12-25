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
use mod_studynote\local\grading;

/**
 * Grades a learner.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_grade extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'studynoteid' => new external_value(PARAM_INT, 'Id of the study notebook'),
            'userid' => new external_value(PARAM_INT, 'Id of the learner'),
            'grade' => new external_value(
                PARAM_FLOAT,
                'Points or number of the scale item, null for none',
                VALUE_DEFAULT,
                null,
                NULL_ALLOWED,
            ),
        ]);
    }

    /**
     * Stores the grade.
     *
     * @param int $studynoteid
     * @param int $userid
     * @param float|null $grade
     * @return bool
     */
    public static function execute(int $studynoteid, int $userid, ?float $grade = null): bool {
        $params = self::validate_parameters(self::execute_parameters(), [
            'studynoteid' => $studynoteid,
            'userid' => $userid,
            'grade' => $grade,
        ]);
        $grade = $params['grade'] === null ? null : (float) $params['grade'];
        grading::save_grade(self::open($params['studynoteid'], 'grade'), $params['userid'], $grade);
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
