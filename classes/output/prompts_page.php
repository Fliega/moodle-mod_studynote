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

namespace mod_studynote\output;

use core\output\renderable;
use core\output\renderer_base;
use core\output\templatable;
use mod_studynote\local\notebook;
use mod_studynote\local\prompts;

/**
 * Activities of the course with their prompts.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class prompts_page implements renderable, templatable {
    /**
     * Constructor.
     *
     * @param notebook $notebook
     * @param \cm_info[] $targets See prompts::targets()
     */
    public function __construct(
        /** @var notebook Notebook */
        private readonly notebook $notebook,
        /** @var \cm_info[] Activities */
        private readonly array $targets,
    ) {
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $prompts = prompts::all($this->notebook->id);
        $sections = [];
        $page = new \moodle_url('/mod/studynote/prompts.php', ['id' => $this->notebook->cm->id]);
        foreach ($this->targets as $cmid => $cm) {
            $number = (int) $cm->sectionnum;
            $sections[$number] ??= ['name' => get_section_name($this->notebook->course, $number), 'activities' => []];
            $sections[$number]['activities'][] = [
                'name' => $cm->get_formatted_name(),
                'prompt' => isset($prompts[$cmid]) ? prompts::format($this->notebook, $prompts[$cmid]) : '',
                'url' => (new \moodle_url($page, ['cm' => $cmid]))->out(false),
            ];
        }
        return ['sections' => array_values($sections)];
    }
}
