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
 * Creates or changes an own note.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_note extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'studynoteid' => new external_value(PARAM_INT, 'Id of the study notebook'),
            'note' => new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Id of the note, 0 for a new one', VALUE_DEFAULT, 0),
                'cmid' => new external_value(PARAM_INT, 'Course module of the activity, only for a new note', VALUE_DEFAULT, 0),
                'chapterid' => new external_value(PARAM_INT, 'Chapter of a book, only for a new note', VALUE_DEFAULT, 0),
                'content' => new external_value(PARAM_RAW, 'Text, cleaned before it is stored', VALUE_DEFAULT, ''),
                'contentformat' => new external_value(PARAM_INT, 'Format: 0 or 1', VALUE_DEFAULT, FORMAT_HTML),
                'quotedtext' => new external_value(PARAM_RAW, 'Quoted passage as plain text', VALUE_DEFAULT, ''),
                'mediatimestamp' => new external_value(
                    PARAM_INT,
                    'Position in the video in seconds',
                    VALUE_DEFAULT,
                    null,
                    NULL_ALLOWED,
                ),
                'isshared' => new external_value(PARAM_BOOL, 'Whether teachers may read the note', VALUE_DEFAULT, false),
                'isflashcard' => new external_value(PARAM_BOOL, 'Whether the note is a flashcard', VALUE_DEFAULT, false),
                'version' => new external_value(
                    PARAM_RAW,
                    'Version of the note that was changed. If there is another one by now, the text becomes a new note',
                    VALUE_DEFAULT,
                    '',
                ),
                'again' => new external_value(
                    PARAM_BOOL,
                    'Whether this new note was sent before without an answer',
                    VALUE_DEFAULT,
                    false,
                ),
            ]),
        ]);
    }

    /**
     * Stores the note.
     *
     * @param int $studynoteid
     * @param array $note
     * @return array
     */
    public static function execute(int $studynoteid, array $note): array {
        $params = self::validate_parameters(self::execute_parameters(), ['studynoteid' => $studynoteid, 'note' => $note]);
        $notebook = self::open($params['studynoteid'], 'addnote');
        $entry = notes::save($notebook, (object) $params['note']);
        return $entry ? ['saved' => true, 'note' => presenter::note($notebook, $entry)] : ['saved' => false];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'saved' => new external_value(PARAM_BOOL, 'False if the note is empty'),
            'note' => self::note_structure(VALUE_OPTIONAL),
        ]);
    }
}
