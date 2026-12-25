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

use mod_studynote\event\feedback_given;

/**
 * Shared notes for teachers. Every query here asks for shared notes only, whoever runs it, administrators included.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class grading {
    /**
     * SQL for the learners the current user may review: active in the course, able to write notes, and in a group the
     * user has access to. With separate groups, a teacher without a group sees nobody.
     *
     * @param notebook $notebook
     * @param bool $activegroup Follow the group chosen on the page
     * @return array SQL and parameters
     */
    private static function learners_sql(notebook $notebook, bool $activegroup): array {
        global $CFG;
        require_once($CFG->libdir . '/grouplib.php');
        $groups = 0;
        $chosen = $activegroup ? (int) groups_get_activity_group($notebook->cm, true) : 0;
        if ($chosen) {
            $groups = $chosen;
        } else if (
            groups_get_activity_groupmode($notebook->cm, $notebook->course) == SEPARATEGROUPS
            && !has_capability('moodle/site:accessallgroups', $notebook->context)
        ) {
            $groups = array_map('intval', array_keys(groups_get_activity_allowed_groups($notebook->cm) ?: []));
            if (!$groups) {
                return ['SELECT id FROM {user} WHERE 1 = 0', []];
            }
        }
        return get_enrolled_sql($notebook->context, 'mod/studynote:addnote', $groups, true);
    }

    /**
     * Whether the current user may review a learner.
     *
     * @param notebook $notebook
     * @param int $userid
     * @return bool
     */
    public static function can_review(notebook $notebook, int $userid): bool {
        global $DB;
        [$sql, $params] = self::learners_sql($notebook, false);
        return $DB->record_exists_sql("SELECT 1 FROM {user} u JOIN ({$sql}) l ON l.id = u.id WHERE u.id = :reviewid", $params + [
            'reviewid' => $userid,
        ]);
    }

    /**
     * One shared note that the current user may review.
     *
     * @param notebook $notebook
     * @param int $entryid
     * @return \stdClass
     */
    public static function get_shared(notebook $notebook, int $entryid): \stdClass {
        global $DB;
        $conditions = ['id' => $entryid, 'studynoteid' => $notebook->id, 'isshared' => 1];
        $entry = $DB->get_record('studynote_entries', $conditions, '*', MUST_EXIST);
        if (!self::can_review($notebook, (int) $entry->userid)) {
            throw new \moodle_exception('error:notreviewable', 'mod_studynote');
        }
        return $entry;
    }

    /**
     * SQL for the review queue.
     *
     * @param notebook $notebook
     * @param \stdClass $filter userid, section (null for all, -1 for the course itself) and status
     * @return array FROM and WHERE, and parameters
     */
    private static function queue_sql(notebook $notebook, \stdClass $filter): array {
        global $DB;
        [$learners, $params] = self::learners_sql($notebook, true);
        $where = ['e.studynoteid = :studynoteid', 'e.isshared = 1'];
        $params['studynoteid'] = $notebook->id;
        if ($filter->userid) {
            $where[] = 'e.userid = :filteruserid';
            $params['filteruserid'] = $filter->userid;
        }
        if ($filter->section !== null) {
            $cmids = $filter->section < 0 ? [0] : (get_fast_modinfo($notebook->course)->get_sections()[$filter->section] ?? []);
            [$insql, $inparams] = $DB->get_in_or_equal($cmids, SQL_PARAMS_NAMED, 'cm', true, -1);
            $where[] = "e.cmid {$insql}";
            $params += $inparams;
        }
        if ($filter->status !== 'all') {
            $where[] = $filter->status === 'done' ? 'f.id IS NOT NULL' : 'f.id IS NULL';
        }
        $sql = "FROM {studynote_entries} e
                JOIN ({$learners}) l ON l.id = e.userid
                JOIN {user} u ON u.id = e.userid
           LEFT JOIN {studynote_feedback} f ON f.entryid = e.id
               WHERE " . implode(' AND ', $where);
        return [$sql, $params];
    }

    /**
     * Shared notes, sorted by learner and time.
     *
     * @param notebook $notebook
     * @param \stdClass $filter See queue_sql()
     * @param int $page
     * @param int $perpage
     * @return array Notes with the names of the learners, and the number of all notes
     */
    public static function queue(notebook $notebook, \stdClass $filter, int $page, int $perpage): array {
        global $DB;
        [$sql, $params] = self::queue_sql($notebook, $filter);
        $userfields = \core_user\fields::for_userpic()->get_sql('u', false, 'user', 'userpicid', false)->selects;
        $select = "SELECT e.*, f.commenttext, f.commentformat, f.timemodified AS feedbacktime, {$userfields} ";
        $order = ' ORDER BY u.lastname, u.firstname, u.id, e.timecreated, e.id';
        $entries = $DB->get_records_sql($select . $sql . $order, $params, $page * $perpage, $perpage);
        return [$entries, $DB->count_records_sql("SELECT COUNT(e.id) {$sql}", $params)];
    }

    /**
     * Learners with shared notes, for the filter.
     *
     * @param notebook $notebook
     * @return string[] Names by user id, not escaped
     */
    public static function learners(notebook $notebook): array {
        global $DB;
        [$sql, $params] = self::learners_sql($notebook, true);
        $names = \core_user\fields::for_name()->get_sql('u')->selects;
        $sql = "SELECT u.id {$names}
                  FROM {user} u
                  JOIN ({$sql}) l ON l.id = u.id
                 WHERE EXISTS (SELECT 1 FROM {studynote_entries} e
                                WHERE e.userid = u.id AND e.studynoteid = :studynoteid AND e.isshared = 1)
              ORDER BY u.lastname, u.firstname, u.id";
        return array_map(fn($user) => fullname($user), $DB->get_records_sql($sql, $params + ['studynoteid' => $notebook->id]));
    }

    /**
     * Number of shared notes on an activity that have no feedback yet.
     *
     * @param notebook $notebook
     * @param int $cmid
     * @return int
     */
    public static function count_waiting(notebook $notebook, int $cmid): int {
        global $DB;
        [$learners, $params] = self::learners_sql($notebook, false);
        $sql = "SELECT COUNT(e.id)
                  FROM {studynote_entries} e
                  JOIN ({$learners}) l ON l.id = e.userid
             LEFT JOIN {studynote_feedback} f ON f.entryid = e.id
                 WHERE e.studynoteid = :studynoteid AND e.isshared = 1 AND e.cmid = :cmid AND f.id IS NULL";
        return $DB->count_records_sql($sql, $params + ['studynoteid' => $notebook->id, 'cmid' => $cmid]);
    }

    /**
     * Stores the comment on a shared note. An empty text deletes it.
     *
     * @param notebook $notebook
     * @param int $entryid
     * @param string $text Plain text
     */
    public static function save_feedback(notebook $notebook, int $entryid, string $text): void {
        global $DB, $USER;
        $entry = self::get_shared($notebook, $entryid);
        $text = trim($text);
        if (\core_text::strlen($text) > notes::MAX_QUOTE) {
            throw new \moodle_exception('error:toolong', 'mod_studynote');
        }
        if ($text === '') {
            $DB->delete_records('studynote_feedback', ['entryid' => $entry->id]);
            return;
        }
        $time = \core\di::get(\core\clock::class)->time();
        $record = (object) [
            'entryid' => $entry->id,
            'graderid' => $USER->id,
            'commenttext' => $text,
            'commentformat' => FORMAT_PLAIN,
            'timemodified' => $time,
        ];
        $oldid = $DB->get_field('studynote_feedback', 'id', ['entryid' => $entry->id]);
        if ($oldid) {
            $record->id = $oldid;
            $DB->update_record('studynote_feedback', $record);
        } else {
            $record->timecreated = $time;
            $DB->insert_record('studynote_feedback', $record);
        }
        feedback_given::for_entry($notebook, $entry)->trigger();
    }

    /**
     * Grades of learners.
     *
     * @param notebook $notebook
     * @param int[] $userids
     * @return array Grades by user id
     */
    public static function grades(notebook $notebook, array $userids): array {
        global $DB;
        if (!$userids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $where = "studynoteid = :studynoteid AND userid {$insql}";
        $params['studynoteid'] = $notebook->id;
        return $DB->get_records_select_menu('studynote_grades', $where, $params, '', 'userid, grade');
    }

    /**
     * Grades a learner and tells the gradebook.
     *
     * @param notebook $notebook
     * @param int $userid
     * @param float|null $grade Null removes the grade
     */
    public static function save_grade(notebook $notebook, int $userid, ?float $grade): void {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/mod/studynote/lib.php');
        if (!self::can_review($notebook, $userid)) {
            throw new \moodle_exception('error:notreviewable', 'mod_studynote');
        }
        self::check_grade($notebook, $grade);
        $key = ['studynoteid' => $notebook->id, 'userid' => $userid];
        $record = (object) ($key + [
            'graderid' => $USER->id,
            'grade' => $grade,
            'timemodified' => \core\di::get(\core\clock::class)->time(),
        ]);
        $oldid = $DB->get_field('studynote_grades', 'id', $key);
        if ($oldid) {
            $record->id = $oldid;
            $DB->update_record('studynote_grades', $record);
        } else {
            $DB->insert_record('studynote_grades', $record);
        }
        studynote_update_grades($notebook->activity, $userid);
    }

    /**
     * Refuses a grade outside of the range or the scale.
     *
     * @param notebook $notebook
     * @param float|null $grade
     */
    private static function check_grade(notebook $notebook, ?float $grade): void {
        $max = (int) $notebook->activity->grade;
        if ($max === 0) {
            throw new \moodle_exception('error:nograding', 'mod_studynote');
        }
        if ($grade === null) {
            return;
        }
        $valid = $max > 0
            ? $grade >= 0 && $grade <= $max
            : array_key_exists((int) $grade, make_grades_menu($max)) && floor($grade) === $grade;
        if (!$valid) {
            throw new \moodle_exception('error:invalidgrade', 'mod_studynote');
        }
    }
}
