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

use context_module;
use DOMDocument;
use DOMElement;
use mod_quiz\quiz_settings;
use moodle_exception;
use qformat_xml;
use stdClass;

/**
 * Makes exhibits and questions from a QTI 2.1, 2.2 or 3.0 package.
 *
 * Passages become exhibits: one exhibit for each set of passages that questions share, with one tab for each passage. Choice, gap,
 * number and essay items become questions of Moodle. Other interactions are reported and left out. The questions are written as
 * Moodle XML and go through the normal import, so they pass the same checks as any import.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qti_stimulus_importer {
    /** @var qti_package Package */
    private qti_package $package;
    /** @var array<string, array> Passages by file: title, html, files, documents */
    private array $passages = [];
    /** @var array[] Items: name, passages, xml */
    private array $items = [];
    /** @var string[] What could not be taken over */
    private array $problems = [];

    /**
     * Reads a package.
     *
     * @param string $path
     */
    public function __construct(string $path) {
        $this->package = new qti_package($path);
        try {
            $documents = [];
            foreach ($this->package->xml_files() as $name) {
                $document = $this->package->document($name);
                if ($document) {
                    $documents[$name] = $document;
                }
            }
            $shared = $this->sections($documents);
            foreach ($documents as $name => $document) {
                $kind = qti_body::name($document->documentElement);
                if ($kind === 'assessmentstimulus') {
                    $this->passage($name, $document);
                } else if ($kind === 'assessmentitem') {
                    $this->item($name, $document, $shared[$name] ?? []);
                }
            }
            $this->attach_files();
        } finally {
            $this->package->close();
        }
        if (!$this->items && !$this->passages) {
            throw new moodle_exception('qti_empty', 'quizaccess_case');
        }
    }

    /**
     * What could not be taken over.
     *
     * @return string[]
     */
    public function problems(): array {
        return array_values(array_unique($this->problems));
    }

    /**
     * First element with a name.
     *
     * @param DOMDocument|DOMElement $node
     * @param string $name Lower case without hyphens
     * @return DOMElement[]
     */
    private static function find($node, string $name): array {
        $result = [];
        foreach ($node->getElementsByTagName('*') as $element) {
            if (qti_body::name($element) === $name) {
                $result[] = $element;
            }
        }
        return $result;
    }

    /**
     * Texts of test sections. QTI 2.1 has no stimulus, so packages put a shared passage there.
     *
     * @param DOMDocument[] $documents
     * @return array<string, string[]> Passages by item file
     */
    private function sections(array $documents): array {
        $shared = [];
        foreach ($documents as $name => $document) {
            if (qti_body::name($document->documentElement) !== 'assessmenttest') {
                continue;
            }
            foreach (self::find($document, 'assessmentsection') as $number => $section) {
                $html = '';
                $body = new qti_body($this->package, $name);
                foreach ($section->childNodes as $child) {
                    if ($child instanceof DOMElement && qti_body::name($child) === 'rubricblock') {
                        $html .= $body->html($child);
                    }
                }
                if ($html === '' && !$body->documents && !$body->passages) {
                    continue;
                }
                $key = "$name#$number";
                $this->passages[$key] = $this->passage_data(qti_body::attribute($section, 'title'), $html, $body);
                foreach ($section->childNodes as $child) {
                    if ($child instanceof DOMElement && qti_body::name($child) === 'assessmentitemref') {
                        $item = $this->package->resolve($name, $child->getAttribute('href'));
                        if ($item !== null) {
                            $shared[$item][] = $key;
                        }
                    }
                }
            }
        }
        return $shared;
    }

    /**
     * Data of a passage. Pages of the package that it shows become passages of their own text.
     *
     * @param string $title
     * @param string $html
     * @param qti_body $body
     * @return array
     */
    private function passage_data(string $title, string $html, qti_body $body): array {
        foreach ($body->passages as $path) {
            $document = $this->package->document($path, true);
            if ($document) {
                $inner = new qti_body($this->package, $path);
                $html .= $inner->html($document->documentElement);
                $body->files += $inner->files;
                $body->documents += $inner->documents;
                $body->formulas = $body->formulas || $inner->formulas;
            }
        }
        if ($body->formulas) {
            $this->problems[] = get_string('qti_formula', 'quizaccess_case', $title);
        }
        return ['title' => $title, 'html' => $html, 'files' => $body->files, 'documents' => $body->documents];
    }

    /**
     * Reads a stimulus.
     *
     * @param string $name
     * @param DOMDocument $document
     */
    private function passage(string $name, DOMDocument $document): void {
        $body = new qti_body($this->package, $name);
        $element = self::find($document, 'stimulusbody')[0] ?? $document->documentElement;
        $html = $body->html($element);
        $title = qti_body::attribute($document->documentElement, 'title');
        $this->passages[$name] = $this->passage_data($title, $html, $body);
    }

    /**
     * Reads an item.
     *
     * @param string $name
     * @param DOMDocument $document
     * @param string[] $passages Passages of its section
     */
    private function item(string $name, DOMDocument $document, array $passages): void {
        $root = $document->documentElement;
        $title = qti_body::attribute($root, 'title') ?: basename($name, '.xml');
        foreach (self::find($document, 'assessmentstimulusref') as $reference) {
            $path = $this->package->resolve($name, $reference->getAttribute('href'));
            if ($path !== null) {
                $passages[] = $path;
            }
        }
        $element = self::find($document, 'itembody')[0] ?? null;
        if (!$element) {
            return;
        }
        $body = new qti_body($this->package, $name);
        $html = $body->html($element);
        foreach ($body->passages as $path) {
            if (!isset($this->passages[$path])) {
                $page = $this->package->document($path, true);
                $inner = new qti_body($this->package, $path);
                $text = $page ? $inner->html($page->documentElement) : '';
                $heading = $page ? trim((string) $page->getElementsByTagName('title')->item(0)?->textContent) : '';
                $this->passages[$path] = $this->passage_data($heading, $text, $inner);
            }
            $passages[] = $path;
        }
        if ($body->documents) {
            $this->passages["$name#files"] = ['title' => $title, 'html' => '', 'files' => [], 'documents' => $body->documents];
            $passages[] = "$name#files";
        }
        if ($body->formulas) {
            $this->problems[] = get_string('qti_formula', 'quizaccess_case', $title);
        }
        $xml = $this->question($title, $html, $body, $document);
        if ($xml === null) {
            $this->problems[] = get_string('qti_unsupported', 'quizaccess_case', $title);
        } else {
            $this->items[] = ['passages' => array_values(array_unique($passages)), 'files' => $body->files] + $xml;
        }
    }

    /**
     * Right answers of an interaction.
     *
     * @param DOMDocument $document
     * @param DOMElement $interaction
     * @return array{right: string[], type: string}
     */
    private static function key(DOMDocument $document, DOMElement $interaction): array {
        $id = qti_body::attribute($interaction, 'response-identifier');
        foreach (self::find($document, 'responsedeclaration') as $declaration) {
            if ($declaration->getAttribute('identifier') !== $id) {
                continue;
            }
            $right = [];
            foreach (self::find($declaration, 'correctresponse') as $response) {
                foreach (self::find($response, 'value') as $value) {
                    $right[] = trim($value->textContent);
                }
            }
            foreach (self::find($declaration, 'mapentry') as $entry) {
                if (!$right && (float) qti_body::attribute($entry, 'mapped-value') > 0) {
                    $right[] = qti_body::attribute($entry, 'map-key');
                }
            }
            return ['right' => $right, 'type' => strtolower(qti_body::attribute($declaration, 'base-type'))];
        }
        return ['right' => [], 'type' => ''];
    }

    /**
     * Type and options of the question that an item becomes.
     *
     * @param string $title
     * @param string $html
     * @param qti_body $body
     * @param DOMDocument $document
     * @return array|null Null if Moodle has no such question
     */
    private function question(string $title, string $html, qti_body $body, DOMDocument $document): ?array {
        if (count($body->interactions) !== 1) {
            return null;
        }
        $interaction = $body->interactions[0];
        $key = self::key($document, $interaction);
        foreach (self::find($interaction, 'prompt') as $prompt) {
            $html .= $body->html($prompt);
        }
        $item = ['name' => $title, 'html' => $html];
        switch (qti_body::name($interaction)) {
            case 'choiceinteraction':
                $options = $this->choices($interaction, $key['right'], $body);
                return $options === null ? null : $item + ['type' => 'multichoice', 'options' => $options];
            case 'textentryinteraction':
                $number = in_array($key['type'], ['float', 'integer'], true);
                $answers = array_map(
                    static fn(string $text): string => '<answer fraction="100" format="moodle_auto_format"><text>' .
                        s($text) . '</text>' . ($number ? '<tolerance>0</tolerance>' : '') . '</answer>',
                    $key['right']
                );
                return $answers ? $item + [
                    'type' => $number ? 'numerical' : 'shortanswer',
                    'options' => implode('', $answers) . ($number ? '' : '<usecase>0</usecase>'),
                ] : null;
            case 'extendedtextinteraction':
                return $item + ['type' => 'essay', 'options' => '<responseformat>editor</responseformat>' .
                    '<responserequired>1</responserequired><responsefieldlines>10</responsefieldlines>'];
            default:
                return null;
        }
    }

    /**
     * Options of a choice question.
     *
     * With several right answers a wrong choice takes marks away. Otherwise somebody who ticks everything gets full marks.
     *
     * @param DOMElement $interaction
     * @param string[] $right
     * @param qti_body $body
     * @return string|null
     */
    private function choices(DOMElement $interaction, array $right, qti_body $body): ?string {
        $choices = [];
        foreach (self::find($interaction, 'simplechoice') as $choice) {
            $choices[$choice->getAttribute('identifier')] = $body->html($choice);
        }
        $right = array_intersect(array_keys($choices), $right);
        if (count($choices) < 2 || !$right) {
            return null;
        }
        $single = qti_body::attribute($interaction, 'max-choices') === '1' && count($right) === 1;
        $wrong = count($choices) - count($right);
        $xml = '<single>' . ($single ? 'true' : 'false') . '</single><shuffleanswers>' .
            (qti_body::attribute($interaction, 'shuffle') === 'true' ? '1' : '0') . '</shuffleanswers>' .
            // Off as in new questions of Moodle. The prompt of the item says what to do.
            '<answernumbering>abc</answernumbering><showstandardinstruction>0</showstandardinstruction>';
        foreach ($choices as $id => $html) {
            $good = round(100 / count($right), 5);
            $bad = $single ? 0 : -round(100 / max(1, $wrong), 5);
            $fraction = in_array($id, $right, false) ? $good : $bad;
            $xml .= "<answer fraction=\"$fraction\" format=\"html\"><text>" . s($html) . '</text>' .
                '@@FILES:' . s(implode('|', self::used($html, $body->files))) . '@@</answer>';
        }
        return $xml;
    }

    /**
     * Files that a text shows.
     *
     * @param string $html
     * @param array $files
     * @return string[]
     */
    private static function used(string $html, array $files): array {
        return array_values(array_filter(
            array_map('strval', array_keys($files)),
            static fn(string $name): bool => strpos($html, '@@PLUGINFILE@@/' . rawurlencode($name)) !== false
        ));
    }

    /**
     * Reads the files while the package is open, as elements of Moodle XML.
     */
    private function attach_files(): void {
        $write = function (array $files): array {
            $result = [];
            foreach ($files as $name => $path) {
                $content = $this->package->read($path);
                if ($content !== null) {
                    $result[$name] = '<file name="' . s($name) . '" path="/" encoding="base64">' .
                        base64_encode($content) . '</file>';
                }
            }
            return $result;
        };
        foreach ($this->passages as $key => $passage) {
            $this->passages[$key]['files'] = $write($passage['files']);
            $this->passages[$key]['documents'] = $write($passage['documents']);
        }
        foreach ($this->items as $key => $item) {
            $files = $write($item['files']);
            $this->items[$key]['options'] = preg_replace_callback(
                '/@@FILES:(.*?)@@/s',
                static fn(array $match): string => implode('', array_intersect_key(
                    $files,
                    array_flip(explode('|', htmlspecialchars_decode($match[1], ENT_QUOTES)))
                )),
                $item['options']
            );
            $this->items[$key]['files'] = array_intersect_key($files, array_flip(self::used($item['html'], $files)));
        }
    }

    /**
     * Cases: an exhibit and the items that belong to it. Items without a passage come last.
     *
     * @return array[] passages, items
     */
    public function cases(): array {
        $cases = [];
        foreach ($this->items as $item) {
            $known = array_values(array_filter($item['passages'], fn(string $name): bool => isset($this->passages[$name])));
            $key = implode("\n", $known);
            $cases[$key]['passages'] = $known;
            $cases[$key]['items'][] = $item;
        }
        $used = array_merge([], ...array_column($cases, 'passages'));
        foreach (array_diff(array_keys($this->passages), $used) as $name) {
            $cases[$name] = ['passages' => [$name], 'items' => []];
        }
        if (isset($cases[''])) {
            $loose = $cases[''];
            unset($cases['']);
            $cases[''] = $loose;
        }
        return array_values($cases);
    }

    /**
     * Moodle XML of an exhibit.
     *
     * @param string[] $names
     * @return string
     */
    private function exhibit_xml(array $names): string {
        $tabs = '';
        $files = [];
        $title = '';
        foreach ($names as $name) {
            $passage = $this->passages[$name];
            // Two passages can bring different files with the same name.
            foreach ($passage['files'] as $file => $xml) {
                $new = $file;
                while (isset($files[$new]) && $files[$new] !== $xml) {
                    $new = 'x' . $new;
                    $xml = str_replace('<file name="' . s($file) . '"', '<file name="' . s($new) . '"', $passage['files'][$file]);
                }
                if ($new !== $file) {
                    $from = '@@PLUGINFILE@@/' . rawurlencode($file) . '"';
                    $passage['html'] = str_replace($from, '@@PLUGINFILE@@/' . rawurlencode($new) . '"', $passage['html']);
                }
                $files[$new] = $xml;
            }
            $heading = trim($passage['title']);
            $title = $title ?: $heading;
            if ($passage['html'] !== '') {
                $tabs .= '<tab type="html" format="html"><title><text>' . s($heading) . '</text></title><text>' .
                    s($passage['html']) . '</text><unlock type="immediate" value="0" hint="1"/></tab>';
            }
            foreach ($passage['documents'] as $file => $xml) {
                $files[$file] = $xml;
                $tabs .= '<tab type="pdf" format="html"><title><text>' . s(pathinfo($file, PATHINFO_FILENAME)) .
                    '</text></title><text></text><tabfiles><text>' . s(json_encode([$file])) .
                    '</text></tabfiles><unlock type="immediate" value="0" hint="1"/></tab>';
            }
        }
        $title = $title ?: get_string('exhibit', 'quizaccess_case');
        return '<question type="exhibit"><name><text>' . s($title) . '</text></name><questiontext format="html"><text></text>' .
            '</questiontext><defaultgrade>0</defaultgrade><highlighter>1</highlighter><scratchpad>1</scratchpad>' .
            "<watermark>1</watermark>$tabs<exhibitfiles>" . implode('', $files) . '</exhibitfiles></question>';
    }

    /**
     * Writes everything into the question bank of a quiz.
     *
     * @param quiz_settings $quizobj
     * @param bool $add Whether the questions also go into the quiz, one page for each case
     * @return stdClass exhibits, questions, added
     */
    public function import(quiz_settings $quizobj, bool $add): stdClass {
        global $CFG, $DB;
        require_once($CFG->libdir . '/questionlib.php');
        require_once($CFG->dirroot . '/question/format.php');
        require_once($CFG->dirroot . '/question/format/xml/format.php');
        require_once($CFG->dirroot . '/question/editlib.php');
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $context = $quizobj->get_context();
        $result = (object) ['exhibits' => 0, 'questions' => 0, 'added' => false];
        $quiz = $quizobj->get_quiz();
        $result->added = $add && !quiz_has_attempts($quiz->id);
        $page = (int) $DB->get_field('quiz_slots', 'MAX(page)', ['quizid' => $quiz->id]);
        // All or nothing: half a package would leave questions without their passage.
        $transaction = $DB->start_delegated_transaction();
        $size = 0;
        foreach ($this->cases() as $case) {
            $xml = $case['passages'] ? $this->exhibit_xml($case['passages']) : '';
            $result->exhibits += $xml === '' ? 0 : 1;
            foreach ($case['items'] as $item) {
                $xml .= "<question type=\"{$item['type']}\"><name><text>" . s($item['name']) . '</text></name>' .
                    '<questiontext format="html"><text>' . s($item['html']) . '</text>' . implode('', $item['files']) .
                    "</questiontext><defaultgrade>1</defaultgrade>{$item['options']}</question>";
                $result->questions++;
            }
            // Many cases can share one large file, which is then stored for each of them.
            $size += strlen($xml);
            if ($size > 2 * qti_package::MAX_TOTAL) {
                throw new moodle_exception('qti_toolarge', 'quizaccess_case');
            }
            $page++;
            foreach ($this->write($xml, $context, $quizobj->get_course()) as $id) {
                if ($result->added) {
                    $mark = $DB->get_field('question', 'qtype', ['id' => $id]) === 'exhibit' ? 0 : 1;
                    quiz_add_quiz_question($id, $quiz, $page, $mark);
                }
            }
        }
        if ($result->added) {
            quiz_settings::create($quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
        }
        $transaction->allow_commit();
        return $result;
    }

    /**
     * Imports questions in Moodle XML.
     *
     * @param string $xml
     * @param context_module $context
     * @param stdClass $course
     * @return int[] Ids of the questions
     */
    private function write(string $xml, context_module $context, stdClass $course): array {
        $category = question_get_default_category($context->id, true) ?: question_make_default_categories([$context]);
        $path = make_request_directory() . '/questions.xml';
        file_put_contents($path, '<?xml version="1.0" encoding="UTF-8"?><quiz>' . $xml . '</quiz>');
        $format = new qformat_xml();
        $format->setCategory($category);
        $format->setContexts([$context]);
        $format->setCourse($course);
        $format->setFilename($path);
        $format->setRealfilename('questions.xml');
        $format->setMatchgrades('nearest');
        $format->setCatfromfile(false);
        $format->setContextfromfile(false);
        $format->setStoponerror(true);
        $format->set_display_progress(false);
        ob_start();
        $done = $format->importpreprocess() && $format->importprocess();
        $message = trim(html_to_text((string) ob_get_clean()));
        if (!$done) {
            throw new moodle_exception('qti_failed', 'quizaccess_case', '', $message);
        }
        return array_map('intval', $format->questionids);
    }
}
