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

use DOMDocument;
use moodle_exception;
use ZipArchive;

/**
 * Reads the files of a QTI package. A package comes from outside, so nothing is unpacked, and everything has a limit.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qti_package {
    /** Most files in a package. */
    public const MAX_FILES = 1000;
    /** Largest XML or HTML file in bytes. */
    public const MAX_TEXT = 2 * 1024 * 1024;
    /** Largest amount of data taken from one package in bytes. */
    public const MAX_TOTAL = 200 * 1024 * 1024;

    /** @var ZipArchive Package */
    private ZipArchive $zip;
    /** @var string[] Names of the files */
    private array $names = [];
    /** @var int Bytes read so far */
    private int $total = 0;

    /**
     * Opens a package.
     *
     * @param string $path
     */
    public function __construct(string $path) {
        $this->zip = new ZipArchive();
        if ($this->zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new moodle_exception('qti_nozip', 'quizaccess_case');
        }
        if ($this->zip->numFiles > self::MAX_FILES) {
            throw new moodle_exception('qti_toolarge', 'quizaccess_case');
        }
        for ($index = 0; $index < $this->zip->numFiles; $index++) {
            $name = (string) $this->zip->getNameIndex($index);
            if (substr($name, -1) !== '/') {
                $this->names[$name] = $name;
            }
        }
    }

    /**
     * Closes the package.
     */
    public function close(): void {
        $this->zip->close();
    }

    /**
     * Names of the XML files.
     *
     * @return string[]
     */
    public function xml_files(): array {
        return array_values(preg_grep('/\.xml$/i', $this->names));
    }

    /**
     * Name of a file that another file refers to.
     *
     * @param string $from File with the reference
     * @param string $reference
     * @return string|null Null if there is no such file in the package
     */
    public function resolve(string $from, string $reference): ?string {
        $reference = rawurldecode(preg_replace('/[?#].*$/', '', trim($reference)));
        if ($reference === '' || preg_match('~^([a-z][a-z0-9+.-]*:|//)~i', $reference)) {
            return null;
        }
        $parts = $reference[0] === '/' ? [] : array_slice(explode('/', $from), 0, -1);
        foreach (explode('/', ltrim($reference, '/')) as $part) {
            if ($part === '..') {
                array_pop($parts);
            } else if ($part !== '' && $part !== '.') {
                $parts[] = $part;
            }
        }
        return $this->names[implode('/', $parts)] ?? null;
    }

    /**
     * Content of a file.
     *
     * @param string $name
     * @param int $limit Largest size in bytes
     * @return string|null Null if it is missing or too large
     */
    public function read(string $name, int $limit = self::MAX_TOTAL): ?string {
        $stream = isset($this->names[$name]) ? $this->zip->getStream($name) : false;
        if (!$stream) {
            return null;
        }
        // The size in the directory of the archive can be a lie, so the real bytes are counted.
        $content = '';
        while (!feof($stream) && strlen($content) <= $limit) {
            $content .= (string) fread($stream, 65536);
            if ($this->total + strlen($content) > self::MAX_TOTAL) {
                fclose($stream);
                throw new moodle_exception('qti_toolarge', 'quizaccess_case');
            }
        }
        fclose($stream);
        $this->total += strlen($content);
        return strlen($content) > $limit ? null : $content;
    }

    /**
     * Reads an XML or HTML file.
     *
     * A document type can define entities that open files of the server or grow without end. Packages do not need one.
     *
     * @param string $name
     * @param bool $html
     * @return DOMDocument|null
     */
    public function document(string $name, bool $html = false): ?DOMDocument {
        $content = $this->read($name, self::MAX_TEXT);
        if ($content === null || trim($content) === '') {
            return null;
        }
        if (!$html && (stripos($content, '<!DOCTYPE') !== false || stripos($content, '<!ENTITY') !== false)) {
            return null;
        }
        $document = new DOMDocument();
        $before = libxml_use_internal_errors(true);
        $loaded = $html
            ? $document->loadHTML('<?xml encoding="UTF-8">' . $content, LIBXML_NONET)
            : !preg_match('/^(\xFE\xFF|\xFF\xFE|\x00)/', $content) && $document->loadXML($content, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($before);
        return $loaded && ($html || !$document->doctype) ? $document : null;
    }
}
