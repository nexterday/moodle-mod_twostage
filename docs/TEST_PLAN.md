# Test plan

For people who want to try the activity by hand, take over testing or trace a fault. The boxes stay empty here: tick them in your own copy.

| Tester | Date | Plugin | Moodle, PHP, database | Browsers and devices |
|:--|:--|:--|:--|:--|
| | | | | |

## Test site

Moodle 5.0 to 5.3, PHP 8.2 to 8.4, PostgreSQL or MariaDB. Use a site without real people: the script below deletes and creates the course with the
short name you give it.

From the folder of the plugin inside of Moodle:

```
php tests/trial/seed.php --password=<choose one> --students=20 --writing=2 --absent=1
```

| Option | Meaning | Standard |
|:--|:--|--:|
| `--students` | People `s001`, `s002` and so on | 20 |
| `--questions` | Questions in the quiz, taken again from the start after 13 | 13 |
| `--writing` | How many are still writing alone | 0 |
| `--absent` | How many never started | 0 |
| `--attempts` | Attempts allowed in the quiz | 1 |
| `--course` | Short name of the course | `PHYS` |

You get the course "Physics & Engineering 1", the staff `teacher` and `assistant`, and the quiz "Midterm, part 1: alone" with every question type a team
can answer. Some names are long, written from right to left or look like code: that is intended. Cron has to run every minute, or start it by hand.

Before each round, add a *Two-stage exam* to the course and choose the quiz.

## Quick check, 15 minutes

Two browsers, or one and a private window. `teacher` in the first, `s001` in the second.

- [ ] TP-01 Add the activity with the choice *Exam*. The label of the quiz says that it fits.
- [ ] TP-02 Form teams of four by drawing. Nobody is alone.
- [ ] TP-03 `s001` sees the team and "Your part is saved", but no question.
- [ ] TP-04 Press *Start the team round*. The page of `s001` changes to the questions by itself, or offers *Go to your team*.
- [ ] TP-05 `s001` takes the keyboard and answers question 1. The page says "Saved" with the time.
- [ ] TP-06 Log in as a second member of the team, for example on a phone. The answer is there, and so is the name of the person who types.
- [ ] TP-07 The second person presses *I see it differently* and gives a reason. `s001` reads it within ten seconds.
- [ ] TP-08 The second person asks for the keyboard, `s001` hands over, the second person types.
- [ ] TP-09 *Pause*: both pages say so. *Go on*: the clock shows the time from before the pause.
- [ ] TP-10 *End now*. Both pages leave the questions.
- [ ] TP-11 Mark the essay. *Results* shows a number and how it was made for each person.
- [ ] TP-12 *Show results to students*. `s001` sees the own answer, the answer of the team and the right one.

## Setting up

- [ ] TP-20 Choose a quiz that allows two attempts, and one that shows right answers after the attempt. Both are named on the start page with a button to
  the setting. With the second one, the round cannot start.
- [ ] TP-21 Put a question with a file upload into the quiz. The list of questions says why teams cannot answer it, and the others can be chosen.
- [ ] TP-22 Enter 0, 100 and 85 as the share of the individual part. Only 85 is accepted, and the example changes while typing.
- [ ] TP-23 Start a round, then open the settings. Quiz, questions and rules are fixed, and a sentence says why.
- [ ] TP-24 *Rehearsal* as `teacher` on a laptop and a phone at once. Both devices show the same sheet. `s001` notices nothing. Delete it: nothing is left
  under *Results*.
- [ ] TP-25 A course without a quiz: the form says what to do first.

## Teams

- [ ] TP-30 21 people in teams of four: nobody is alone, and no team is more than one person larger than another.
- [ ] TP-31 From groups of the course, with one group of nine: it is divided.
- [ ] TP-32 With codes: `s001` types a wrong code several times. After some tries the page asks to wait a minute.
- [ ] TP-33 *Mix strong and less strong people*: no page, also not as `s001`, says that this was used.
- [ ] TP-34 Move somebody by drag, and somebody else with *Change* and only the keyboard. Both work.
- [ ] TP-35 Move `s001` to another team while the page of `s001` is open. It shows the new team.
- [ ] TP-36 Start with two people still writing. Their names are listed, and the button asks first.
- [ ] TP-37 *Team by team*: a team starts while another one still has somebody writing.
- [ ] TP-38 After the start, add a latecomer. Moving somebody between two teams is refused.

## The round

- [ ] TP-40 Answer every question type once. After a reload, the answer is still there.
- [ ] TP-41 *Talk it through*: after *Check*, everybody in the team sees whether it was right, without pressing anything.
- [ ] TP-42 *Scratch card*: wrong, then right. Everybody sees both, and the points are lower than for the first try.
- [ ] TP-43 Close the laptop of the person who types. After 45 seconds somebody else can take the keyboard.
- [ ] TP-44 Open the page twice as the same person. One window types, the other one offers *Type here*.
- [ ] TP-45 Press *Hand in* with two questions empty and one reason open. Both are named before the confirmation.
- [ ] TP-46 Let the time run out with all browsers closed. The team has handed in what was saved.
- [ ] TP-47 *More time* for one team. Only its clock changes.
- [ ] TP-48 The projector shows teams, places and the clock, and never who is late or absent.

## Outages

Use the developer tools of the browser to cut the network, or pull the cable.

- [ ] TP-50 Cut the network, type "92 volts". The page says *Not saved yet*. Connect: it is saved without a click, and the others see it.
- [ ] TP-51 Cut the network of `s001` and type. Meanwhile somebody else takes the keyboard after 45 seconds and answers the same question. Connect
  `s001`: both versions are shown, nothing is overwritten, and the choice works in both directions.
- [ ] TP-52 Delete the session cookie of `s001`, then type. The page says that the login has ended. Log in again in this tab and open the activity: the
  text is offered.
- [ ] TP-53 Stop the web server for 30 seconds during the round, then start it. Every team goes on with what it had.
- [ ] TP-54 Freeze the web server for 30 seconds, so that requests hang. The page says *Not saved yet* after about twelve seconds.

## Marks and results

- [ ] TP-60 The examples in the [reference](reference.md#how-the-result-is-made), with the same numbers.
- [ ] TP-61 Hide the mark of the quiz and show the results. Nobody gets a message or a result. Show the mark: the results appear.
- [ ] TP-62 Change a mark in the quiz. The result changes here and in the gradebook.
- [ ] TP-63 Type over a result in the gradebook, then change the quiz again. The typed mark stays.
- [ ] TP-64 Say that somebody did not take part. The own part counts in full. Excuse somebody: no result.
- [ ] TP-65 Plan the release for a minute ahead and run cron. The results are there, and each person has one message without a mark in it.
- [ ] TP-66 *Questions for the next lecture* with four people: no figures. With five: figures.
- [ ] TP-67 Delete the quiz during the round. The teams can finish, and the individual part is shown as open, not as zero.

## Who sees what

- [ ] TP-70 As `s001`, open `conduct.php`, `mark.php`, `report.php`, `questions.php` and `rehearse.php` with the number of the activity. Each says that you
  have no permission.
- [ ] TP-71 As a student who still writes alone, open `team.php`. No question appears, also not in the source of the page.
- [ ] TP-72 As a member of Team 1, change `teamid` in a request to that of Team 2. It is refused.
- [ ] TP-73 Separate groups, a teacher in group A. Only teams of group A in every list, in the download and on the projector. In no group: no team.
- [ ] TP-74 `<b>Ann</b>` and a reason "p<0.05" appear exactly like this on every page, in messages and in the download.

## Life of the data

- [ ] TP-80 Duplicate the activity: same settings, no teams.
- [ ] TP-81 Back up with people during a round and restore as a new course. Teams and answers are there, and the running team has handed in.
- [ ] TP-82 Reset the course. Teams are gone, settings stay.
- [ ] TP-83 Export and delete the data of `s001` under *Privacy and policies*. No names of others are in the export, and the sheet of the team stays.
- [ ] TP-84 Update a site that holds a round. Number of teams, answers and results is the same as before.

## Appearance

- [ ] TP-90 Every page at 390, 768, 1366 and 1920 pixels, light and dark. Nothing is cut off, and the results of a person become a card on narrow
  screens.
- [ ] TP-91 A language written from right to left.
- [ ] TP-92 A whole round with the keyboard alone, and once with a screen reader. It announces who types and what was saved, and not every second.
- [ ] TP-93 A real phone for somebody who follows and a tablet for somebody who types, including drag and drop.

## Automatic tests

After the set-up of PHPUnit and Behat described on moodledev.io, from the root of Moodle:

```
vendor/bin/phpunit --testsuite mod_twostage_testsuite
vendor/bin/phpunit --filter=test_regrade_of_the_quiz --testsuite mod_twostage_testsuite
php admin/tool/behat/cli/run.php --tags=@mod_twostage
```

The script that saves has its own tests. They need Node 20, no Moodle and no browser:

```
node --test tests/js/saver.test.mjs
```

A pass is a line with `OK`, and no skipped test.

## Real test

To repeat the figures in [Design and evidence](design.md#evidence):

| Trial | Command, in the folder of the plugin | Pass |
|:--|:--|:--|
| Eight people type into one answer | `php tests/trial/parallel.php --people=8 --seconds=20` | Every confirmed save is there, in order |
| Exam days with faults | `php tests/trial/days.php --days=10 --seed=1` | `0 faults`. Another seed gives other days |
| A full lecture hall | `seed.php` with `--students=400 --questions=40`, then `node tests/trial/load.mjs --site=<address> --cm=<number> --password=<as above>` | `confirmed but lost: 0`, all teams handed in |

`days.php` needs a quiz in which every attempt is marked and the mark is visible. For the outages, stop or freeze the web server for 30 seconds while
`load.mjs` runs.

| Measured in January 2027, version 1.0.0 | Figure |
|:--|--:|
| People, teams, questions | 400, 100, 40 |
| Start of all teams | 224 to 262 ms |
| Request for news, median | 665 ms |
| Request for news, 95 of 100 faster than | 2,093 ms |
| Confirmed answers lost, also with outages | 0 |

One laptop ran the server, the database and all simulated people, beside other work. A server of your own should be faster.

## Tracing a fault

1. *Site administration > Development > Debugging* on *Developer*, then repeat the step.
2. The console and the network tab of the browser: requests are named `mod_twostage_...`.
3. The table `twostage_log` holds who started, paused, took the keyboard and handed in, with the time.
4. *Site administration > Server > Tasks > Task logs* for results or messages that do not appear.

| You see | Often the cause |
|:--|:--|
| The round cannot be started | The quiz shows answers too early, or somebody can still begin it. The start page names it |
| No result for a person | An open answer of the team, or an attempt in the quiz that is not marked |
| Results shown, but students see none | The mark of the quiz is still hidden |
| No messages, planned date passed | Cron does not run |

A report needs: versions of Moodle and the plugin, browser, role, the steps, and what you expected.
