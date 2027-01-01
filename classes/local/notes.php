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

use mod_studynote\event\note_created;
use mod_studynote\event\note_deleted;
use mod_studynote\event\note_shared;

/**
 * Notes of the current user. Every query names the owner, so nobody reaches the notes of another person here.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notes {
    /** @var int Longest note in characters */
    public const MAX_CONTENT = 100000;

    /** @var int Longest quote in characters */
    public const MAX_QUOTE = 5000;

    /** @var int Most notes of one person in one notebook */
    public const MAX_NOTES = 2000;

    /** @var int[] Days until a flashcard is due again, by box */
    public const INTERVALS = [0, 1, 3, 7, 16, 35];

    /**
     * One own note with the feedback on it.
     *
     * @param notebook $notebook
     * @param int $entryid
     * @return \stdClass
     */
    public static function get(notebook $notebook, int $entryid): \stdClass {
        return self::find($notebook, $entryid, MUST_EXIST);
    }

    /**
     * One own note with the feedback on it, if it exists.
     *
     * @param notebook $notebook
     * @param int $entryid
     * @param int $strictness MUST_EXIST or IGNORE_MISSING
     * @return \stdClass|null
     */
    private static function find(notebook $notebook, int $entryid, int $strictness): ?\stdClass {
        global $DB, $USER;
        $sql = 'SELECT e.*, f.commenttext, f.commentformat, f.timemodified AS feedbacktime
                  FROM {studynote_entries} e
             LEFT JOIN {studynote_feedback} f ON f.entryid = e.id
                 WHERE e.id = :id AND e.studynoteid = :studynoteid AND e.userid = :userid';
        $params = ['id' => $entryid, 'studynoteid' => $notebook->id, 'userid' => $USER->id];
        return $DB->get_record_sql($sql, $params, $strictness) ?: null;
    }

    /**
     * Own notes with the feedback on them.
     *
     * @param notebook $notebook
     * @param int|null $cmid Only for this activity, 0 for the course itself, null for all
     * @param int $limitfrom
     * @param int $limitnum 0 for all
     * @return \stdClass[] Newest first
     */
    public static function all(notebook $notebook, ?int $cmid = null, int $limitfrom = 0, int $limitnum = 0): array {
        global $DB, $USER;
        $params = ['studynoteid' => $notebook->id, 'userid' => $USER->id];
        $where = 'e.studynoteid = :studynoteid AND e.userid = :userid';
        if ($cmid !== null) {
            $where .= ' AND e.cmid = :cmid';
            $params['cmid'] = $cmid;
        }
        $sql = "SELECT e.*, f.commenttext, f.commentformat, f.timemodified AS feedbacktime
                  FROM {studynote_entries} e
             LEFT JOIN {studynote_feedback} f ON f.entryid = e.id
                 WHERE {$where}
              ORDER BY e.timecreated DESC, e.id DESC";
        return $DB->get_records_sql($sql, $params, $limitfrom, $limitnum);
    }

    /**
     * Number of notes of a person.
     *
     * @param int $studynoteid
     * @param int $userid
     * @param bool $sharedonly
     * @return int
     */
    public static function count(int $studynoteid, int $userid, bool $sharedonly = false): int {
        global $DB;
        $conditions = ['studynoteid' => $studynoteid, 'userid' => $userid] + ($sharedonly ? ['isshared' => 1] : []);
        return $DB->count_records('studynote_entries', $conditions);
    }

    /**
     * Creates or changes an own note.
     *
     * @param notebook $notebook
     * @param \stdClass $input id (0 for a new note), cmid, chapterid, content, contentformat, quotedtext, mediatimestamp,
     *      isshared, isflashcard, and if known: version (see version()), again (whether the same new note was sent before and no
     *      answer arrived)
     * @return \stdClass|null The stored note, null if there was nothing to store
     */
    public static function save(notebook $notebook, \stdClass $input): ?\stdClass {
        global $DB, $USER;
        $version = $input->id ? (string) ($input->version ?? '') : '';
        $old = $input->id ? self::find($notebook, (int) $input->id, $version === '' ? MUST_EXIST : IGNORE_MISSING) : null;
        $entry = self::clean($input);
        if ($version !== '') {
            $old = self::reconcile($old, $entry, $version);
        }
        if (!$old && self::is_blank($entry->content) && $entry->quotedtext === null) {
            return null;
        }
        self::check_share($notebook, $old, (bool) $entry->isshared);
        $entry->timemodified = \core\di::get(\core\clock::class)->time();
        if ($old) {
            $entry->id = $old->id;
            $DB->update_record('studynote_entries', $entry);
        } else {
            $source = source::from_request($notebook, (int) $input->cmid, (int) $input->chapterid);
            $twin = empty($input->again) ? null : self::twin($notebook, $entry, $source);
            if ($twin) {
                return $twin;
            }
            if (self::count($notebook->id, (int) $USER->id) >= self::MAX_NOTES) {
                throw new \moodle_exception('error:toomanynotes', 'mod_studynote', '', self::MAX_NOTES);
            }
            $entry->studynoteid = $notebook->id;
            $entry->userid = $USER->id;
            $entry->cmid = $source->cm ? $source->cm->id : 0;
            $entry->chapterid = $source->chapterid;
            $entry->sectionnum = $source->sectionnum;
            $entry->title = \core_text::substr($source->name, 0, 255);
            $entry->timecreated = $entry->timemodified;
            $entry->id = $DB->insert_record('studynote_entries', $entry);
        }
        $entry = self::get($notebook, (int) $entry->id);
        self::announce($notebook, $old, $entry);
        return $entry;
    }

    /**
     * What a page has to know about a note to notice later that it was changed elsewhere.
     *
     * @param \stdClass $entry
     * @return string
     */
    public static function version(\stdClass $entry): string {
        return sha1($entry->content . "\n" . $entry->quotedtext) . ':' . (int) $entry->isshared . (int) $entry->isflashcard;
    }

    /**
     * Brings together what a page sends and what another page has stored in the meantime.
     *
     * No text is given up: if the note has another text now, or is deleted, the text of this page becomes a new private note.
     * Whether a note is shared or a flashcard only changes when this page has changed it. A note that was taken back in another
     * window must not be shared again by somebody who just goes on writing.
     *
     * @param \stdClass|null $old The stored note, null if it is gone
     * @param \stdClass $entry What the page sends. This method may change it
     * @param string $version The version that the page knows
     * @return \stdClass|null The note to change, null for a new one
     */
    private static function reconcile(?\stdClass $old, \stdClass $entry, string $version): ?\stdClass {
        [$text, $states] = explode(':', $version . ':');
        $current = $old ? explode(':', self::version($old))[0] : '';
        if (!$old || ($current !== $text && $current !== explode(':', self::version($entry))[0])) {
            $entry->isshared = 0;
            return null;
        }
        foreach (['isshared', 'isflashcard'] as $i => $field) {
            if ((string) $entry->$field === substr($states, $i, 1)) {
                $entry->$field = (int) $old->$field;
            }
        }
        return $old;
    }

    /**
     * The note that a request without an answer has already stored.
     *
     * @param notebook $notebook
     * @param \stdClass $entry
     * @param source $source
     * @return \stdClass|null
     */
    private static function twin(notebook $notebook, \stdClass $entry, source $source): ?\stdClass {
        foreach (self::all($notebook, $source->cm ? (int) $source->cm->id : 0, 0, 10) as $note) {
            if (
                (int) $note->chapterid === $source->chapterid
                && $note->content === $entry->content
                && (string) $note->quotedtext === (string) $entry->quotedtext
            ) {
                return $note;
            }
        }
        return null;
    }

    /**
     * Shares an own note, takes it back, or changes whether it is a flashcard.
     *
     * @param notebook $notebook
     * @param int $entryid
     * @param string $field isshared or isflashcard
     * @param bool $value
     * @return \stdClass The stored note
     */
    public static function set_state(notebook $notebook, int $entryid, string $field, bool $value): \stdClass {
        global $DB;
        if (!in_array($field, ['isshared', 'isflashcard'], true)) {
            throw new \invalid_parameter_exception('Unknown field');
        }
        $old = self::get($notebook, $entryid);
        if ($field === 'isshared') {
            self::check_share($notebook, $old, $value);
        }
        $time = \core\di::get(\core\clock::class)->time();
        $DB->update_record('studynote_entries', (object) ['id' => $old->id, $field => (int) $value, 'timemodified' => $time]);
        $entry = self::get($notebook, $entryid);
        self::announce($notebook, $old, $entry);
        return $entry;
    }

    /**
     * Deletes an own note with the feedback on it.
     *
     * @param notebook $notebook
     * @param int $entryid
     */
    public static function delete(notebook $notebook, int $entryid): void {
        global $DB;
        $entry = self::get($notebook, $entryid);
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records('studynote_feedback', ['entryid' => $entry->id]);
        $DB->delete_records('studynote_entries', ['id' => $entry->id]);
        $transaction->allow_commit();
        note_deleted::for_entry($notebook, $entry)->trigger();
        self::update_completion($notebook, (int) $entry->userid);
    }

    /**
     * Own flashcards, those due first.
     *
     * @param notebook $notebook
     * @return \stdClass[]
     */
    public static function flashcards(notebook $notebook): array {
        global $DB, $USER;
        $conditions = ['studynoteid' => $notebook->id, 'userid' => $USER->id, 'isflashcard' => 1];
        return $DB->get_records('studynote_entries', $conditions, 'carddue, id');
    }

    /**
     * Stores whether an own flashcard was known. A known card moves up one box, any other goes back to the first.
     *
     * @param notebook $notebook
     * @param int $entryid
     * @param bool $known
     * @return \stdClass The stored note
     */
    public static function review(notebook $notebook, int $entryid, bool $known): \stdClass {
        global $DB;
        $entry = self::get($notebook, $entryid);
        if (!$entry->isflashcard) {
            throw new \moodle_exception('error:noflashcard', 'mod_studynote');
        }
        $entry->cardbox = $known ? min((int) $entry->cardbox + 1, count(self::INTERVALS) - 1) : 0;
        $entry->carddue = \core\di::get(\core\clock::class)->time() + self::INTERVALS[$entry->cardbox] * DAYSECS;
        $DB->update_record('studynote_entries', (object) [
            'id' => $entry->id,
            'cardbox' => $entry->cardbox,
            'carddue' => $entry->carddue,
        ]);
        return $entry;
    }

    /**
     * Cleans what a browser has sent.
     *
     * @param \stdClass $input
     * @return \stdClass
     */
    private static function clean(\stdClass $input): \stdClass {
        $quote = trim(clean_param((string) $input->quotedtext, PARAM_RAW));
        if (\core_text::strlen($input->content) > self::MAX_CONTENT || \core_text::strlen($quote) > self::MAX_QUOTE) {
            throw new \moodle_exception('error:toolong', 'mod_studynote');
        }
        $format = (int) $input->contentformat === (int) FORMAT_MOODLE ? FORMAT_MOODLE : FORMAT_HTML;
        $content = clean_text($input->content, $format);
        $time = $input->mediatimestamp;
        // The first time stamp in the text counts, so that it is right after the text was edited.
        if (preg_match('/#' . source::TIME_ANCHOR . '=(\d{1,6})/', $content, $match)) {
            $time = (int) $match[1];
        }
        return (object) [
            'content' => $content,
            'contentformat' => $format,
            'quotedtext' => $quote === '' ? null : $quote,
            'mediatimestamp' => $time === null ? null : max(0, min(999999, (int) $time)),
            'isshared' => (int) $input->isshared,
            'isflashcard' => (int) $input->isflashcard,
        ];
    }

    /**
     * Whether HTML shows nothing. Editors leave a non-breaking space behind in an empty text.
     *
     * @param string $html
     * @return bool
     */
    public static function is_blank(string $html): bool {
        return html_is_blank(str_replace(['&nbsp;', '&#160;', "\u{00A0}"], ' ', $html));
    }

    /**
     * Sharing needs a capability, taking back does not.
     *
     * @param notebook $notebook
     * @param \stdClass|null $old
     * @param bool $share
     */
    private static function check_share(notebook $notebook, ?\stdClass $old, bool $share): void {
        if ($share && !($old && $old->isshared)) {
            require_capability('mod/studynote:sharenote', $notebook->context);
        }
    }

    /**
     * Events and completion after a change.
     *
     * @param notebook $notebook
     * @param \stdClass|null $old
     * @param \stdClass $entry
     */
    private static function announce(notebook $notebook, ?\stdClass $old, \stdClass $entry): void {
        $wasshared = $old && $old->isshared;
        if (!$old) {
            note_created::for_entry($notebook, $entry)->trigger();
        }
        if ($entry->isshared && !$wasshared) {
            note_shared::for_entry($notebook, $entry)->trigger();
        }
        // Autosave comes here every few seconds while somebody writes: only a changed number of notes matters.
        if (!$old || (bool) $entry->isshared !== (bool) $wasshared) {
            self::update_completion($notebook, (int) $entry->userid);
        }
    }

    /**
     * Works out the completion of a learner again.
     *
     * @param notebook $notebook
     * @param int $userid
     */
    private static function update_completion(notebook $notebook, int $userid): void {
        global $CFG;
        if (!$notebook->activity->completionnotes && !$notebook->activity->completionshared) {
            return;
        }
        require_once($CFG->libdir . '/completionlib.php');
        $completion = new \completion_info($notebook->course);
        if ($completion->is_enabled($notebook->cm) == COMPLETION_TRACKING_AUTOMATIC) {
            $completion->update_state($notebook->cm, COMPLETION_UNKNOWN, $userid);
        }
    }
}
