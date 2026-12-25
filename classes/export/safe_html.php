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
 * Reduces the HTML of a note to what a file needs.
 *
 * The PDF library loads images and styles by itself, from the disk of the server and from other hosts. That is why only
 * known elements without attributes get through, and links to web pages.
 *
 * @package    mod_studynote
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class safe_html {
    /** @var string[] Elements that stay */
    private const ELEMENTS = [
        'p', 'br', 'b', 'strong', 'i', 'em', 'u', 's', 'sub', 'sup', 'ul', 'ol', 'li', 'a', 'blockquote', 'code', 'pre', 'h1', 'h2',
        'h3', 'h4', 'h5', 'h6', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'hr',
    ];

    /** @var string[] Elements that go with their content */
    private const DROPPED = ['script', 'style', 'iframe', 'object', 'svg', 'math', 'head', 'title', 'audio', 'video'];

    /**
     * Parses HTML.
     *
     * @param string $html
     * @return \DOMNode The element around the content
     */
    public static function parse(string $html): \DOMNode {
        $document = new \DOMDocument();
        $before = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><body><div>' . $html . '</div></body>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($before);
        return $document->getElementsByTagName('div')->item(0);
    }

    /**
     * Whether an element and its content are left out.
     *
     * @param \DOMNode $node
     * @return bool
     */
    public static function is_dropped(\DOMNode $node): bool {
        return in_array(strtolower($node->nodeName), self::DROPPED, true)
            || !in_array($node->nodeType, [XML_ELEMENT_NODE, XML_TEXT_NODE, XML_CDATA_SECTION_NODE, XML_ENTITY_REF_NODE], true);
    }

    /**
     * Address of a link, empty unless it leads to a web page.
     *
     * @param \DOMElement $link
     * @return string
     */
    public static function href(\DOMElement $link): string {
        $href = trim($link->getAttribute('href'));
        return preg_match('~^https?://~i', $href) ? $href : '';
    }

    /**
     * Rebuilds HTML from the allowed parts.
     *
     * @param string $html
     * @return string
     */
    public static function reduce(string $html): string {
        return self::children(self::parse($html));
    }

    /**
     * Rebuilds the content of an element.
     *
     * @param \DOMNode $parent
     * @return string
     */
    private static function children(\DOMNode $parent): string {
        $result = '';
        foreach ($parent->childNodes as $node) {
            $result .= self::is_dropped($node) ? '' : self::node($node);
        }
        return $result;
    }

    /**
     * Rebuilds one node.
     *
     * @param \DOMNode $node
     * @return string
     */
    private static function node(\DOMNode $node): string {
        if (!$node instanceof \DOMElement) {
            return s($node->nodeValue);
        }
        $name = strtolower($node->nodeName);
        $content = self::children($node);
        if (!in_array($name, self::ELEMENTS, true)) {
            return $name === 'div' ? "<p>{$content}</p>" : $content;
        }
        if ($name === 'br' || $name === 'hr') {
            return "<{$name} />";
        }
        if ($name === 'a') {
            $href = self::href($node);
            return $href === '' ? $content : '<a href="' . s($href) . '">' . $content . '</a>';
        }
        return "<{$name}>{$content}</{$name}>";
    }
}
