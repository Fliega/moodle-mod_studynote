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
 * Reflection prompts that teachers attach to activities.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class prompts {
    /**
     * Prompt for one activity.
     *
     * @param int $studynoteid
     * @param int $cmid
     * @return \stdClass|null
     */
    public static function get(int $studynoteid, int $cmid): ?\stdClass {
        global $DB;
        if (!$cmid) {
            return null;
        }
        return $DB->get_record('studynote_prompts', ['studynoteid' => $studynoteid, 'cmid' => $cmid]) ?: null;
    }

    /**
     * All prompts of a notebook.
     *
     * @param int $studynoteid
     * @return \stdClass[] By course module id
     */
    public static function all(int $studynoteid): array {
        global $DB;
        return $DB->get_records('studynote_prompts', ['studynoteid' => $studynoteid], 'cmid', 'cmid, prompttext, promptformat');
    }

    /**
     * Stores a prompt. An empty text deletes it.
     *
     * @param notebook $notebook
     * @param \cm_info $cm
     * @param string $text
     * @param int $format
     */
    public static function save(notebook $notebook, \cm_info $cm, string $text, int $format): void {
        global $DB;
        $key = ['studynoteid' => $notebook->id, 'cmid' => (int) $cm->id];
        if (notes::is_blank($text)) {
            $DB->delete_records('studynote_prompts', $key);
            return;
        }
        $record = (object) ($key + [
            'prompttext' => $text,
            'promptformat' => $format,
            'timemodified' => \core\di::get(\core\clock::class)->time(),
        ]);
        $old = self::get($notebook->id, (int) $cm->id);
        if ($old) {
            $record->id = $old->id;
            $DB->update_record('studynote_prompts', $record);
        } else {
            $DB->insert_record('studynote_prompts', $record);
        }
    }

    /**
     * Activities that can have a prompt: those the current user can open, except study notebooks.
     *
     * @param notebook $notebook
     * @return \cm_info[] By course module id, in the order of the course
     */
    public static function targets(notebook $notebook): array {
        $modinfo = get_fast_modinfo($notebook->course);
        $targets = [];
        foreach ($modinfo->get_sections() as $cmids) {
            foreach ($cmids as $cmid) {
                $cm = $modinfo->get_cm($cmid);
                if ($cm->uservisible && $cm->url && !in_array($cm->modname, ['studynote', 'subsection'], true)) {
                    $targets[(int) $cm->id] = $cm;
                }
            }
        }
        return $targets;
    }

    /**
     * A prompt as HTML.
     *
     * @param notebook $notebook
     * @param \stdClass $prompt
     * @return string
     */
    public static function format(notebook $notebook, \stdClass $prompt): string {
        return format_text($prompt->prompttext, (int) $prompt->promptformat, ['context' => $notebook->context]);
    }
}
