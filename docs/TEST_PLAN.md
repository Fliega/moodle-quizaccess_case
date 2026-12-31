# Test plan

Tester: ______  Date: ______  Plugin version: ______  Moodle: ______  PHP: ______  Database: ______  Browser: ______

Copy this file before you tick anything. The numbers of the cases stay the same; new cases get new numbers.

## Setup

- A test site with Moodle 4.5 to 5.3 on PostgreSQL, MariaDB or MySQL. Never use a production site: the script below creates accounts.
- Both plugins of the suite: [Exhibit](https://github.com/Fliega/moodle-qtype_exhibit) and
  [Case Study Workspace](https://github.com/Fliega/moodle-quizaccess_case).
- *Site administration > Development > Debugging*: level DEVELOPER, messages displayed.
- Two browsers or a private window, to be teacher and learner at the same time.

The Case Study Workspace has a script that creates a course with learners, quizzes and finished attempts:

```bash
php mod/quiz/accessrule/case/tests/fixtures/real_course.php --learners=60 --password='choose one'
```

In Moodle 5.1 and later the path starts with `public/`. The script is only in the repository, not in the ZIP file of a release. It
prints the addresses. Each run creates another course: CASE1, CASE2 and so on.

## Test data

`N` stands for the number of the course, for example `case1teacher` in the course CASE1.

| What | Details |
| --- | --- |
| "Case exam" | 17 questions on three pages: exhibit "Mrs Adeyemi, 71" with 4 questions, exhibit "Lease agreement" with 2, and 9 questions of other types. Separate groups, 55 finished attempts |
| "Timed case exam" | The same questions. Page 1 has 2 minutes, page 2 closes when it is left, page 3 keeps the lease agreement |
| "Case exam <page by page>" | The same questions, sequential navigation |
| `caseNteacher`, `caseNtutor` | Teacher who edits; teacher who does not edit and is member of one group |
| `caseNlearner1` to `caseNlearner60` | Learners. 56 to 60 have no attempt yet |

Names and titles contain `<b>`, `&`, an apostrophe, Chinese and Arabic letters on purpose. They have to appear as written.

In "Mrs Adeyemi, 71" the laboratory opens after some time and the imaging once question 1 is answered.

## Automatic tests

| Kind | Command | Covers |
| --- | --- | --- |
| Unit | `vendor/bin/phpunit --testsuite quizaccess_case_testsuite` | page rules, late answers, report and groups, evidence, backup, QTI import, personal data |
| Browser | `php admin/tool/behat/cli/run.php --tags=@quizaccess_case` | journeys of teachers and learners, accessibility |
| JavaScript | `node --test 'tests/js/*.test.mjs'` | clock of a page, panes and links, case pages, evidence, heatmap, each with a server that fails |

The first two run from the Moodle root, the third in the folder of the plugin. It needs Node 22.15 or newer and no Moodle site. One
test alone:

```bash
vendor/bin/phpunit --testsuite quizaccess_case_testsuite --filter test_closed
node --test tests/js/timer.test.mjs
```

All tests pass without skipped tests. On Moodle 5.x, PHPUnit reports deprecations about annotations in comments. Moodle 4.5
still needs these annotations. Style checks run with `moodle-plugin-ci`, as in `.github/workflows/ci.yml`.

## Short round (about 15 minutes)

- [ ] TP-01 As `caseNlearner56`, start "Case exam". The chart is on the left, questions 1 to 4 on the right.
- [ ] TP-02 Move the line with the mouse and with the arrow keys. *Automatic: workspace.feature*
- [ ] TP-03 Choose *See the sodium value* in question 1. It leads to the laboratory, or says that the tab is not open yet.
- [ ] TP-04 Next page: the lease agreement is on the left.
- [ ] TP-05 390 pixels wide: buttons *Exhibit* and *Questions* switch between the two. *Automatic: workspace.feature*
- [ ] TP-06 Start "Timed case exam". The countdown for the page runs.
- [ ] TP-07 Answer question 1 and wait until the time is over. Page 2 opens, and the answer is saved. *Automatic: pages.feature*
- [ ] TP-08 Go on to page 3 and back to page 2: "Page 2 is closed".
- [ ] TP-09 On page 3 the lease agreement is still on the left.
- [ ] TP-10 As teacher, open *Case pages*, set a time limit for a page of "Case exam", reload: it is there.
- [ ] TP-11 Open *Reading report*: times for tabs and questions, marked passages, attempts to look at.
- [ ] TP-12 As learner, the address of the reading report is refused. *Automatic: workspace.feature*

## Time limits and locks

- [ ] TP-20 Reload a page with a time limit several times. The countdown goes on and does not start again.
- [ ] TP-21 Change the clock of the computer. The end of the page stays the same.
- [ ] TP-22 Open the page in a second window. Both show the same time.
- [ ] TP-23 Two locked pages in two windows: the page opened first is closed. *Automatic: guard_test*
- [ ] TP-24 Extra time: quiz limit 60 minutes, override 90 minutes for one learner. A page of 10 minutes has 15 for this learner.
      *Automatic: guard_test*
- [ ] TP-25 Finish the attempt from the summary while pages are closed: all saved answers count.
- [ ] TP-26 With a learner in the quiz, make a limit shorter or add a lock: refused with a reason, and the page shows the stored value again. Make it longer: possible.
      *Automatic: guard_test, pages.feature*
- [ ] TP-27 *Use time limit and lock for all pages*, then change one page. *Automatic: pages.feature*
- [ ] TP-28 Sequential quiz: going back is refused by the quiz, going on works.
- [ ] TP-29 Join two pages with rules. The stricter values count.
- [ ] TP-30 Type `5000`, `-5` and `0.001` minutes into *Case pages*. The page shows at once what is saved: 1440, no limit, no limit.
      *Automatic: teacher.test.mjs*

## Attempts to get around the rules

Use the developer tools of the browser or a script.

- [ ] TP-40 Page 1 is over. Send its form again with other answers: the answers stay as they were, and a message appears.
      *Automatic: guard_test*
- [ ] TP-41 The same without the field `slots`, with `slots` in the address, and to `processattempt.php/x`. *Automatic: guard_test*
- [ ] TP-42 Autosave (`autosave.ajax.php`) for a closed page: not stored.
- [ ] TP-43 Send answers for page 3 with a rule before it was opened: not stored.
- [ ] TP-44 Read the exhibit of a page with a rule before opening it, by service and by file address: refused.
- [ ] TP-45 Web services `mod_quiz_start_attempt`, `mod_quiz_save_attempt` and `mod_quiz_process_attempt` for "Timed case exam":
      refused. For "Case exam": allowed. *Automatic: rule_test*
- [ ] TP-46 Attempt number of somebody else in any of these requests: refused.

## Failures

- [ ] TP-60 Stop the server shortly before the time of a page ends. The page says that there is no connection and stays. Start the
      server: it goes on by itself, and answers within the tolerance are saved.
- [ ] TP-61 The same with a server that does not answer, and with error 503.
- [ ] TP-62 End the session in a second window. The next step leads to the login. Answers saved before are there.
- [ ] TP-63 With the plugin Resilient: disconnect, answer, write a note, mark a passage, reload, connect. All three are saved.
- [ ] TP-64 Disconnect the network and change a page in *Case pages*, then link evidence in a review. Each time a sentence says that
      nothing was saved, and the page shows the stored state. *Automatic: teacher.test.mjs*
- [ ] TP-65 Send the computer to sleep during a page with a time limit and wake it after the end. The page closes at once.
      *Automatic: timer.test.mjs*

## Evidence

- [ ] TP-70 As teacher in a review, select a passage and choose *Use selected text as evidence*. A learner sees *Show evidence* only if
      the review options show the right answer.
- [ ] TP-71 Switch evidence off in the quiz: the button is gone.
- [ ] TP-72 Remove the evidence again.
- [ ] TP-73 Select a passage and click *Use selected text as evidence* twice quickly. It is stored once.
      *Automatic: teacher.test.mjs, workspace.feature*
- [ ] TP-74 Link evidence to a random question, or call `quizaccess_case_save_evidence` with the slot of an exhibit: refused.
      *Automatic: analytics_test*

## Reading report

- [ ] TP-80 As `caseNtutor`: only attempts of the own group are counted, and there is no other group in the menu.
- [ ] TP-81 Choose *Highest quarter* and *Lowest quarter* below *What was marked*.
- [ ] TP-82 Download as CSV and JSON. A question named `=1+1` appears as text in the spreadsheet.
- [ ] TP-83 Less than 8 finished attempts: no comparison between quarters, with a reason.
- [ ] TP-84 *Measure how long learners read and work* off: nothing is stored for new attempts.
- [ ] TP-85 Separate groups: a tutor who is only in a group without *Show group in activity menus as participation* sees no attempts.
      *Automatic: analytics_test, workspace.feature*
- [ ] TP-86 An exhibit has a tab `Na<135`. The report and its downloads show the whole title. *Automatic: analytics_test*

## Import

- [ ] TP-90 QTI 2.1 or 3.0 package with a passage and choice items: exhibit and questions on one page. *Automatic: qti_test*
- [ ] TP-91 Package with an unknown kind of item: the rest is imported, and the item is named.
- [ ] TP-92 ZIP file with a path such as `../../config.php`, with an external entity, and one that is far larger unpacked: refused or
      ignored. *Automatic: qti_test*

## Settings, backup, privacy

- [ ] TP-100 Layout off in one quiz: exhibit above the questions, no page rules. *Automatic: workspace.feature*
- [ ] TP-101 Duplicate the quiz: page rules and evidence are in the copy. *Automatic: backup_test*
- [ ] TP-102 Back up and restore the course with users: attempts, times and rules are in the copy.
- [ ] TP-103 Data request and deletion for a learner. *Automatic: provider_test*
- [ ] TP-104 Delete the quiz, run the scheduled task *Delete reading times and page times of deleted attempts*: no rows are left.
- [ ] TP-105 Data request for a teacher who has linked evidence but has no attempt: the quiz is in the export. After deletion the
      evidence stays for the learners, without the name. *Automatic: provider_test*
- [ ] TP-106 Restore a backup in which a row of the page rules was copied by hand. The restore ends, the first row counts.
      *Automatic: backup_test*
- [ ] TP-107 Duplicate a quiz whose exhibit has pictures. A learner sees them in the copy. *Automatic: backup_test*

## Appearance

- [ ] TP-110 Attempt, case pages, report and review at 390, 768, 1366 and 1920 pixels.
- [ ] TP-111 The same in dark mode (Moodle 5.3) and in Arabic or Hebrew.
- [ ] TP-112 Each question type of "Case exam" on page 3 next to the exhibit: drag words, drag markers, order the items, write in the
      editor. The values are there after a page change.
- [ ] TP-113 Mark the last word of a line that ends at the edge of the exhibit, and use every button of the small menu. Then open
      the calculator, drag it over the questions and use it. Neither may be covered. Repeat in Firefox and Safari.

## Real test

A course from the script above, with 60 learners and 55 finished attempts. The trial counts as passed if:

- teacher, tutor and learner can open all pages without a message of PHP or an error in the browser console
- 50 learners start "Timed case exam" within the same second, open a tab, write, save and go on, and all their answers are in the
  database afterwards
- a page of the attempt needs not more than about 15 database reads more than without the plugin, and the number does not grow with
  the number of attempts
- a restored copy of the course has the same number of attempts, page times, reading times and rules
- none of the failures above loses an answer that was given within the time and the tolerance

### Figures of version 1.0.0

Measured on 31 December 2026 on PostgreSQL, with the site, the database and the simulated learners on one laptop that was busy
with other work.

| 50 learners at the same moment, median and slowest | Moodle 4.5 | Moodle 5.3 |
| --- | --- | --- |
| Start the attempt | 1.0 s, 1.4 s | 1.2 s, 1.6 s |
| Open a late tab | 0.3 s, 0.9 s | 0.3 s, 0.8 s |
| Autosave | 0.3 s, 0.7 s | 0.4 s, 1.2 s |
| Next page | 1.0 s, 1.3 s | 1.2 s, 1.8 s |

| Database reads on Moodle 5.3 | With the rule | Without |
| --- | --- | --- |
| Page 1 of the attempt | 62 | 51 |
| Page 2 with a lock | 59 | 47 |
| Page 3 with the exhibit of page 2 | 57 | 50 |
| Review | 72 | 63 |
| Reading report, 55 attempts | 59 | |

| Other figures | |
| --- | --- |
| Backup of the course with 55 attempts | 428 KB |
| Time until the page goes on after an outage | 3 to 5 s |

## Tracing a bug

- Browser console and network tab first, then *Site administration > Development > Debugging* on level DEVELOPER.
- *Reports > Logs*: "Quiz page closed" and "Exhibit tab viewed" are events.
- Table `quizaccess_case_progress`: when a page was shown, started and closed. The first question of the page stands for the page.
- Table `quizaccess_case_pagerules`: rules, by the first question of the page. A rule without effect usually belongs to a question that
  was moved.
- "Answers that arrived later were not saved": compare `timestarted` with the time limit and *Tolerance after a time limit*.
- The two panes are missing: *Use the case study workspace* for the site, *Side by side* in the quiz, exhibit and questions on the same
  page.
- No times in the report: they are stored when the attempt is handed in.

A bug report needs the versions of both plugins, Moodle, PHP and database, the browser, the role, the steps, and what you expected.
