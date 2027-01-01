# Design and evidence

## Decisions, and what they cost

**An activity of its own, not a quiz rule.** An attempt in a quiz belongs to one person. A shared attempt would have meant writing into somebody's
exam. The price is a second entry in the course, and a gradebook in which the teacher has to take care that the first part does not count twice.

**One answer sheet, one person who types.** Merging what five people type at once works for a text, not for a drag and drop question. So the right to
type is a loan of 45 seconds that every save renews. If a laptop dies, the keyboard is free soon enough for the discussion to go on.

**"Saved" means saved.** The word appears only after the database has confirmed it. Each save names the state it is based on. If that is no longer the
newest one, nothing is stored and the team decides between both versions. A save that is sent twice, because only the reply was lost, counts once.

**The clock of the server decides.** The end of a round is worked out from the time, not from a task that runs every few minutes. A closed laptop or
a stopped cron does not change it.

**Moodle does the marking.** Questions, tries and points come from the question engine. The plugin only weighs two results against each other.

**Pages ask, the server does not call.** A team page asks for news every 4 seconds while something happens, otherwise every 10, and less often when the
server is slow. It is less elegant than an open connection, and it works on every Moodle server without extra software.

**No early hint.** Before the start, a student sees only a number: how many are still writing. Before the release, only that the team has handed in. The
combined result also waits for the mark of the quiz, because one could be worked out from the other.

## Evidence

Figures of version 1.0.0, from January 2027.

**Automatic tests.** 124 unit tests with 5,398 checks, on PostgreSQL and MariaDB, with Moodle 5.0 to 5.3. Seven browser scenarios with 151 steps play
an exam day from the quiz to the gradebook, refused pages and the accessibility of the main pages. Six tests cover the script that saves.

**Typing at the same time.** Eight programs typed into one answer for 20 seconds. PostgreSQL confirmed 2,757 saves and MariaDB 4,212. Each was there, in
order.

**Simulated exam days.** 30 days with late people, pauses, changed teams and 95 programs killed in the middle of saving: 853 answers and 600 results. A
second calculation outside of the plugin found no difference.

**A full lecture hall.** 400 simulated students in 100 teams with 40 questions, on one laptop that also had other work to do:

| | Figure |
|:--|:--|
| Start of all 100 teams | 0.2 to 0.3 seconds |
| A request for news, half of them faster than | 0.7 seconds |
| A request for news, 95 of 100 faster than | 2.1 seconds |
| Teams that handed in | 100 of 100 |
| Confirmed answers that were lost | 0 |

The same hall with the server switched off for 30 seconds, and once more with a server that accepts requests and does not reply: all 100 teams handed
in, and no confirmed answer was lost.

**Three browsers.** One team in Chromium, Firefox and WebKit, with error replies, a hanging server, a cut connection, a takeover of the keyboard and an
ended session.

**Appearance.** Every page at 390, 768, 1366 and 1920 pixels, in light and dark mode, from right to left, and with the themes Boost and Classic.

## Not tried yet

- A real class in a real room, with its Wi-Fi.
- Real phones and tablets. Only their screen sizes were tried.
- A screen reader used by somebody who depends on it.
- How much a team round slows down another quiz on the same server. The laptop was too busy for a figure worth printing.

None of these numbers replaces a rehearsal on your own site.
