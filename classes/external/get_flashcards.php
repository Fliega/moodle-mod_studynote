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

/**
 * Returns the own flashcards, those due first.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_flashcards extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'studynoteid' => new external_value(PARAM_INT, 'Id of the study notebook'),
        ]);
    }

    /**
     * Returns the flashcards.
     *
     * @param int $studynoteid
     * @return array
     */
    public static function execute(int $studynoteid): array {
        $params = self::validate_parameters(self::execute_parameters(), ['studynoteid' => $studynoteid]);
        $notebook = self::open($params['studynoteid'], 'addnote');
        $now = \core\di::get(\core\clock::class)->time();
        $cards = [];
        foreach (notes::flashcards($notebook) as $entry) {
            $note = presenter::note($notebook, $entry);
            $cards[] = [
                'id' => $note['id'],
                'front' => $note['quotedtext'] !== ''
                    ? $note['quotedtext'] : get_string('cardwithoutquote', 'mod_studynote', $note['sourceplain']),
                'sourcename' => $note['sourcename'],
                'back' => $note['content'],
                'due' => $entry->carddue <= $now,
            ];
        }
        return $cards;
    }

    /**
     * Result.
     *
     * @return external_multiple_structure
     */
    public static function execute_returns(): external_multiple_structure {
        return new external_multiple_structure(new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Id of the note'),
            'front' => new external_value(PARAM_RAW, 'Quoted passage or a question as plain text'),
            'sourcename' => new external_value(PARAM_RAW, 'Name of the activity as HTML'),
            'back' => new external_value(PARAM_RAW, 'Text of the note as HTML'),
            'due' => new external_value(PARAM_BOOL, 'Whether the card is due'),
        ]));
    }
}
