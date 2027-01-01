# Reference

## Settings

| Setting | Start value | Remark |
|:--|:--|:--|
| *Quiz for the individual part* | the first quiz that fits | Must be in the same course. Only read, never changed |
| *How the team round works* | *Talk it through* | *Talk it through*, *Scratch card* or *Exam* |
| *What counts* | follows the choice above | *Nothing*, *The team round alone* or *Both parts together* |
| *Share of the individual part (%)* | 85 | 1 to 99. The rest is the share of the team |
| *Nobody gets less than alone* | on | Only with *Both parts together* |
| *Result alone is taken from* | the whole quiz | Or only from the questions the teams get |
| *Maximum grade* | 100 | |
| *Time for the team round* | 30 minutes | 1 minute to 8 hours |
| *People in a team* | 4 | At most 12 in a team and 400 teams |
| *Start* | *All together* | *Team by team* for people with extra time |
| *Teachers see who saw an answer differently* | on | The team always sees it. Without the tick, teachers see how many, and the reasons |
| *Show results to students* | by button | Or at a date, or when all teams have handed in |
| *Show the right answers too* | on | |
| *Ask what changed their mind* | no | Or private, or readable for teachers. Never marked |

Quiz, questions and rules are fixed once the first team has started.

## How the result is made

`I` is the result alone, `G` that of the team, both in percent. `w` is the share of the individual part.

| *What counts* | Result |
|:--|:--|
| *Nothing* | No mark |
| *The team round alone* | `G` |
| *Both parts together* | `w * I + (1 - w) * G` |
| the same, with *Nobody gets less than alone* | the larger of `I` and the line above |
| did not take part in the team round | `I` |
| excused | no result |

With 85 to 15:

| Alone | Team | Together | Nobody gets less than alone |
|--:|--:|--:|--:|
| 70 | 90 | 73 | 73 |
| 95 | 90 | 94.25 | 95 |
| 0 | 80 | 12 | 12 |
| 60 | did not take part | 60 | 60 |

A mark that changes in the quiz changes the result here, at once and again every night. A mark you have typed over or locked in the gradebook stays.

## Question types

Multiple choice, true/false, matching, short answer, numerical, calculated (three kinds), select missing words, drag and drop into text, onto an
image and as markers, ordering, and essay without files. Descriptions are shown without an answer.

- **Random questions:** people had different ones. The team gets one that somebody of the team had.
- **A question edited during the exam:** the team gets the version most people had.
- **Calculated questions:** the team gets the numbers of one member.
- **Drag and drop, essay:** people who follow see the answer as text and press a button to see it in the question.

Other question types can join through the hook `\mod_twostage\hook\question_type_support`.

## Permissions

| Capability | Who has it at first | Allows |
|:--|:--|:--|
| `mod/twostage:addinstance` | Teacher, manager | Add the activity |
| `mod/twostage:view` | Everybody in the course | See it |
| `mod/twostage:participate` | Student | Take part in a team |
| `mod/twostage:conduct` | Teacher, non-editing teacher, manager | Form teams, start, pause, end |
| `mod/twostage:grade` | Teacher, non-editing teacher, manager | Mark open answers, correct who took part |
| `mod/twostage:viewreports` | Teacher, non-editing teacher, manager | Answers, results and figures of teams |
| `mod/twostage:release` | Teacher, manager | Show the results |

Choosing a quiz also needs `mod/quiz:viewreports`. With separate groups, a teacher sees, starts and exports only the own groups. A teacher in no
group sees no team.

## Data

| Table | Content |
|:--|:--|
| `twostage`, `twostage_question` | The activity and the questions the teams get |
| `twostage_team`, `twostage_member` | Teams, people, who was in the room and who took part |
| `twostage_answer`, `twostage_opinion` | Shared answers, agreement and reasons |
| `twostage_result`, `twostage_note` | Results, and what changed somebody's mind |
| `twostage_log` | Start, pause, keyboard, hand-in, changes of teams |

- No data leaves Moodle.
- An export holds a person's own opinions, notes and results and the shared answers, without the names of the others.
- Deleting a person removes opinions, notes and the name. The shared answer of the team stays, because it belongs to the others too.
- A backup with users holds teams, answers and results. Private notes are left out. A team that was still working is handed in with what it had.
- Figures appear only from five people on. With fewer, they would say more about a person than about a question.

## Tasks

| Task | When | Work |
|:--|:--|:--|
| *Hand in the answers of teams whose time is over* | every 5 minutes | Tidies up. The end of the round does not depend on it |
| *Calculate results of two-stage exams again* | once every night | Catches marks that were changed without notice |

Messages about results are sent in the background. Without a running cron, students get no message and planned dates are not kept.

## For developers

| Hook | Use |
|:--|:--|
| `\mod_twostage\hook\individual_part_ready` | Say that answers of a person are still on their way, for example after an outage |
| `\mod_twostage\hook\question_type_support` | Declare a question type as fit for teams |

Events: `round_started`, `round_paused`, `round_ended`, `team_changed`, `team_handed_in`, `keyboard_passed`, `answer_marked`, `results_released`. None
of them contains an answer or a mark.
