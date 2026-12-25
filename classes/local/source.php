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
 * The place in the course that a note or a prompt belongs to.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class source {
    /** @var string Marks a position in a video or audio in the address of a page */
    public const TIME_ANCHOR = 'studynote-t';

    /** @var array Titles of book chapters by id */
    private static array $chapters = [];

    /**
     * Constructor.
     *
     * @param \cm_info|null $cm Null for the course itself, and for an activity the user cannot open
     * @param int $chapterid
     * @param int $sectionnum
     * @param string $name Unformatted
     */
    private function __construct(
        /** @var \cm_info|null Activity */
        public readonly ?\cm_info $cm,
        /** @var int Chapter of a book */
        public readonly int $chapterid,
        /** @var int Number of the section */
        public readonly int $sectionnum,
        /** @var string Unformatted name */
        public readonly string $name,
    ) {
    }

    /**
     * Checks a place that a browser has sent. Anything the current user cannot open becomes the course itself.
     *
     * @param notebook $notebook
     * @param int $cmid
     * @param int $chapterid
     * @return self
     */
    public static function from_request(notebook $notebook, int $cmid, int $chapterid): self {
        $cm = get_fast_modinfo($notebook->course)->cms[$cmid] ?? null;
        if (!$cm || !$cm->uservisible || $cm->modname === 'studynote') {
            return new self(null, 0, 0, $notebook->course->fullname);
        }
        if ($cm->modname !== 'book' || self::chapter($cm, $chapterid) === null) {
            $chapterid = 0;
        }
        return new self($cm, $chapterid, (int) $cm->sectionnum, $cm->name);
    }

    /**
     * The place of a stored note, as the current user may see it.
     *
     * @param notebook $notebook
     * @param \stdClass $entry
     * @return self
     */
    public static function from_entry(notebook $notebook, \stdClass $entry): self {
        $cm = get_fast_modinfo($notebook->course)->cms[(int) $entry->cmid] ?? null;
        if (!$cm || !$cm->uservisible) {
            return new self(null, 0, (int) $entry->sectionnum, $entry->title);
        }
        return new self($cm, (int) $entry->chapterid, (int) $cm->sectionnum, $cm->name);
    }

    /**
     * Name of the activity, with the chapter of a book.
     *
     * @return string Safe for HTML
     */
    public function label(): string {
        $name = $this->cm ? $this->cm->get_formatted_name() : format_string($this->name);
        $chapter = $this->cm && $this->chapterid ? self::chapter($this->cm, $this->chapterid) : null;
        return $chapter === null ? $name : $name . ': ' . format_string($chapter, true, ['context' => $this->cm->context]);
    }

    /**
     * Name of the activity for attributes and scripts, which escape it themselves.
     *
     * @return string Plain text
     */
    public function plain_label(): string {
        return html_entity_decode($this->label(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * Name of the section.
     *
     * @param notebook $notebook
     * @return string Safe for HTML
     */
    public function section_name(notebook $notebook): string {
        $section = get_fast_modinfo($notebook->course)->get_section_info($this->sectionnum);
        if (!$section || !$section->uservisible) {
            return '';
        }
        return get_section_name($notebook->course, $section);
    }

    /**
     * Address of the page.
     *
     * @return string Not escaped, empty if there is no page to go to
     */
    public function url(): string {
        if (!$this->cm || !$this->cm->url) {
            return '';
        }
        $url = new \moodle_url($this->cm->url);
        if ($this->chapterid && self::chapter($this->cm, $this->chapterid) !== null) {
            $url->param('chapterid', $this->chapterid);
        }
        return $url->out(false);
    }

    /**
     * Title of a chapter that the current user can read.
     *
     * @param \cm_info $cm
     * @param int $chapterid
     * @return string|null
     */
    private static function chapter(\cm_info $cm, int $chapterid): ?string {
        global $DB;
        if ($cm->modname !== 'book' || $chapterid <= 0) {
            return null;
        }
        $key = "{$cm->instance}-{$chapterid}";
        if (!array_key_exists($key, self::$chapters)) {
            $record = $DB->get_record('book_chapters', ['id' => $chapterid, 'bookid' => $cm->instance], 'id, title, hidden');
            self::$chapters[$key] = $record && !$record->hidden ? $record->title : null;
        }
        return self::$chapters[$key];
    }

    /**
     * Forgets the chapters, for tests.
     */
    public static function reset_caches(): void {
        self::$chapters = [];
    }
}
