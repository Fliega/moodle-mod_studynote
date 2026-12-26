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

    /** @var string Font for scripts that the first one does not have, also part of Moodle */
    private const OTHER_FONT = 'freeserif';

    /** @var string Letters that only the second font has */
    private const OTHER_SCRIPTS = '/[\p{Arabic}\p{Thaana}\p{Gujarati}\p{Oriya}\p{Tamil}\p{Sinhala}\p{Thai}\p{Ethiopic}]/u';

    /** @var \pdf Document */
    private readonly \pdf $pdf;

    /** @var string Font of the document */
    private readonly string $font;

    /**
     * Constructor.
     *
     * @param study_guide $guide
     */
    public function __construct(
        /** @var study_guide Content */
        private readonly study_guide $guide,
    ) {
        global $CFG;
        $this->pdf = new \pdf();
        $font = self::FONT;
        if (!empty($CFG->pdfexportfont)) {
            $font = (string) array_key_first($this->pdf->get_export_fontlist());
        } else if (preg_match(self::OTHER_SCRIPTS, json_encode($guide, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE))) {
            $font = self::OTHER_FONT;
        }
        $this->font = $font;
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
        $this->pdf->setFooterFont([$this->font, '', 8]);
        if ($this->font !== self::FONT) {
            // The font that TCPDF takes for code has Latin letters only.
            $this->pdf->SetDefaultMonospacedFont($this->font);
        }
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
        $this->pdf->SetFont($this->font, 'B', 26);
        $this->pdf->MultiCell(0, 0, self::printable($title), 0, 'C');
        $this->pdf->Ln(6);
        $this->pdf->SetFont($this->font, '', 17);
        $this->pdf->MultiCell(0, 0, self::printable($this->guide->course), 0, 'C');
        $this->pdf->Ln(14);
        $this->pdf->SetFont($this->font, '', 12);
        $this->pdf->MultiCell(0, 0, self::printable($this->guide->author), 0, 'C');
        $this->pdf->MultiCell(0, 0, $this->guide->date, 0, 'C');
    }

    /**
     * One section of the course on a new page.
     *
     * @param array $section
     */
    private function section(array $section): void {
        $this->pdf->AddPage();
        $this->pdf->SetFont($this->font, 'B', 17);
        $this->pdf->Bookmark(self::printable($section['name']), 0);
        $this->pdf->MultiCell(0, 0, self::printable($section['name']), 0, '');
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
            $this->pdf->SetFont($this->font, 'B', 13);
            $this->pdf->Bookmark(self::printable($activity['name']), 1);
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
        $this->pdf->SetFont($this->font, '', 10);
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
        $this->pdf->writeHTML(self::printable($html), true, false, true, false, '');
    }

    /**
     * Table of contents after the cover.
     */
    private function contents(): void {
        $this->pdf->addTOCPage();
        $this->pdf->SetFont($this->font, 'B', 17);
        $this->pdf->MultiCell(0, 0, get_string('tableofcontents', 'mod_studynote'), 0, '');
        $this->pdf->Ln(4);
        $this->pdf->SetFont($this->font, '', 10);
        $this->pdf->addTOC(2, $this->font, '.', get_string('tableofcontents', 'mod_studynote'));
        $this->pdf->endTOCPage();
    }

    /**
     * Shows a box for emojis and for Chinese, Japanese and Korean characters without a font of the site. The fonts of Moodle do
     * not have them, and next to Arabic text the PDF library gives a warning.
     *
     * @param string $text Text or HTML
     * @return string
     */
    private static function printable(string $text): string {
        global $CFG;
        $missing = empty($CFG->pdfexportfont) ? '\x{3400}-\x{9FFF}\x{AC00}-\x{D7A3}\x{E000}-\x{F8FF}' : '';
        return preg_replace("/[{$missing}\\x{10000}-\\x{10FFFF}]/u", "\u{25A1}", $text) ?? $text;
    }
}
