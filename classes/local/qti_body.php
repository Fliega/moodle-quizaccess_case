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

namespace quizaccess_case\local;

use DOMElement;
use DOMNode;
use DOMText;

/**
 * Turns the body of a QTI item or stimulus into clean HTML, and collects its files and interactions on the way.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qti_body {
    /** Elements that are taken over. */
    private const TAGS = [
        'a', 'abbr', 'b', 'blockquote', 'br', 'caption', 'cite', 'code', 'col', 'colgroup', 'dd', 'div', 'dl', 'dt', 'em',
        'figcaption', 'figure', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'hr', 'i', 'li', 'ol', 'p', 'pre', 'q', 'small', 'span',
        'strong', 'sub', 'sup', 'table', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr', 'ul',
    ];
    /** Attributes that are taken over. */
    private const ATTRIBUTES = ['alt', 'class', 'colspan', 'dir', 'href', 'id', 'lang', 'rowspan', 'scope', 'title'];
    /** Elements that are left out with everything inside. */
    private const SKIPPED = [
        'script', 'style', 'stylesheet', 'rubricblock', 'feedbackblock', 'feedbackinline', 'modalfeedback', 'templateblock',
        'templateinline', 'cataloginfo', 'assessmentstimulusref', 'head',
    ];

    /** @var DOMElement[] Interactions in the order of the text */
    public array $interactions = [];
    /** @var array<string, string> Files: name in the exhibit => name in the package */
    public array $files = [];
    /** @var array<string, string> PDF files: name in the exhibit => name in the package */
    public array $documents = [];
    /** @var string[] Pages of the package that are shown as part of this text */
    public array $passages = [];
    /** @var bool Whether a formula could only be taken over as text */
    public bool $formulas = false;

    /**
     * Constructor.
     *
     * @param qti_package $package
     * @param string $path File in the package
     */
    public function __construct(
        /** @var qti_package Package */
        private qti_package $package,
        /** @var string File in the package */
        private string $path
    ) {
    }

    /**
     * Name of an element without prefix and hyphens. QTI 3 writes qti-item-body, QTI 2 itemBody.
     *
     * @param DOMNode $node
     * @return string
     */
    public static function name(DOMNode $node): string {
        return str_replace('-', '', preg_replace('/^qti-/', '', strtolower((string) $node->localName)));
    }

    /**
     * Value of an attribute, in the spelling of QTI 2 or QTI 3.
     *
     * @param DOMElement $node
     * @param string $name Spelling of QTI 3
     * @return string
     */
    public static function attribute(DOMElement $node, string $name): string {
        $old = lcfirst(str_replace(' ', '', ucwords(str_replace('-', ' ', $name))));
        return $node->hasAttribute($name) ? $node->getAttribute($name) : $node->getAttribute($old);
    }

    /**
     * Clean HTML of everything inside an element.
     *
     * @param DOMNode $node
     * @return string
     */
    public function html(DOMNode $node): string {
        return trim(clean_text($this->children($node), FORMAT_HTML));
    }

    /**
     * HTML of the children.
     *
     * @param DOMNode $node
     * @return string
     */
    private function children(DOMNode $node): string {
        $html = '';
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMText) {
                $html .= s($child->data);
            } else if ($child instanceof DOMElement) {
                $html .= $this->element($child);
            }
        }
        return $html;
    }

    /**
     * HTML of an element.
     *
     * @param DOMElement $node
     * @return string
     */
    private function element(DOMElement $node): string {
        $name = self::name($node);
        if (in_array($name, self::SKIPPED, true)) {
            return '';
        }
        if (substr($name, -11) === 'interaction') {
            $this->interactions[] = $node;
            return $name === 'textentryinteraction' ? ' _____ ' : '';
        }
        if ($name === 'math') {
            return $this->formula($node);
        }
        if (in_array($name, ['img', 'object', 'audio', 'video', 'source', 'include'], true)) {
            return $this->file($node, $name);
        }
        $inner = $this->children($node);
        if (!in_array($name, self::TAGS, true)) {
            return $inner;
        }
        $attributes = '';
        foreach (self::ATTRIBUTES as $attribute) {
            if ($node->hasAttribute($attribute)) {
                $attributes .= " $attribute=\"" . s($node->getAttribute($attribute)) . '"';
            }
        }
        return in_array($name, ['br', 'hr', 'col'], true) ? "<$name$attributes>" : "<$name$attributes>$inner</$name>";
    }

    /**
     * A formula. The TeX source is used when the package has one.
     *
     * @param DOMElement $node
     * @return string
     */
    private function formula(DOMElement $node): string {
        foreach ($node->getElementsByTagNameNS('*', 'annotation') as $annotation) {
            if (stripos($annotation->getAttribute('encoding'), 'tex') !== false) {
                return '\(' . s(trim($annotation->textContent)) . '\)';
            }
        }
        $this->formulas = true;
        return s(trim(preg_replace('/\s+/', ' ', $node->textContent)));
    }

    /**
     * A picture, sound, film, PDF file or page of the package.
     *
     * @param DOMElement $node
     * @param string $name
     * @return string
     */
    private function file(DOMElement $node, string $name): string {
        $reference = $node->getAttribute($name === 'object' ? 'data' : ($name === 'include' ? 'href' : 'src'));
        $path = $this->package->resolve($this->path, $reference);
        if ($path === null) {
            return $this->children($node);
        }
        $type = mimeinfo('type', $path);
        if ($type === 'text/html' || $type === 'application/xhtml+xml') {
            $this->passages[] = $path;
            return '';
        }
        $short = clean_param(basename($path), PARAM_FILE);
        while (isset($this->files[$short]) && $this->files[$short] !== $path) {
            $short = 'x' . $short;
        }
        if ($type === 'application/pdf') {
            $this->documents[$short] = $path;
            return '';
        }
        $kind = explode('/', $type)[0];
        // An SVG file can carry scripts, but Moodle never sends one in a way that runs them.
        if (!in_array($kind, ['image', 'audio', 'video'], true)) {
            return $this->children($node);
        }
        $this->files[$short] = $path;
        $url = '@@PLUGINFILE@@/' . rawurlencode($short);
        if ($kind === 'image') {
            $alt = $node->getAttribute('alt') ?: trim($node->textContent);
            return '<img src="' . $url . '" alt="' . s($alt) . '" class="img-fluid">';
        }
        return "<$kind controls=\"true\"><source src=\"$url\"></$kind>";
    }
}
