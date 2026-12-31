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

namespace quizaccess_case;

use mod_quiz\quiz_settings;
use moodle_exception;
use quizaccess_case\local\qti_package;
use quizaccess_case\local\qti_stimulus_importer;
use ZipArchive;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/case_testcase.php');

/**
 * Tests of the import of QTI packages, also of harmful ones.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \quizaccess_case\local\qti_package
 * @covers \quizaccess_case\local\qti_body
 * @covers \quizaccess_case\local\qti_stimulus_importer
 */
final class qti_test extends case_testcase {
    /** Smallest picture. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    /**
     * Writes a package.
     *
     * @param string[] $files
     * @return string
     */
    private function package(array $files): string {
        $path = make_request_directory() . '/package.zip';
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE);
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();
        return $path;
    }

    /**
     * A choice item in the spelling of QTI 3.
     *
     * @param string $title
     * @param string $extra Before the interaction
     * @param string $max
     * @return string
     */
    private function item(string $title, string $extra = '', string $max = '1'): string {
        $right = $max === '1' ? '<qti-value>A</qti-value>' : '<qti-value>A</qti-value><qti-value>B</qti-value>';
        return '<qti-assessment-item xmlns="http://www.imsglobal.org/xsd/imsqtiasi_v3p0" identifier="i" title="' . $title . '">' .
            '<qti-response-declaration identifier="RESPONSE" cardinality="single" base-type="identifier"><qti-correct-response>' .
            $right . '</qti-correct-response></qti-response-declaration>' . $extra . '<qti-item-body><p>What now?</p>' .
            '<qti-choice-interaction response-identifier="RESPONSE" max-choices="' . $max . '">' .
            '<qti-prompt>Choose &lt;one&gt;.</qti-prompt>' .
            '<qti-simple-choice identifier="A">Water &amp; salt</qti-simple-choice><qti-simple-choice identifier="B">Rest' .
            '</qti-simple-choice><qti-simple-choice identifier="C">Nothing</qti-simple-choice></qti-choice-interaction>' .
            '</qti-item-body></qti-assessment-item>';
    }

    /**
     * QTI 3: two items share a stimulus with a picture and a script.
     */
    public function test_qti3(): void {
        global $DB;
        $this->make_quiz();
        $reference = '<qti-assessment-stimulus-ref identifier="s" href="../stimuli/s1.xml" title="x"/>';
        $path = $this->package([
            'stimuli/s1.xml' => '<qti-assessment-stimulus xmlns="http://www.imsglobal.org/xsd/imsqtiasi_v3p0" identifier="s" ' .
                'title="Mr A &amp; B">' .
                '<qti-stimulus-body><h2 onclick="alert(1)">History</h2><p>Text &lt; 5</p><img src="img/x.png" alt="X-ray"/>' .
                '<img src="../../../etc/passwd" alt="no"/><script>alert(1)</script><iframe src="https://example.com"></iframe>' .
                '</qti-stimulus-body></qti-assessment-stimulus>',
            'stimuli/img/x.png' => base64_decode(self::PNG),
            'items/i1.xml' => $this->item('First', $reference),
            'items/i2.xml' => $this->item('Second', $reference, '2'),
            'items/i3.xml' => str_replace(['qti-choice-interaction'], ['qti-order-interaction'], $this->item('Third', $reference)),
        ]);
        $importer = new qti_stimulus_importer($path);
        $this->assertCount(1, $importer->problems());
        $this->assertStringContainsString('Third', $importer->problems()[0]);
        $result = $importer->import(quiz_settings::create($this->quiz->id), true);
        $this->assertEquals([1, 2, true], [$result->exhibits, $result->questions, $result->added]);
        $slots = $DB->get_records_menu('quiz_slots', ['quizid' => $this->quiz->id], 'slot', 'slot, page');
        $this->assertEquals([4, 4, 4], array_values(array_slice($slots, 5, null, true)));
        $exhibit = $DB->get_record('question', ['name' => 'Mr A & B', 'qtype' => 'exhibit'], '*', MUST_EXIST);
        $this->assertEquals(0, $exhibit->length);
        $content = $DB->get_field('qtype_exhibit_tabs', 'content', ['questionid' => $exhibit->id]);
        $this->assertStringContainsString('@@PLUGINFILE@@/x.png', $content);
        $this->assertStringContainsString('Text &lt; 5', $content);
        foreach (['onclick', 'script', 'iframe', 'passwd'] as $bad) {
            $this->assertStringNotContainsString($bad, $content);
        }
        $file = ['component' => 'qtype_exhibit', 'itemid' => $exhibit->id, 'filename' => 'x.png'];
        $this->assertTrue($DB->record_exists('files', $file));
        $second = $DB->get_field('question', 'id', ['name' => 'Second', 'qtype' => 'multichoice'], MUST_EXIST);
        $this->assertEquals(0, $DB->get_field('qtype_multichoice_options', 'single', ['questionid' => $second]));
        $shown = $DB->get_field('qtype_multichoice_options', 'showstandardinstruction', ['questionid' => $second]);
        $this->assertEquals(0, $shown);
        $this->assertEquals(0, (float) $DB->get_field('question_answers', 'SUM(fraction)', ['question' => $second]));
    }

    /**
     * QTI 2.1: the passage is a page of the package, or a text of the section. Gaps and essays work too.
     */
    public function test_qti21(): void {
        global $DB;
        $this->make_quiz();
        $item = static fn(string $title, string $type, string $right, string $body): string =>
            '<assessmentItem xmlns="http://www.imsglobal.org/xsd/imsqti_v2p1" identifier="x" title="' . $title . '">' .
            '<responseDeclaration identifier="R" cardinality="single" baseType="' . $type . '">' . $right .
            '</responseDeclaration>' .
            "<itemBody>$body</itemBody></assessmentItem>";
        $path = $this->package([
            'test.xml' => '<assessmentTest xmlns="http://www.imsglobal.org/xsd/imsqti_v2p1" identifier="t" title="T">' .
                '<testPart><assessmentSection identifier="s" title="Contract">' .
                '<rubricBlock view="candidate"><p>Clause one</p></rubricBlock>' .
                '<assessmentItemRef identifier="a" href="a.xml"/></assessmentSection></testPart></assessmentTest>',
            'a.xml' => $item(
                'Gap',
                'string',
                '<correctResponse><value>rent</value></correctResponse>',
                '<p>The <textEntryInteraction responseIdentifier="R"/> is due.</p>'
            ),
            'b.xml' => $item(
                'Number',
                'float',
                '<correctResponse><value>2.5</value></correctResponse>',
                '<object data="p.html" type="text/html"/><p><textEntryInteraction responseIdentifier="R"/></p>'
            ),
            'c.xml' => $item('Essay', 'string', '', '<p>Explain.</p><extendedTextInteraction responseIdentifier="R"/>'),
            'p.html' => '<html><head><title>Page</title></head><body><p>From a page</p></body></html>',
        ]);
        $result = (new qti_stimulus_importer($path))->import(quiz_settings::create($this->quiz->id), false);
        $this->assertEquals([2, 3, false], [$result->exhibits, $result->questions, $result->added]);
        $this->assertCount(5, $DB->get_records('quiz_slots', ['quizid' => $this->quiz->id]));
        $types = ['Contract' => 'exhibit', 'Page' => 'exhibit', 'Gap' => 'shortanswer', 'Number' => 'numerical'];
        foreach ($types as $name => $type) {
            $this->assertTrue($DB->record_exists('question', ['name' => $name, 'qtype' => $type]), $name);
        }
    }

    /**
     * A quiz with attempts keeps its questions. The import goes to the question bank only.
     */
    public function test_quiz_with_attempts(): void {
        $this->make_quiz();
        $this->attempt();
        $this->setAdminUser();
        $importer = new qti_stimulus_importer($this->package(['i.xml' => $this->item('First')]));
        $this->assertFalse($importer->import(quiz_settings::create($this->quiz->id), true)->added);
    }

    /**
     * An XML file with a document type could read files of the server. It is not opened.
     */
    public function test_entities(): void {
        $this->resetAfterTest();
        $xml = '<!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]>' .
            str_replace('Water', '&e;', $this->item('Evil'));
        $path = $this->package(['i.xml' => $xml, 'utf16.xml' => mb_convert_encoding($xml, 'UTF-16', 'UTF-8')]);
        $package = new qti_package($path);
        $this->assertNull($package->document('i.xml'));
        $this->assertNull($package->document('utf16.xml'));
        $package->close();
        $this->expectException(moodle_exception::class);
        new qti_stimulus_importer($path);
    }

    /**
     * References cannot leave the package, and files have a largest size.
     */
    public function test_limits(): void {
        $this->resetAfterTest();
        $big = str_repeat(' ', qti_package::MAX_TEXT + 1);
        $package = new qti_package($this->package(['a/b.xml' => '<x/>', 'c.png' => 'x', 'big.xml' => $big]));
        $this->assertSame('c.png', $package->resolve('a/b.xml', '../c.png'));
        $this->assertSame('c.png', $package->resolve('a/b.xml', '../../../c.png?x=1'));
        foreach (['http://example.com/c.png', '//example.com/c.png', 'file:///etc/passwd', '/etc/passwd', ''] as $bad) {
            $this->assertNull($package->resolve('a/b.xml', $bad), $bad);
        }
        $this->assertNull($package->document('big.xml'));
        $package->close();
        $files = [];
        for ($i = 0; $i <= qti_package::MAX_FILES; $i++) {
            $files["f$i.txt"] = '';
        }
        $this->expectException(moodle_exception::class);
        new qti_package($this->package($files));
    }

    /**
     * Something that is no package gives a clear message.
     */
    public function test_no_package(): void {
        $this->resetAfterTest();
        $path = make_request_directory() . '/x.zip';
        file_put_contents($path, 'no zip');
        $this->expectExceptionMessage(get_string('qti_nozip', 'quizaccess_case'));
        new qti_stimulus_importer($path);
    }
}
