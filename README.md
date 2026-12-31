<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/hero-dark.svg"><img src="docs/images/hero-light.svg" width="100%" alt="Case Study Workspace, a rule for the Moodle quiz. Laboratory values stand on the left, the question on the right. Below, page 1 is closed and a late answer was refused, page 2 has 4:20 left, page 3 is not open yet."></picture>

<p align="center">
<a href="https://github.com/Fliega/moodle-quizaccess_case/releases"><img src="docs/images/button-download.svg" width="124" alt="Download"></a>
<a href="https://github.com/Fliega/moodle-qtype_exhibit"><img src="docs/images/button-exhibit.svg" width="208" alt="Exhibit, which it needs"></a>
<a href="docs/reference.md#security-and-privacy"><img src="docs/images/button-limits.svg" width="186" alt="What it cannot stop"></a>
</p>

In a Moodle quiz the material stands above the questions, and learners scroll up and down. Here it stays beside them. The quiz
itself is the one you know: attempts, autosave, grading, reports and all question types.

<table>
<tr>
<td width="50%" valign="top"><b>Only side by side?</b><br>Put an <a href="https://github.com/Fliega/moodle-qtype_exhibit">Exhibit</a> and its questions on one page of
the quiz. There is nothing to set.</td>
<td width="50%" valign="top"><b>An exam in stages?</b><br>Open <i>Case pages</i> in the quiz. Give a page a time limit, or close it for good when the learner goes on.</td>
</tr>
</table>

![Case pages: three pages of a quiz, each with a time limit and a lock](docs/screenshots/pages.png)

The server decides whether a page is open. A changed clock or a second window does not help. When the time of a page is over,
the answers are saved and the next page opens. Answers that arrive within the tolerance, 30 seconds unless you change it, still
count.

| Before the exam | |
|---|---|
| Set the rules early | They cannot be made stricter while learners are working on the quiz. |
| Do not shuffle | An exhibit can end up on another page than its questions. *Case pages* warns you. |
| Plan extra time | An override of 90 instead of 60 minutes also gives half as much again for each page. The quiz needs a time limit for this. |
| Use a browser | The Moodle app is refused, because it loads all pages at once. |

<details>
<summary><b>After the exam</b>: the passage that proves the answer, and what was read</summary>

<br>

In the review of any attempt, select a passage of the exhibit and link it to a question. Learners then see where the answer
was. The reading report shows the time for each tab and question, by highest and lowest quarter, and lists attempts with many
right answers and almost no reading.

Reading times come from the browser of the learner. They are a hint, not a proof, and never change a grade. Learners are told
before they start, and you can switch them off.

![Reading report with the median time for each tab](docs/screenshots/report.png)

</details>

<details>
<summary><b>Bring your cases along</b>: import of QTI 2.1, 2.2 and 3.0</summary>

<br>

Passages become exhibits. Choice, gap and essay items become questions next to them. Other kinds of items are named after the
import, and formulas arrive as plain text.

</details>

## Quality

<details>
<summary>74 unit tests, and 50 learners changing the page at the same moment. Not tried in Safe Exam Browser.</summary>

<br>

| What | How much (version 1.0.2; the rows marked * were measured with 1.0.1) |
|---|---|
| Unit tests | 74 tests with 259 checks: Moodle 4.5 and 5.3, each with PostgreSQL and MariaDB |
| Browser tests | 14 scenarios with 227 steps in Chrome, on 4.5 and 5.3, with accessibility checks |
| JavaScript tests | 49 tests, also with a server that refuses, hangs or has ended the login |
| Page rules | answers sent to closed pages, changed requests, two windows, web services, reading ahead |
| Trial course * | 60 learners, 55 finished attempts, 17 questions of all standard types, on 4.5 and 5.3; saved and restored on 5.3 |
| Load * | 50 learners at once on a busy laptop: a page change took 1.0 to 1.2 seconds (median), all answers were stored |
| Outages * | server refusing, silent or answering 503 as the time of a page ends: the page waits, then goes on by itself |

Not tested: this version in Firefox (1.0.1 was), Safe Exam Browser, real phones and tablets, a screen reader used by a person, and Safari itself; its engine WebKit
was tried with the main cases. The [test plan](docs/TEST_PLAN.md) lets you repeat the cases on your own site.

</details>

**Install** on Moodle 4.5 to 5.3: first [Exhibit](https://github.com/Fliega/moodle-qtype_exhibit), then this ZIP, both under
*Site administration > Plugins > Install plugins*. The folder is `mod/quiz/accessrule/case`, from Moodle 5.1 under `public/`.

---

[Reference](docs/reference.md) | [Upgrades](UPGRADING.md) | [Changes](CHANGELOG.md) | [Help](SUPPORT.md) | [Security](SECURITY.md) | [Contribute](CONTRIBUTING.md) | [GPL v3 or later](LICENSE), by [Fliega](http://fliega.com), no warranty
