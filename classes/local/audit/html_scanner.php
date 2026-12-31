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

namespace tool_semesterprep\local\audit;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * Looks for barriers in the HTML of a text, and collects its addresses.
 *
 * It judges only what is certain from the text itself. Colours are compared when they are set in the text; styles of
 * the theme are not known here.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class html_scanner {
    /** @var int longest link text in bytes that can be a vague one */
    private const MAX_VAGUE = 400;

    /** @var string background of a theme without own colours */
    private const PAGE_BACKGROUND = '#ffffff';

    /** @var string text colour of a theme without own colours */
    private const PAGE_TEXT = '#1d2125';

    /** @var array elements and the attribute with their address */
    private const ADDRESSES = [
        'a' => 'href', 'img' => 'src', 'iframe' => 'src', 'video' => 'src', 'audio' => 'src', 'source' => 'src',
        'embed' => 'src',
    ];

    /** @var string[] link texts that say nothing, lower case */
    private array $vague;

    /** @var array faults of the present text */
    private array $faults;

    /** @var array numbers of things looked at in the present text */
    private array $counts;

    /**
     * Constructor.
     */
    public function __construct() {
        $words = get_string('vaguelinks', 'tool_semesterprep') . ',' . get_config('tool_semesterprep', 'vaguelinks');
        $this->vague = array_filter(array_map([$this, 'normalise'], explode(',', $words)));
    }

    /**
     * Scans one text.
     *
     * @param string $html content
     * @return array 'faults' => fault => list of values, 'counts' => thing => number, 'links' => addresses
     */
    public function scan(string $html): array {
        $this->faults = ['imagealt' => [], 'headingorder' => [], 'emptylinks' => [], 'linktext' => [], 'contrast' => []];
        $this->counts = ['images' => 0, 'headings' => 0, 'links' => 0, 'colours' => 0];
        $document = new DOMDocument();
        $before = libxml_use_internal_errors(true);
        // Without the declaration the parser takes the text for Latin-1.
        $document->loadHTML('<?xml encoding="utf-8"?><div>' . $html . '</div>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($before);
        $links = [];
        $level = 0;
        foreach ($this->elements($document) as $element) {
            $name = strtolower($element->nodeName);
            if (isset(self::ADDRESSES[$name]) && trim($element->getAttribute(self::ADDRESSES[$name])) !== '') {
                $links[] = trim($element->getAttribute(self::ADDRESSES[$name]));
            }
            if ($name === 'img') {
                $this->check_image($element);
            } else if ($name === 'a' && $element->hasAttribute('href')) {
                $this->check_link($element);
            } else if (preg_match('/^h[1-6]$/', $name)) {
                $level = $this->check_heading($element, $level);
            }
        }
        $root = $document->getElementsByTagName('div')->item(0);
        if ($root) {
            $this->check_colours($root, ['fg' => null, 'bg' => null, 'size' => 16.0, 'bold' => false]);
        }
        return ['faults' => $this->faults, 'counts' => $this->counts, 'links' => array_values(array_unique($links))];
    }

    /**
     * All elements below a node, in the order of the text.
     *
     * Not getElementsByTagName(): up to PHP 8.2 it starts from the beginning for each element.
     *
     * @param DOMNode $top node
     * @return \Generator
     */
    private function elements(DOMNode $top): \Generator {
        $node = $top->firstChild;
        while ($node) {
            if ($node instanceof DOMElement) {
                yield $node;
            }
            $next = $node->firstChild;
            while (!$next && $node && !$node->isSameNode($top)) {
                $next = $node->nextSibling;
                $node = $node->parentNode;
            }
            $node = $next;
        }
    }

    /**
     * Beginning of the text of an element.
     *
     * @param DOMNode $node element
     * @return string
     */
    private function excerpt(DOMNode $node): string {
        return mb_strcut(ltrim($node->textContent), 0, 2000, 'UTF-8');
    }

    /**
     * Pictures need the attribute "alt". An empty one is fine: it says that the picture is only decoration.
     *
     * @param DOMElement $image picture
     */
    private function check_image(DOMElement $image): void {
        $this->counts['images']++;
        $named = $image->hasAttribute('alt') || trim($image->getAttribute('aria-label')) !== '';
        $decoration = in_array($image->getAttribute('role'), ['presentation', 'none'])
            || $image->getAttribute('aria-hidden') === 'true';
        if (!$named && !$decoration) {
            $source = $image->getAttribute('src');
            $file = str_starts_with($source, 'data:') ? '' : rawurldecode(basename((string) strtok($source, '?')));
            $this->faults['imagealt'][] = ['file' => $file === '' ? '-' : $file];
        }
    }

    /**
     * Links need a text, and one that says where they lead.
     *
     * @param DOMElement $link link
     */
    private function check_link(DOMElement $link): void {
        $this->counts['links']++;
        $name = $this->accessible_name($link);
        if ($name === '') {
            $this->faults['emptylinks'][] = ['url' => $link->getAttribute('href')];
        } else if (in_array($this->normalise($name), $this->vague, true)) {
            $this->faults['linktext'][] = ['text' => $name, 'url' => $link->getAttribute('href')];
        }
    }

    /**
     * What a screen reader says for a link.
     *
     * @param DOMElement $link link
     * @return string
     */
    private function accessible_name(DOMElement $link): string {
        foreach (['aria-label', 'aria-labelledby'] as $attribute) {
            if (trim($link->getAttribute($attribute)) !== '') {
                return trim($link->getAttribute($attribute));
            }
        }
        $name = $link->textContent;
        foreach ($this->elements($link) as $child) {
            $name .= ' ' . $child->getAttribute('alt') . ' ' . $child->getAttribute('aria-label');
        }
        $name = trim(preg_replace('/[\s\x{00A0}\x{200B}]+/u', ' ', $name) ?? '');
        return $name !== '' ? $name : trim($link->getAttribute('title'));
    }

    /**
     * Headings go down one level at a time.
     *
     * The first one is free, because the title of the activity comes before it and differs between themes.
     *
     * @param DOMElement $heading heading
     * @param int $before level of the heading before, 0 for none
     * @return int level of this heading
     */
    private function check_heading(DOMElement $heading, int $before): int {
        $this->counts['headings']++;
        $level = (int) substr($heading->nodeName, 1);
        if ($before && $level > $before + 1) {
            $this->faults['headingorder'][] = ['from' => "H$before", 'to' => "H$level", 'text' => $this->excerpt($heading)];
        }
        return $level;
    }

    /**
     * Compares text and background wherever the text sets one of them.
     *
     * @param DOMNode $node element
     * @param array $style colours, size in pixels and weight that apply here; a colour is null if it is that of the page,
     *                     and false if it cannot be known, for example with a picture behind the text
     */
    private function check_colours(DOMNode $node, array $style): void {
        foreach ($node->childNodes as $child) {
            if (!$child instanceof DOMElement) {
                continue;
            }
            $own = $this->read_style($child, $style);
            if ($this->has_own_text($child) && ($own['fg'] !== null || $own['bg'] !== null)) {
                $this->compare($child, $own);
            }
            $this->check_colours($child, $own);
        }
    }

    /**
     * Compares the colours of one element.
     *
     * @param DOMElement $element element with text
     * @param array $style see check_colours()
     */
    private function compare(DOMElement $element, array $style): void {
        if ($style['fg'] === false || $style['bg'] === false) {
            return;
        }
        $this->counts['colours']++;
        $foreground = $style['fg'] ?? colour::parse(self::PAGE_TEXT);
        $background = $style['bg'] ?? colour::parse(self::PAGE_BACKGROUND);
        $ratio = colour::contrast($foreground, $background);
        // WCAG 2.2: large text is 24 pixels, or 18.66 pixels in bold.
        $large = $style['size'] >= 24 || ($style['bold'] && $style['size'] >= 18.66);
        if ($ratio < ($large ? 3 : 4.5)) {
            $this->faults['contrast'][] = [
                'text' => $this->excerpt($element),
                // Cut and not rounded: 4.49 is not enough and must not be shown as 4.5.
                'ratio' => number_format(floor($ratio * 10) / 10, 1, '.', ''),
                'needed' => $large ? '3.0' : '4.5',
            ];
        }
    }

    /**
     * Does the element itself hold text, not only its children?
     *
     * @param DOMElement $element element
     * @return bool
     */
    private function has_own_text(DOMElement $element): bool {
        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMText && trim($child->textContent, " \t\n\r\0\x0B\u{A0}") !== '') {
                return true;
            }
        }
        return false;
    }

    /**
     * Style of an element, starting with what it takes over from its parent.
     *
     * @param DOMElement $element element
     * @param array $style style of the parent
     * @return array
     */
    private function read_style(DOMElement $element, array $style): array {
        $name = strtolower($element->nodeName);
        if (in_array($name, ['b', 'strong', 'th']) || preg_match('/^h[1-6]$/', $name)) {
            $style['bold'] = true;
        }
        if ($name === 'font' && $element->getAttribute('color') !== '') {
            $style['fg'] = colour::parse($element->getAttribute('color')) ?? false;
        }
        foreach (explode(';', $element->getAttribute('style')) as $declaration) {
            [$property, $value] = array_pad(explode(':', $declaration, 2), 2, '');
            $value = trim(str_ireplace('!important', '', $value));
            match (strtolower(trim($property))) {
                'color' => $style['fg'] = $this->read_colour($value, $style['fg']),
                'background', 'background-color' => $style['bg'] = $this->read_colour($value, $style['bg']),
                'background-image' => $style['bg'] = $value === 'none' ? $style['bg'] : false,
                'font-size' => $style['size'] = $this->read_size($value, $style['size']),
                'font-weight' => $style['bold'] = $value === 'bold' || $value === 'bolder' || (int) $value >= 700,
                default => null,
            };
        }
        return $style;
    }

    /**
     * Reads a colour.
     *
     * @param string $value value of the style
     * @param array|false|null $inherited colour of the parent
     * @return array|false|null
     */
    private function read_colour(string $value, $inherited) {
        if ($value === '' || in_array(strtolower($value), ['inherit', 'transparent', 'none', 'unset', 'currentcolor'])) {
            return $inherited;
        }
        return colour::parse($value) ?? false;
    }

    /**
     * Reads a font size.
     *
     * @param string $value value of the style
     * @param float $inherited size of the parent in pixels
     * @return float pixels
     */
    private function read_size(string $value, float $inherited): float {
        if (!preg_match('/^(\d*\.?\d+)(px|pt|em|rem|%)$/i', $value, $part)) {
            return $inherited;
        }
        $number = (float) $part[1];
        return match (strtolower($part[2])) {
            'pt' => $number * 4 / 3,
            'em' => $number * $inherited,
            'rem' => $number * 16,
            '%' => $number / 100 * $inherited,
            default => $number,
        };
    }

    /**
     * Form in which link texts are compared: lower case, without punctuation around it.
     *
     * @param string $text text
     * @return string
     */
    private function normalise(string $text): string {
        if (strlen($text) > self::MAX_VAGUE) {
            return '';
        }
        $text = \core_text::strtolower($text);
        return preg_replace('/^[\s\p{P}\p{S}]+|[\s\p{P}\p{S}]+$/u', '', $text) ?? '';
    }
}
