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
use mod_studynote\ai\assistant;

/**
 * Runs an action of the Moodle AI subsystem.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class run_ai_action extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'studynoteid' => new external_value(PARAM_INT, 'Id of the study notebook'),
            'action' => new external_value(PARAM_ALPHA, 'summarise, cards or feedback'),
            'cmid' => new external_value(PARAM_INT, 'Course module, for summarise and cards', VALUE_DEFAULT, 0),
            'entryid' => new external_value(PARAM_INT, 'Id of the shared note, for feedback', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Runs the action. Nothing is stored in the notebook.
     *
     * @param int $studynoteid
     * @param string $action
     * @param int $cmid
     * @param int $entryid
     * @return array
     */
    public static function execute(int $studynoteid, string $action, int $cmid = 0, int $entryid = 0): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'studynoteid' => $studynoteid,
            'action' => $action,
            'cmid' => $cmid,
            'entryid' => $entryid,
        ]);
        $notebook = self::open($params['studynoteid'], 'useai');
        $assistant = new assistant($notebook);
        $result = ['text' => '', 'html' => '', 'cards' => []];
        switch ($params['action']) {
            case 'summarise':
                require_capability('mod/studynote:addnote', $notebook->context);
                $result['html'] = $assistant->summarise($params['cmid']);
                break;
            case 'cards':
                require_capability('mod/studynote:addnote', $notebook->context);
                $result['cards'] = $assistant->cards($params['cmid']);
                break;
            case 'feedback':
                require_capability('mod/studynote:grade', $notebook->context);
                $result['text'] = $assistant->feedback($params['entryid']);
                break;
            default:
                throw new \invalid_parameter_exception('Unknown action');
        }
        return $result;
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'text' => new external_value(PARAM_RAW, 'Draft of a comment as plain text'),
            'html' => new external_value(PARAM_RAW, 'Summary as HTML'),
            'cards' => new external_multiple_structure(new external_single_structure([
                'question' => new external_value(PARAM_RAW, 'Question with its options as plain text'),
                'answer' => new external_value(PARAM_RAW, 'Answer as plain text'),
            ])),
        ]);
    }
}
