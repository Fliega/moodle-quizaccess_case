# Case Study Workspace for Moodle

A quiz rule that shows exhibits next to the questions, gives pages their own time limit, and closes pages that were left.

[![CI](https://github.com/Fliega/moodle-quizaccess_case/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Fliega/moodle-quizaccess_case/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/Fliega/moodle-quizaccess_case?include_prereleases&label=release)](https://github.com/Fliega/moodle-quizaccess_case/releases)
![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
[![License: GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)](LICENSE)

[Features](#features) · [The suite](#the-suite) · [Compatibility](#compatibility) · [Quality](#quality) ·
[Installation](#installation) · [Usage](#usage) · [Changelog](CHANGELOG.md) · [Support](SUPPORT.md)

![Quiz with the patient chart on the left and the questions on the right](docs/screenshots/attempt.png)

## Overview

In a Moodle quiz, material stands above the questions, and learners scroll up and down. This plugin puts it next to them. It
works with the quiz you know: attempts, autosave, grading, reports and all question types stay as they are.

For exams with several stages, a page can have a time limit, and it can close when the learner goes on. The server decides
whether a page is open. A changed clock or a second window does not help.

## The suite

| Plugin | What it adds | With this plugin |
| --- | --- | --- |
| [Exhibit](https://github.com/Fliega/moodle-qtype_exhibit) (`qtype_exhibit`) | The material: tabs, highlighter, notes, tools, watermark, tabs that open later | Required. Install it first. |
| **Case Study Workspace** (`quizaccess_case`) | Two panes in the quiz, time limits and locks for pages, evidence in the review, reading report, QTI import | This plugin |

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

![Time limits and locks for the pages of a quiz](docs/screenshots/pages.png)

**Afterwards**

- Evidence: link a passage of the exhibit to a question. In the review, learners see where the answer was
- Reading report: time for each tab and question, by highest and lowest quarter, and what was marked most
- Attempts that deserve a look: many right answers in far less time than usual, almost without reading

![Reading report with the median time for each tab](docs/screenshots/report.png)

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
| Release | 1.0.1 (stable) |
| Dependencies | [`qtype_exhibit`](https://github.com/Fliega/moodle-qtype_exhibit) 1.0.0 |

## Quality

| What | How much (version 1.0.1) |
| --- | --- |
| Unit tests | 56 tests with 197 checks, on Moodle 4.5, 5.0 and 5.3 with PostgreSQL, on 4.5 with MariaDB and on 5.3 with MySQL 8.4 |
| Browser tests | 12 scenarios with 185 steps, on Moodle 4.5 in Chrome and on 5.3 in Firefox |
| Accessibility | Automatic WCAG 2.2 AA checks of the workspace and of the page rules, within the browser tests |
| Security | Answers sent to closed pages, changed requests, two windows, web services, reading ahead, attempts and groups of others |
| Trial with a full course | 60 learners, 55 finished attempts, 17 questions of all standard types, on Moodle 4.5 and 5.3 |
| Load | 50 learners at the same moment on a laptop that was busy with other work: a page change took 1.0 to 1.2 seconds (median), all answers were stored |
| Failures | Server refuses, does not answer or answers with error 503 when the time of a page ends: the page waits, then goes on by itself |
| Work without a connection | With the plugin Resilient on Moodle 5.3: answers, notes and highlights kept over a reload and saved later |
| Backup | Course of the trial saved and restored on Moodle 5.3: attempts, rules, page times and reading times in the copy |
| Other question types | STACK with JSXGraph, LTI, Sketch and Multistage used next to an exhibit on Moodle 5.3 |
| Appearance | Looked at from 390 to 1920 pixels wide, in light and dark mode and in a language written from right to left |

Not tested: Safe Exam Browser itself, real phones and tablets, a screen reader used by a person, and Safari itself. Its engine
WebKit was tried with the main cases. The figures come from test sites and do not replace a trial on your own site. The [test plan](docs/TEST_PLAN.md) describes the cases and the test
data.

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

## Support and contributing

- Questions, bug reports and feature requests: [SUPPORT.md](SUPPORT.md)
- Security problems: [SECURITY.md](SECURITY.md)
- Development and pull requests: [CONTRIBUTING.md](CONTRIBUTING.md), [test plan](docs/TEST_PLAN.md)
- Version history: [CHANGELOG.md](CHANGELOG.md)
- Notes on upgrades: [UPGRADING.md](UPGRADING.md)

## License

Copyright 2026 [Fliega](http://fliega.com). Licensed under the [GNU General Public License v3 or later](LICENSE).
Provided without warranty; use at your own risk.
