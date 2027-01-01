# Two-stage exam

**Students answer a quiz alone. Then they answer the same questions again, as a team, while everybody still remembers what they wrote.**

After a usual exam, everybody goes home and the questions are forgotten. In a two-stage exam, also called a collaborative exam, people first show what
they know on their own. Then they have to explain their answers to each other and agree on one.

**Use it** for a practice test, a quiz in class or a midterm, when everybody is in the same room and you have about 20 to 30 minutes left for a second
round. **Do not use it** when people sit in different places, or for an exam that counts if your regulations do not allow a team mark.

> [!NOTE]
> I built it because I find the idea fun, not because of a study or because somebody asked for it. So there is no promise here that people learn more.
> Try it, and see whether your class enjoys it.

<img src="docs/images/overview.svg" width="100%" alt="Usual exam: four people answer B, A, B and C, and go home. Two-stage exam: the same four answer alone first, then sit together and agree on one shared answer, B.">

The first part is a normal Moodle quiz. This activity adds the second part: it forms the teams, gives each team one shared answer sheet, keeps the
time for the whole room and works out the marks. The quiz itself is only read, never changed.

Here is one question, first alone and then as a team:

<img src="docs/images/idea.svg" width="100%" alt="Animation of 15 seconds. Four people answer alone whether twice the speed means double or four times the kinetic energy. As a team they start with double. Mara says that the speed is squared, Samira concludes that it is four times as much, and Tom agrees. The team changes the answer to four times, and it is saved.">

## What the team sees

<img src="docs/images/team-page.svg" width="100%" alt="Left, the laptop of Team 7: 24 minutes left, Mara is typing, the answer is saved, and Samira sees it differently and says why. Right, the phone of Samira with the same question and the buttons I agree and I see it differently.">

One laptop on the table is enough. Everybody else can follow on their own phone, agree, or say why they see it differently. Nobody has to agree
before the team goes on.

## What happens when ...

The numbers are examples.

### ... two people are still writing alone?

<img src="docs/images/scene-1.svg" width="100%" alt="Three steps. 38 of 40 have finished and two are still writing. Then all 40 have finished and ten teams are ready. One button starts the round for all teams with 30 minutes.">

**Teacher:** waits for the last two, then presses one button. **Students:** see their team and their place, but no question yet.

### ... somebody else wants to type?

<img src="docs/images/scene-2.svg" width="100%" alt="Three steps. Mara types and Jonas follows. Jonas asks for the keyboard and the question appears on the screen of Mara. Jonas types. Without an answer the keyboard is free after 45 seconds.">

**The team:** passes the keyboard on. Two people can never overwrite each other. **Teacher:** nothing to do.

### ... the network fails?

<img src="docs/images/scene-3.svg" width="100%" alt="Three steps. The network is gone and the page says Not saved. The answer of 92 volts stays on the page, which tries again. The network is back and the answer is saved without a click.">

**The team:** leaves the page open and keeps talking. **Teacher:** can pause the clock for one team or for all. The lost time is given back.

### ... a strong student ends up in a weak team?

<img src="docs/images/scene-4.svg" width="100%" alt="Three steps. Alone 90 percent, the team 60 percent. With 85 to 15 that would be 85.5 together. Nobody gets less than alone, so the 90 counts.">

**Teacher:** leaves *Nobody gets less than alone* ticked. **Student:** reads in one sentence how the result was made.

## After the round

Each student sees three things side by side: the own answer, the answer of the team and the right one.

You see which questions to bring up again in the next lecture. The ones that even the teams got wrong come first, with the reasons people gave.

## What it cannot do

- **It needs the network.** Short gaps are bridged. In a long outage you can only pause.
- **No uploads.** Fourteen question types of Moodle work, essays included. The set-up names every question of your quiz that does not.
- **It does not watch anybody.** That remains the job of the people in the room.
- **Not in the Moodle app,** and not for teams in different places: there is no chat and no video.
- **Not yet tried:** a real lecture hall, real phones, and a screen reader used by somebody who depends on it.

## Set it up

You need Moodle 5.0 to 5.3 and PHP 8.2 or later. Nothing else.

1. Copy the folder to `mod/twostage`, from Moodle 5.1 on to `public/mod/twostage`, and run the upgrade.
2. In your quiz, allow one attempt, and take away the ticks that show answers or marks right after it.
3. Add a *Two-stage exam* to the same course and choose the quiz. A label says whether it fits.
4. Choose how the round works: *Talk it through*, *Scratch card* or *Exam*.
5. Open *Rehearsal* and answer a few questions yourself. Your students notice nothing.

On the day, open *Exam day*, form the teams and press *Start the team round*.

## Read more

| You want to | Page |
|:--|:--|
| Prepare and run an exam day | [Exam day, step by step](docs/exam-day.md) |
| Help a team now | [When something goes wrong](docs/exam-day.md#when-something-goes-wrong) |
| Look up a setting, a mark or a permission | [Reference](docs/reference.md) |
| Know how it is built and what was tried | [Design and evidence](docs/design.md) |
| Test it yourself | [Test plan](docs/TEST_PLAN.md) |

Found a fault, or ran a round with a real class? Please [tell me how it went](https://github.com/nexterday/moodle-mod_twostage/issues).

## Colophon

| Version | Checks | Moodle | Licence |
|:--|:--|:--|:--|
| [1.0.0, beta](CHANGELOG.md) | [Run on every change](https://github.com/nexterday/moodle-mod_twostage/actions) | 5.0 to 5.3 | [GNU GPL v3 or later](LICENSE) |

Copyright 2027 [Nexterday](https://github.com/nexterday). Use at your own risk.
