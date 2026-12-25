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

/**
 * Web services of the study notebook.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [];
$studynoteservices = [
    'get_notes' => ['read', 'Returns the own notes and the prompt for one activity', 'mod/studynote:addnote'],
    'save_note' => ['write', 'Creates or changes an own note', 'mod/studynote:addnote'],
    'set_note_state' => ['write', 'Shares an own note or turns it into a flashcard', 'mod/studynote:addnote'],
    'delete_note' => ['write', 'Deletes an own note', 'mod/studynote:addnote'],
    'get_flashcards' => ['read', 'Returns the own flashcards', 'mod/studynote:addnote'],
    'review_flashcard' => ['write', 'Stores whether an own flashcard was known', 'mod/studynote:addnote'],
    'save_feedback' => ['write', 'Comments on a shared note', 'mod/studynote:grade'],
    'save_grade' => ['write', 'Grades a learner', 'mod/studynote:grade'],
    'run_ai_action' => ['write', 'Runs an action of the Moodle AI subsystem', 'mod/studynote:useai'],
];
foreach ($studynoteservices as $studynotename => [$studynotetype, $studynotedescription, $studynotecapability]) {
    $functions["mod_studynote_{$studynotename}"] = [
        'classname' => "mod_studynote\\external\\{$studynotename}",
        'description' => $studynotedescription,
        'type' => $studynotetype,
        'ajax' => true,
        'capabilities' => $studynotecapability,
        'services' => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ];
}
unset($studynoteservices, $studynotename, $studynotetype, $studynotedescription, $studynotecapability);
