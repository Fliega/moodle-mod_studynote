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

/**
 * Study guide as Markdown or plain text.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class text_compiler {
    /** @var string[] Characters around inline elements in Markdown */
    private const INLINE = ['b' => '**', 'strong' => '**', 'i' => '*', 'em' => '*', 'code' => "\x60", 's' => '~~'];

    /**
     * Constructor.
     *
     * @param study_guide $guide
     * @param bool $markdown False for plain text
     */
    public function __construct(
        /** @var study_guide Content */
        private readonly study_guide $guide,
        /** @var bool Whether to write Markdown */
        private readonly bool $markdown,
    ) {
    }

    /**
     * Makes the file.
     *
     * @return string
     */
    public function compile(): string {
        $lines = [
            $this->heading(1, get_string('studyguide', 'mod_studynote') . ': ' . $this->guide->course),
            $this->guide->author . ', ' . $this->guide->date,
        ];
        if (!$this->guide->sections) {
            $lines[] = get_string('nonotes', 'mod_studynote');
        }
        foreach ($this->guide->sections as $section) {
            $lines[] = $this->heading(2, $section['name']);
            foreach ($section['activities'] as $activity) {
                if ($activity['name'] !== '') {
                    $lines[] = $this->heading(3, $this->link($activity['name'], $activity['url']));
                }
                foreach ($activity['notes'] as $note) {
                    array_push($lines, ...$this->note($note));
                }
            }
        }
        return implode("\n\n", array_filter($lines, fn($line) => $line !== '')) . "\n";
    }

    /**
     * One note as blocks of text.
     *
     * @param array $note
     * @return string[]
     */
    private function note(array $note): array {
        $time = $note['time'] === '' ? '' : ' ' . $this->link("[{$note['time']}]", $note['timeurl']);
        $feedback = $note['feedback'];
        return [
            ($this->markdown ? "*{$note['date']}*" : $note['date']) . $time,
            self::quote($note['quote']),
            $this->markdown ? self::to_markdown($note['html']) : trim(html_to_text($note['html'], 0, true)),
            $feedback === '' ? '' : self::quote(get_string('instructorfeedback', 'mod_studynote') . ": {$feedback}"),
        ];
    }

    /**
     * A heading.
     *
     * @param int $level
     * @param string $text
     * @return string
     */
    private function heading(int $level, string $text): string {
        if ($this->markdown) {
            return str_repeat('#', $level) . ' ' . $text;
        }
        return $level === 1 ? \core_text::strtoupper($text) : "{$text}\n" . str_repeat('-', min(80, \core_text::strlen($text)));
    }

    /**
     * A link.
     *
     * @param string $text
     * @param string $url
     * @return string
     */
    private function link(string $text, string $url): string {
        if ($url === '') {
            return $text;
        }
        return $this->markdown ? '[' . addcslashes($text, '[]') . '](' . $url . ')' : "{$text} ({$url})";
    }

    /**
     * Text with a mark in front of each line.
     *
     * @param string $text
     * @return string
     */
    private static function quote(string $text): string {
        return $text === '' ? '' : preg_replace('/^/m', '> ', str_replace("\r", '', $text));
    }

    /**
     * Turns HTML into Markdown.
     *
     * @param string $html
     * @return string
     */
    public static function to_markdown(string $html): string {
        $text = self::children(safe_html::parse($html), 0);
        return trim(preg_replace(["/[ \t]+\n/", "/\n{3,}/"], ["\n", "\n\n"], $text));
    }

    /**
     * Content of an element.
     *
     * @param \DOMNode $parent
     * @param int $depth Depth in lists
     * @return string
     */
    private static function children(\DOMNode $parent, int $depth): string {
        $text = '';
        foreach ($parent->childNodes as $node) {
            if (safe_html::is_dropped($node)) {
                continue;
            }
            $text .= $node instanceof \DOMElement
                ? self::element($node, $depth)
                : preg_replace('/\s+/u', ' ', $node->nodeValue);
        }
        return $text;
    }

    /**
     * One element.
     *
     * @param \DOMElement $node
     * @param int $depth
     * @return string
     */
    private static function element(\DOMElement $node, int $depth): string {
        $name = strtolower($node->nodeName);
        if ($name === 'ul' || $name === 'ol') {
            return self::items($node, $depth) . ($depth ? '' : "\n");
        }
        $text = self::children($node, $depth);
        if (isset(self::INLINE[$name])) {
            $mark = trim($text) === '' ? '' : self::INLINE[$name];
            return $mark . $text . $mark;
        }
        if (preg_match('/^h([1-6])$/', $name, $match)) {
            return "\n\n" . str_repeat('#', min(6, (int) $match[1] + 3)) . ' ' . trim($text) . "\n\n";
        }
        return match ($name) {
            'br' => "  \n",
            'hr' => "\n\n---\n\n",
            'a' => safe_html::href($node) === '' ? $text : '[' . addcslashes($text, '[]') . '](' . safe_html::href($node) . ')',
            'blockquote' => "\n\n" . self::quote(trim($text)) . "\n\n",
            'p', 'div', 'pre', 'table', 'tr' => "\n\n" . trim($text) . "\n\n",
            'td', 'th' => trim($text) . ' | ',
            default => $text,
        };
    }

    /**
     * Items of a list.
     *
     * @param \DOMElement $list
     * @param int $depth
     * @return string
     */
    private static function items(\DOMElement $list, int $depth): string {
        $text = "\n";
        $number = 0;
        foreach ($list->childNodes as $item) {
            if (strtolower($item->nodeName) === 'li') {
                $mark = strtolower($list->nodeName) === 'ol' ? ++$number . '.' : '-';
                $text .= str_repeat('    ', $depth) . $mark . ' ' . trim(self::children($item, $depth + 1)) . "\n";
            }
        }
        return $text;
    }
}
