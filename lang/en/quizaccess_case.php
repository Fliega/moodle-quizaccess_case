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

/**
 * English texts.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['answersrefused'] = 'The time for this page is over, or the page is closed. Answers that arrived later were not saved.';
$string['attemptnumber'] = 'Attempt {$a}';
$string['browseronly'] = 'This quiz has pages with a time limit or a lock. Open it in a web browser.';
$string['case:bypasswatermark'] = 'See exhibits without the watermark';
$string['case:viewtelemetry'] = 'See the reading report of a quiz';
$string['cohort_all'] = 'Everybody';
$string['cohort_bottom'] = 'Lowest quarter';
$string['cohort_top'] = 'Highest quarter';
$string['column_bottom'] = 'Lowest quarter';
$string['column_first'] = 'First answer after';
$string['column_kind'] = 'Kind';
$string['column_measured'] = 'Attempts with times';
$string['column_median'] = 'Median time';
$string['column_name'] = 'Name';
$string['column_question'] = 'Question';
$string['column_quick'] = 'Quick right answers';
$string['column_readers'] = 'Attempts that opened it';
$string['column_reading'] = 'Reading time';
$string['column_tab'] = 'Tab';
$string['column_top'] = 'Highest quarter';
$string['column_unread'] = 'Never opened';
$string['column_usual'] = 'Median of all';
$string['description_lock'] = 'Some pages close when you leave them. You cannot go back to them.';
$string['description_telemetry'] = 'This quiz measures how long you read each part of an exhibit and how long you work on each question. Your teachers can see these times. They do not change your grade.';
$string['description_time'] = 'Some pages have their own time limit.';
$string['download_csv'] = 'Download as CSV';
$string['download_json'] = 'Download as JSON';
$string['error_evidence'] = 'A passage can only be linked to a fixed question and a fixed exhibit of this quiz.';
$string['error_page'] = 'This page or time limit does not exist.';
$string['error_running'] = 'Learners are working on this quiz. You can give more time or take a lock away, but not add or tighten a rule: they could lose answers.';
$string['event_closed'] = 'Quiz page closed';
$string['event_tab'] = 'Exhibit tab viewed';
$string['evidence'] = 'Evidence';
$string['evidence_help'] = 'In the review, teachers can link a passage of the exhibit to a question. Learners then see a button that shows this passage. The button appears only when the review options of the quiz show the right answer.';
$string['evidence_label'] = 'Show learners the passage that proves the answer';
$string['evidencefull'] = 'This question has as many passages as possible. Remove its evidence first.';
$string['evidenceremoved'] = 'Evidence removed.';
$string['evidencesaved'] = 'Evidence saved.';
$string['exhibit'] = 'Exhibit';
$string['exhibits'] = 'Exhibits';
$string['extratime'] = 'Extra time: a learner whose override gives 90 instead of 60 minutes for the quiz also gets half as much again for each page. This needs a time limit in the settings of the quiz. Without one, everybody has the same time for a page.';
$string['grace'] = 'Tolerance after a time limit';
$string['grace_desc'] = 'Seconds after the end of a page in which answers are still saved. It covers slow connections and a busy server. Choose more for a large exam. 0 to 120.';
$string['keepexhibit'] = 'Keep showing the exhibit';
$string['layout'] = 'Side by side';
$string['layout_help'] = 'Exhibits appear on one side and the questions of the page on the other. On small screens learners switch between the two.';
$string['layout_label'] = 'Show exhibits next to the questions';
$string['lock'] = 'This page closes when you leave it.';
$string['lockonleave'] = 'Close the page when the learner leaves it';
$string['markedby'] = 'Marked by {$a}% of the readers';
$string['noattempts'] = 'Nobody has finished this quiz yet.';
$string['noconnection'] = 'No connection. Your answers are still on this page. Do not close or reload it: it goes on as soon as the server answers.';
$string['noexhibits'] = 'This quiz has no exhibit.';
$string['nolimit'] = 'No limit';
$string['noquestions'] = 'This quiz has no questions yet.';
$string['notsaved'] = 'Not saved: the server did not answer. Check the connection and try again.';
$string['openpages'] = 'Set time limits and locks for pages';
$string['pageclosed'] = 'Page {$a} is closed. You are now on the next open page.';
$string['pagenumber'] = 'Page {$a}';
$string['pages'] = 'Case pages';
$string['pages_intro'] = 'Every change is saved at once. A rule belongs to the first question of its page: if you delete or move that question, check the rules again.';
$string['pageslater'] = 'You can set time limits and locks for pages after you have saved the quiz.';
$string['panes'] = 'Part of the page';
$string['pluginname'] = 'Case study workspace';
$string['privacy:metadata:dwell'] = 'Reading and working times of an attempt';
$string['privacy:metadata:dwell:firstanswer'] = 'Seconds until the first answer to the question';
$string['privacy:metadata:dwell:seconds'] = 'Seconds spent on the tab or the question';
$string['privacy:metadata:dwell:tabkey'] = 'Tab of the exhibit';
$string['privacy:metadata:dwell:visits'] = 'How often the tab was opened';
$string['privacy:metadata:evidence'] = 'Passages that teachers have linked to questions';
$string['privacy:metadata:evidence:timemodified'] = 'When the passage was saved';
$string['privacy:metadata:evidence:usermodified'] = 'Who saved the passage';
$string['privacy:metadata:progress'] = 'When the pages of an attempt were opened and closed';
$string['privacy:metadata:progress:slot'] = 'Question';
$string['privacy:metadata:progress:timeclosed'] = 'When the page was closed';
$string['privacy:metadata:progress:timeshown'] = 'When the exhibit was shown first';
$string['privacy:metadata:progress:timestarted'] = 'When the page was opened first';
$string['qti'] = 'Import a QTI package';
$string['qti_add'] = 'Quiz';
$string['qti_add_label'] = 'Add everything to this quiz, one page for each case';
$string['qti_added'] = 'Imported and added to the quiz: exhibits {$a->exhibits}, questions {$a->questions}.';
$string['qti_done'] = 'Imported into the question bank of this quiz: exhibits {$a->exhibits}, questions {$a->questions}.';
$string['qti_empty'] = 'This package has no passages or questions that can be imported.';
$string['qti_failed'] = 'The questions could not be saved. {$a}';
$string['qti_file'] = 'Package (.zip)';
$string['qti_formula'] = '{$a}: a formula was imported as plain text. Please check it.';
$string['qti_intro'] = 'QTI 2.1, 2.2 and 3.0. Passages become exhibits. Choice, gap and essay items become questions next to them.';
$string['qti_locked'] = 'Not possible: this quiz has attempts. The questions go into its question bank.';
$string['qti_nozip'] = 'This file is not a ZIP package.';
$string['qti_toolarge'] = 'This package is too large.';
$string['qti_unsupported'] = '{$a}: this kind of question cannot be imported.';
$string['questions'] = 'Questions';
$string['removeevidence'] = 'Remove evidence';
$string['report'] = 'Reading report';
$string['report_heatmap'] = 'What was marked';
$string['report_heatmap_intro'] = 'The stronger the colour, the more readers have highlighted the passage. Point at it to see the share. Text that readers have struck out does not count.';
$string['report_questions'] = 'Working time by question';
$string['report_tabs'] = 'Reading time by tab';
$string['report_unusual'] = 'Attempts to look at';
$string['report_unusual_intro'] = 'Right answers in far less time than usual, or a high mark almost without reading. There can be good reasons for both. This is a hint to look at the attempt, not a proof of cheating.';
$string['report_unusual_none'] = 'Nothing unusual.';
$string['reportcount'] = 'Finished attempts: {$a}';
$string['reportfew'] = 'Comparisons between learners appear from 8 attempts on.';
$string['selectevidence'] = 'Select a passage in the exhibit first.';
$string['setevidence'] = 'Use selected text as evidence';
$string['settingsheader'] = 'Case studies and exhibits';
$string['showevidence'] = 'Show evidence';
$string['shuffled'] = 'This quiz shuffles its questions. A rule follows the first question of its page, and an exhibit can end up on another page than its questions. Turn off shuffling for sections with exhibits.';
$string['siteenabled'] = 'Use the case study workspace';
$string['siteenabled_desc'] = 'Without it, exhibits appear above the questions, and time limits and locks of pages have no effect. Do not change this while an exam is running.';
$string['split'] = 'Width of the exhibit';
$string['split_help'] = 'Width when the page opens. Learners can move the line between exhibit and questions.';
$string['splitter'] = 'Width of the exhibit';
$string['suite'] = 'Case Study & Exhibit Suite';
$string['task_cleanup'] = 'Delete reading times and page times of deleted attempts';
$string['telemetry'] = 'Reading times';
$string['telemetry_help'] = 'Measures how long each part of an exhibit is open and how long learners work on each question. Learners are told about it before they start. The times come from the browser of the learner. They are a hint, not a proof, and never change a grade.';
$string['telemetry_label'] = 'Measure how long learners read and work';
$string['telemetrydefault'] = 'Measure reading times';
$string['telemetrydefault_desc'] = 'Default for quizzes. Teachers can change it in each quiz.';
$string['timeleft'] = 'Time for this page:';
$string['timelimit'] = 'Time limit';
$string['timeover'] = 'The time for this page is over. Your answers are being saved.';
$string['timewarning'] = '{time} left for this page';
$string['useforall'] = 'Use time limit and lock for all pages';
$string['watermark'] = 'Watermark';
$string['watermark_help'] = 'Shows the name of the learner, the attempt, the network address and the time across the exhibits, so that a photo of the screen can be traced. Turn it off here for the whole quiz. When it is on, each exhibit can still turn it off for itself.';
$string['watermark_label'] = 'Allow the watermark on exhibits in this quiz';
$string['watermark_off'] = 'Allow the watermark on exhibits in this quiz (turned off for the whole site at the moment)';
