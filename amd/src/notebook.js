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
 * Page with all own notes. It shows changes that were made in the drawer.
 *
 * @module     mod_studynote/notebook
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Fragment from 'core/fragment';
import Notification from 'core/notification';
import Pending from 'core/pending';
import Templates from 'core/templates';

/**
 * Starts the page.
 */
export const init = () => {
    const page = document.querySelector('[data-region="mod_studynote-page"]');
    const list = page.querySelector('[data-region="mod_studynote-list"]');
    let timer = 0;
    document.addEventListener('mod_studynote:changed', () => {
        clearTimeout(timer);
        const pending = new Pending('mod_studynote/notebook:refresh');
        timer = setTimeout(() => {
            Fragment.loadFragment('mod_studynote', 'notebook', Number(page.dataset.contextid), {page: page.dataset.page})
                .then((html, js) => Templates.replaceNodeContents(list, html, js))
                .catch(Notification.exception);
        }, 300);
        // The request has its own pending state in core/ajax.
        setTimeout(() => pending.resolve(), 400);
    });
};
