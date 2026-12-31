# Case Study Workspace: reference

## Features

**During the attempt**

- Exhibit on the left, questions on the right. Learners move the line between them by mouse, touch or keyboard
- An exhibit can stay for the following pages, for cases with one question on each screen
- On a small screen, exhibit and questions take turns
- Questions are never moved in the page, so editors, graphs, drawings and external tools keep working

**Rules for pages**

- Time limit for a page, with its own countdown. When it is over, the answers are saved and the next page opens
- A page can close when the learner leaves it
- Extra time: a learner with a quiz override of 90 instead of 60 minutes also gets half as much again for each page
- Limits cannot be made stricter while learners work on the quiz

![Time limits and locks for the pages of a quiz](screenshots/pages.png)

**Afterwards**

- Evidence: link a passage of the exhibit to a question. In the review, learners see where the answer was
- Reading report: time for each tab and question, by highest and lowest quarter, and what was marked most
- Attempts that deserve a look: many right answers in far less time than usual, almost without reading

![Reading report with the median time for each tab](screenshots/report.png)

**Import**

- QTI 2.1, 2.2 and 3.0: passages become exhibits; choice, gap and essay items become questions next to them

## Compatibility

| | |
| --- | --- |
| Component | `quizaccess_case` |
| Install path | `mod/quiz/accessrule/case` |
| Moodle | 4.5 LTS to 5.3 LTS |
| PHP | 8.1 or later, as required by the Moodle release |
| Databases | PostgreSQL, MariaDB and MySQL 8.4 (tested) |
| Release | 1.0.2 (stable) |
| Dependencies | [`qtype_exhibit`](https://github.com/Fliega/moodle-qtype_exhibit) 1.0.0 |

## Installation

1. Install [Exhibit](https://github.com/Fliega/moodle-qtype_exhibit) first.
2. Download the ZIP file from the [releases page](https://github.com/Fliega/moodle-quizaccess_case/releases) and upload it under
   *Site administration > Plugins > Install plugins*. Alternatively, copy the plugin to `mod/quiz/accessrule/case`
   (`public/mod/quiz/accessrule/case` in Moodle 5.1 and later).
3. Open *Site administration > Notifications* and complete the installation.

The settings are under *Plugins > Activity modules > Quiz > Case Study & Exhibit Suite*. The most important one for exams is
*Tolerance after a time limit*: for how many seconds after the end of a page answers are still saved. The default is 30.

## Usage

1. Add an exhibit and its questions to one page of a quiz. The two panes appear without any setting.
2. For time limits and locks, open the quiz and choose *Case pages*. Each change is saved at once.
3. Width, reading times, evidence and watermark are in the settings of the quiz, under *Case studies and exhibits*.
4. To add evidence, open the review of any attempt, select a passage and choose *Use selected text as evidence*.

Before an exam: try the quiz with a test account from the room, tell learners about the time limits, and leave the questions in
their order. A rule belongs to the first question of its page.

## Capabilities

| Capability | Default roles | Purpose |
| --- | --- | --- |
| `quizaccess/case:viewtelemetry` | Editing teacher, manager | Open the reading report |
| `quizaccess/case:bypasswatermark` | Nobody | See exhibits without the watermark |

Page rules, evidence and import need `mod/quiz:manage`.

## Security and privacy

- Answers for a page whose time is over, or that was left and closed, are refused by the server. The same is true for pages
  with a rule that were never opened.
- Quizzes with time limits or locks for pages can only be taken in a web browser. The Moodle App and web services are refused,
  because they load all pages at once.
- Question types that save answers through a service of their own, not through the quiz, are not covered by page rules. All
  standard question types are covered.
- What a browser cannot prevent: a photo of the screen, a second device, help from somebody in the room. Use the watermark as a
  deterrent, and supervision or Safe Exam Browser for exams that matter.
- Reading times come from the browser of the learner. They are a hint, not a proof, and never change a grade. Learners are told
  about them before they start. You can switch them off for the site or for a quiz.
- The Privacy API is implemented with export and deletion for page times, reading times and evidence.

## Known limitations

- If the login session ends during a page, an answer that was not saved yet is lost, as in every Moodle quiz. Autosave keeps
  the loss small.
- If questions are shuffled, an exhibit can end up on another page than its questions. The page *Case pages* warns you.
- Extra time for pages needs a time limit in the settings of the quiz.
- QTI: other kinds of items are named after the import, and formulas arrive as plain text.
