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
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_studynote\local\notes;
use mod_studynote\local\presenter;
use mod_studynote\local\prompts;
use mod_studynote\local\source;

/**
 * Returns the own notes and the prompt for one activity.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_notes extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'studynoteid' => new external_value(PARAM_INT, 'Id of the study notebook'),
            'cmid' => new external_value(PARAM_INT, 'Course module of the activity, 0 for the course itself', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Returns the notes.
     *
     * @param int $studynoteid
     * @param int $cmid
     * @return array
     */
    public static function execute(int $studynoteid, int $cmid = 0): array {
        $params = self::validate_parameters(self::execute_parameters(), ['studynoteid' => $studynoteid, 'cmid' => $cmid]);
        $notebook = self::open($params['studynoteid'], 'addnote');
        $source = source::from_request($notebook, $params['cmid'], 0);
        $cmid = $source->cm ? (int) $source->cm->id : 0;
        $prompt = prompts::get($notebook->id, $cmid);
        $notes = array_map(fn($entry) => presenter::note($notebook, $entry), notes::all($notebook, $cmid));
        return ['prompt' => $prompt ? prompts::format($notebook, $prompt) : '', 'notes' => array_values($notes)];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'prompt' => new external_value(PARAM_RAW, 'Prompt of the teacher as HTML, empty if there is none'),
            'notes' => new external_multiple_structure(self::note_structure(), 'Notes, newest first'),
        ]);
    }
}
