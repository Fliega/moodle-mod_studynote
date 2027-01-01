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

use core_external\external_api;
use core_external\external_single_structure;
use core_external\external_value;
use mod_studynote\local\notebook;

/**
 * What the web services have in common.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class base extends external_api {
    /**
     * Opens a notebook for the current user.
     *
     * @param int $studynoteid
     * @param string $capability Short name of the capability the service needs
     * @return notebook
     */
    protected static function open(int $studynoteid, string $capability): notebook {
        $notebook = notebook::from_id($studynoteid);
        // This includes require_login() with the course and the activity.
        self::validate_context($notebook->context);
        require_capability('mod/studynote:view', $notebook->context);
        require_capability("mod/studynote:{$capability}", $notebook->context);
        return $notebook;
    }

    /**
     * Description of a note, see \mod_studynote\local\presenter::note().
     *
     * @param int $required
     * @return external_single_structure
     */
    protected static function note_structure(int $required = VALUE_REQUIRED): external_single_structure {
        return new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Id of the note'),
            'cmid' => new external_value(PARAM_INT, 'Course module of the activity, 0 for the course itself'),
            'sourcename' => new external_value(PARAM_RAW, 'Name of the activity as HTML'),
            'sourceplain' => new external_value(PARAM_RAW, 'Name of the activity as plain text'),
            'sectionname' => new external_value(PARAM_RAW, 'Name of the section as HTML'),
            'sourceurl' => new external_value(PARAM_RAW, 'Address of the activity, empty if it cannot be opened'),
            'content' => new external_value(PARAM_RAW, 'Text as formatted HTML'),
            'rawcontent' => new external_value(PARAM_RAW, 'Text for the editor'),
            'contentformat' => new external_value(PARAM_INT, 'Format of the text for the editor'),
            'quotedtext' => new external_value(PARAM_RAW, 'Quoted passage as plain text'),
            'quoteurl' => new external_value(PARAM_RAW, 'Address of the quoted passage'),
            'timelabel' => new external_value(PARAM_RAW, 'Position in the video, such as 04:12'),
            'timeurl' => new external_value(PARAM_RAW, 'Address of the position in the video'),
            'isshared' => new external_value(PARAM_BOOL, 'Whether teachers may read the note'),
            'isflashcard' => new external_value(PARAM_BOOL, 'Whether the note is a flashcard'),
            'version' => new external_value(PARAM_RAW, 'Tells whether the note was changed since, for save_note'),
            'canedit' => new external_value(PARAM_BOOL, 'Whether the user may change the note'),
            'canshare' => new external_value(PARAM_BOOL, 'Whether the user may share the note'),
            'timemodified' => new external_value(PARAM_RAW, 'Date of the last change'),
            'feedback' => new external_value(PARAM_RAW, 'Comment of the teacher as HTML'),
            'feedbacktime' => new external_value(PARAM_RAW, 'Date of the comment'),
        ], 'Note', $required);
    }
}
