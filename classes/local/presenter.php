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

namespace mod_studynote\local;

/**
 * Turns a note into data for the templates and the web services.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class presenter {
    /**
     * Data of a note.
     *
     * @param notebook $notebook
     * @param \stdClass $entry With commenttext, commentformat and feedbacktime if there is feedback
     * @param bool $own Whether the reader is the author and may edit it
     * @return array
     */
    public static function note(notebook $notebook, \stdClass $entry, bool $own = true): array {
        $source = source::from_entry($notebook, $entry);
        $url = $source->url();
        $time = $entry->mediatimestamp === null ? null : (int) $entry->mediatimestamp;
        $quote = (string) $entry->quotedtext;
        $feedback = (string) ($entry->commenttext ?? '');
        return [
            'id' => (int) $entry->id,
            'cmid' => (int) $entry->cmid,
            'sourcename' => $source->label(),
            'sourceplain' => $source->plain_label(),
            'sectionname' => $source->section_name($notebook),
            'sourceurl' => $url,
            'content' => self::content($notebook, $entry),
            'rawcontent' => $own ? $entry->content : '',
            'contentformat' => (int) $entry->contentformat,
            'quotedtext' => $quote,
            'quoteurl' => $url === '' || $quote === '' ? '' : $url . self::text_fragment($quote),
            'timelabel' => $time === null ? '' : self::time_label($time),
            'timeurl' => $time === null || $url === '' ? '' : $url . '#' . source::TIME_ANCHOR . '=' . $time,
            'isshared' => (bool) $entry->isshared,
            'isflashcard' => (bool) $entry->isflashcard,
            'version' => $own ? notes::version($entry) : '',
            'canedit' => $own,
            'canshare' => $own && $notebook->can('sharenote'),
            'timemodified' => userdate((int) $entry->timemodified, get_string('strftimedatetimeshort', 'langconfig')),
            'feedback' => $feedback === ''
                ? '' : format_text($feedback, (int) $entry->commentformat, ['context' => $notebook->context]),
            'feedbacktime' => $feedback === ''
                ? '' : userdate((int) $entry->feedbacktime, get_string('strftimedatetimeshort', 'langconfig')),
        ];
    }

    /**
     * Text of a note as HTML.
     *
     * @param notebook $notebook
     * @param \stdClass $entry
     * @return string
     */
    public static function content(notebook $notebook, \stdClass $entry): string {
        return format_text($entry->content, (int) $entry->contentformat, ['context' => $notebook->context, 'overflowdiv' => true]);
    }

    /**
     * A position in a video, such as 04:12 or 1:04:12.
     *
     * @param int $seconds
     * @return string
     */
    public static function time_label(int $seconds): string {
        $short = sprintf('%02d:%02d', intdiv($seconds, 60) % 60, $seconds % 60);
        return $seconds >= HOURSECS ? intdiv($seconds, HOURSECS) . ':' . $short : $short;
    }

    /**
     * Anchor that makes browsers scroll to the quoted words and highlight them.
     *
     * @param string $quote
     * @return string
     */
    private static function text_fragment(string $quote): string {
        // A passage over several paragraphs is not found as a whole, so its first line has to do.
        $line = trim(strtok($quote, "\n"));
        $words = array_slice(preg_split('/\s+/u', $line, -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 12);
        return '#:~:text=' . str_replace('-', '%2D', rawurlencode(implode(' ', $words)));
    }
}
