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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/studynote/backup/moodle2/backup_studynote_stepslib.php');

/**
 * Backup of a study notebook.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_studynote_activity_task extends backup_activity_task {
    /**
     * There are no settings of its own.
     */
    protected function define_my_settings() {
    }

    /**
     * Steps of the backup.
     */
    protected function define_my_steps() {
        $this->add_step(new backup_studynote_activity_structure_step('studynote_structure', 'studynote.xml'));
    }

    /**
     * Makes links to the activity independent of the site.
     *
     * @param string $content
     * @return string
     */
    public static function encode_content_links($content) {
        global $CFG;
        $base = preg_quote($CFG->wwwroot, '/');
        $content = preg_replace("/({$base}\\/mod\\/studynote\\/index\\.php\\?id=)([0-9]+)/", '$@STUDYNOTEINDEX*$2@$', $content);
        return preg_replace("/({$base}\\/mod\\/studynote\\/view\\.php\\?id=)([0-9]+)/", '$@STUDYNOTEVIEWBYID*$2@$', $content);
    }
}
