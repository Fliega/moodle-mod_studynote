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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/pdflib.php');

/**
 * Study guide as a PDF, made with the library that comes with Moodle.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pdf_compiler {
    /** @var string Font with the letters of most languages, part of Moodle */
    private const FONT = 'freesans';

    /** @var \pdf Document */
    private readonly \pdf $pdf;

    /**
     * Constructor.
     *
     * @param study_guide $guide
     */
    public function __construct(
        /** @var study_guide Content */
        private readonly study_guide $guide,
    ) {
        $this->pdf = new \pdf();
    }

    /**
     * Makes the file.
     *
     * @return string
     */
    public function compile(): string {
        $title = get_string('studyguide', 'mod_studynote');
        $this->pdf->SetTitle("{$title}: {$this->guide->course}");
        $this->pdf->SetAuthor($this->guide->author);
        $this->pdf->SetCreator('Moodle');
        $this->pdf->setPrintHeader(false);
        $this->pdf->setFooterFont([self::FONT, '', 8]);
        $this->pdf->SetMargins(18, 18, 18);
        $this->pdf->SetFooterMargin(12);
        $this->pdf->SetAutoPageBreak(true, 20);
        $this->pdf->setRTL(right_to_left());
        $this->cover($title);
        if (!$this->guide->sections) {
            $this->html('<p>' . s(get_string('nonotes', 'mod_studynote')) . '</p>');
        }
        foreach ($this->guide->sections as $section) {
            $this->section($section);
        }
        if ($this->guide->sections) {
            $this->contents();
        }
        return $this->pdf->Output('', 'S');
    }

    /**
     * Title, course, name and date.
     *
     * @param string $title
     */
    private function cover(string $title): void {
        $this->pdf->AddPage();
        $this->pdf->Ln(40);
        $this->pdf->SetFont(self::FONT, 'B', 26);
        $this->pdf->MultiCell(0, 0, $title, 0, 'C');
        $this->pdf->Ln(6);
        $this->pdf->SetFont(self::FONT, '', 17);
        $this->pdf->MultiCell(0, 0, $this->guide->course, 0, 'C');
        $this->pdf->Ln(14);
        $this->pdf->SetFont(self::FONT, '', 12);
        $this->pdf->MultiCell(0, 0, $this->guide->author, 0, 'C');
        $this->pdf->MultiCell(0, 0, $this->guide->date, 0, 'C');
    }

    /**
     * One section of the course on a new page.
     *
     * @param array $section
     */
    private function section(array $section): void {
        $this->pdf->AddPage();
        $this->pdf->SetFont(self::FONT, 'B', 17);
        $this->pdf->Bookmark($section['name'], 0);
        $this->pdf->MultiCell(0, 0, $section['name'], 0, '');
        $this->pdf->Ln(3);
        foreach ($section['activities'] as $activity) {
            $this->activity($activity);
        }
    }

    /**
     * One activity with its notes.
     *
     * @param array $activity
     */
    private function activity(array $activity): void {
        if ($activity['name'] !== '') {
            // The heading must not stand alone at the end of a page.
            if ($this->pdf->GetY() > $this->pdf->getPageHeight() - 45) {
                $this->pdf->AddPage();
            }
            $this->pdf->SetFont(self::FONT, 'B', 13);
            $this->pdf->Bookmark($activity['name'], 1);
            $name = s($activity['name']);
            $this->html($activity['url'] === '' ? $name : '<a href="' . s($activity['url']) . '">' . $name . '</a>');
            $this->pdf->Ln(2);
        }
        foreach ($activity['notes'] as $note) {
            $this->note($note);
        }
    }

    /**
     * One note.
     *
     * @param array $note
     */
    private function note(array $note): void {
        $this->pdf->SetFont(self::FONT, '', 10);
        $head = '<span style="color:#5c636a;font-size:8pt">' . s($note['date']) . '</span>';
        if ($note['time'] !== '') {
            $label = '&#160;[' . s($note['time']) . ']&#160;';
            $link = '<a href="' . s($note['timeurl']) . '">' . $label . '</a>';
            $head .= '&#160;&#160;' . ($note['timeurl'] === '' ? $label : $link);
        }
        $this->html($head);
        if ($note['quote'] !== '') {
            $this->callout(nl2br(s($note['quote'])), '#6c757d', '#f1f3f5');
        }
        $this->html(safe_html::reduce($note['html']));
        if ($note['feedback'] !== '') {
            $label = '<b>' . s(get_string('instructorfeedback', 'mod_studynote')) . '</b><br />';
            $this->callout($label . nl2br(s($note['feedback'])), '#198754', '#edf7f1');
        }
        $this->pdf->Ln(4);
    }

    /**
     * A block with a coloured line at its side.
     *
     * @param string $html
     * @param string $line
     * @param string $background
     */
    private function callout(string $html, string $line, string $background): void {
        $this->html('<table cellpadding="5"><tr><td style="border-left:2px solid ' . $line . ';background-color:' . $background .
            '">' . $html . '</td></tr></table>');
        $this->pdf->Ln(1);
    }

    /**
     * Writes HTML that has been cleaned.
     *
     * @param string $html
     */
    private function html(string $html): void {
        $this->pdf->writeHTML($html, true, false, true, false, '');
    }

    /**
     * Table of contents after the cover.
     */
    private function contents(): void {
        $this->pdf->addTOCPage();
        $this->pdf->SetFont(self::FONT, 'B', 17);
        $this->pdf->MultiCell(0, 0, get_string('tableofcontents', 'mod_studynote'), 0, '');
        $this->pdf->Ln(4);
        $this->pdf->SetFont(self::FONT, '', 10);
        $this->pdf->addTOC(2, self::FONT, '.', get_string('tableofcontents', 'mod_studynote'));
        $this->pdf->endTOCPage();
    }
}
