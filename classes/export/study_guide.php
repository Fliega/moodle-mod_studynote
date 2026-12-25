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

namespace mod_studynote\export;

use mod_studynote\local\notebook;
use mod_studynote\local\notes;
use mod_studynote\local\presenter;
use mod_studynote\local\source;
use mod_studynote\output\notebook_page;

/**
 * Content of a study guide, independent of the file format.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class study_guide {
    /**
     * Constructor.
     *
     * @param string $course
     * @param string $author
     * @param string $date
     * @param array $sections Each with name and activities, those with name, url and notes
     */
    private function __construct(
        /** @var string Name of the course as plain text */
        public readonly string $course,
        /** @var string Name of the learner as plain text */
        public readonly string $author,
        /** @var string Date of the export */
        public readonly string $date,
        /** @var array Sections */
        public readonly array $sections,
    ) {
    }

    /**
     * Collects the notes of the current user.
     *
     * @param notebook $notebook
     * @param bool $feedback Whether to include comments of teachers
     * @return self
     */
    public static function of_current_user(notebook $notebook, bool $feedback): self {
        global $USER;
        $sections = [];
        foreach (notebook_page::grouped($notebook, notes::all($notebook)) as $entry) {
            $source = source::from_entry($notebook, $entry);
            $cmid = (int) $entry->cmid;
            $section = $cmid ? 's' . $source->sectionnum : 'course';
            $sections[$section] ??= [
                'name' => $cmid
                    ? self::plain($source->section_name($notebook)) ?: get_string('otheractivities', 'mod_studynote')
                    : get_string('coursenotes', 'mod_studynote'),
                'activities' => [],
            ];
            $sections[$section]['activities'][$cmid] ??= [
                'name' => $cmid ? self::plain(format_string($source->name)) : '',
                'url' => $source->url(),
                'notes' => [],
            ];
            $sections[$section]['activities'][$cmid]['notes'][] = self::note($entry, $source->url(), $feedback);
        }
        $now = \core\di::get(\core\clock::class)->time();
        return new self(
            self::plain(format_string($notebook->course->fullname)),
            fullname($USER),
            userdate($now, get_string('strftimedate', 'langconfig')),
            array_values($sections),
        );
    }

    /**
     * One note.
     *
     * @param \stdClass $entry
     * @param string $url
     * @param bool $feedback
     * @return array
     */
    private static function note(\stdClass $entry, string $url, bool $feedback): array {
        $time = $entry->mediatimestamp;
        return [
            // Filters could add players and scripts, which have no use in a file.
            'html' => format_text($entry->content, (int) $entry->contentformat, ['filter' => false, 'para' => true]),
            'quote' => (string) $entry->quotedtext,
            'time' => $time === null ? '' : presenter::time_label((int) $time),
            'timeurl' => $time === null || $url === '' ? '' : $url . '#' . source::TIME_ANCHOR . '=' . $time,
            'date' => userdate((int) $entry->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
            'feedback' => $feedback ? (string) $entry->commenttext : '',
        ];
    }

    /**
     * Plain text of a formatted name.
     *
     * @param string $html
     * @return string
     */
    private static function plain(string $html): string {
        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
