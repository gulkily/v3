> **Feature plan:** [Step 1](./speaker_byline_step1_solution_assessment.md) · [Step 2](./speaker_byline_step2_feature_description.md) · [Step 3](./speaker_byline_step3_development_plan.md) · [Step 4](./speaker_byline_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / `v3/speaker_byline` ([ledger](../effort_ledger/speaker_byline.md)), standing enrollment P2
Extended estimates: enabled
**Cycle estimate: 0.30**
Status: approved 2026-12-30 ("approved step 1"), Option A
Feedback item: none found in `docs/feedback/items/`

# Step 1: Solution Assessment — Speaker byline

## Original Query

[Screenshot of a ZenMemes post. The byline "ilyag · Dec 30" is at the top. The body starts with the line "bfeld:", then a blank line, then four paragraphs in bfeld's words.]

I would like a rule that would make this render with the byline at the bottom, and the module starting with the line "bfeld:". Let's talk about the hows and the whys?

Can we catalog the most likely/common false positives and make exceptions for them?

Basic Russian section too, please write step 1.

## Understood Intent

When a member posts another person's words under a speaker line, the card opens with the speaker. The poster's byline moves under the body and reads as "posted by", with no added words.

## Problem Statement

The byline at the top says "ilyag", but the first words are someone else's, so the reader corrects themselves one line in.

## Concepts touched

- [Post presentation](../../concepts/post_presentation.md): changed in every option (byline place).
- [Post body formatting](../../concepts/post_body_formatting.md): used unchanged; the body renders as it does now.
- [Render definitions](../../concepts/render_definitions.md): changed in Option C only.
- [Feature flags](../../concepts/feature_flags.md): used; one new flag in every option.
- Speaker line: proposed new entry.

## Shared by every option

- The rule changes the page only. The post file, its signature, its author and the `.txt` view stay as they are.
- "bfeld" stays plain text. It is not an identity and not a link.
- The byline keeps its text and link. It moves under the body, above the reaction row. `post_card.php` already places the byline there for the last post of a merged run.
- One feature flag turns the rule on and off.

## Option A — First-line shape, with an exception list

**Estimate: 0.30**

Storage changes: none.

A post has a speaker line when its first line is one word and a colon, alone on the line, with a blank line after it. A plain text file in the repo lists the words that are not speakers, such as "Update" and "Вопрос". The thread page checks each post when it draws the card. A post with a speaker line gets the byline under the body.

- Pro: people already write quotes this way; nothing to learn.
- Pro: a wrong match costs only a moved byline, and the fix is one added line in the list.
- Pro: lines with a value (`theme: gloss`, `claim: …`, links) never match, because the line must hold the word and colon alone.
- Con: the list is never complete. A language without a section passes its labels as speakers.
- Con: a speaker with two words ("Brad Feld:") does not match.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*

## Option B — A `quote:` line

**Estimate: 0.30**

Storage changes: none.

The poster writes `quote: bfeld` as the first line, in the same family as `theme:` and `author:`. The card shows "bfeld:" in its place and puts the byline under the body.

- Pro: exact; no exception list; two-word names work.
- Con: new language the poster must know. Posts already written as "bfeld:" stay as they are.
- Con: the stored text and the shown text differ by one line.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*

## Option C — Option A in every list

**Estimate: 0.55**

Storage changes: none planned. List rows show an excerpt, so the check needs the first line there; if that needs a read-model field, that is a stop-and-ask.

As Option A. In addition, board rows, Recent and the offline lists apply the same rule through the render definitions, with the helper written in PHP and in `helpers.js`.

- Pro: one post looks the same everywhere.
- Con: two copies of the rule and the list must agree.
- Con: list rows are short; a moved byline changes how the whole board scans.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*

## Recommendation

Option A, as a complete vertical slice: turn the flag on, open the bfeld post, see "bfeld:" first and "ilyag · Dec 30" under the body. Option C can follow as its own cycle after the rule has run on real posts for a while.

## Exception words (draft)

Compared without case and without punctuation, so "TL;DR:" matches `tldr`.

English:

- Status: update, edit, correction, addendum, errata, note, notes, ps, reminder, warning, caution, disclaimer, spoiler, spoilers, announcement, news, fyi, psa
- Framing: tldr, summary, context, background, overview, intro, abstract, preface
- Kind of post: question, poll, idea, ideas, proposal, thought, thoughts, request, bug, issue, feature, todo, task, fix, draft, wip, rfc
- List heading: agenda, minutes, steps, plan, goals, links, sources, references, example, examples, changelog, pros, cons, options, results, answer, ingredients, recipe
- Media: quote, lyrics, verse, hook, chorus, bars, freestyle
- Time: today, yesterday, tomorrow, now, tonight, and the seven day names
- Self: me, i, we, us
- Question and answer: q, a

Russian (basic):

- Status: обновление, апдейт, исправление, поправка, примечание, заметка, заметки, напоминание, внимание, важно, объявление, новости
- Framing: кратко, итог, итого, вывод, контекст, введение
- Kind of post: вопрос, опрос, идея, идеи, предложение, мысль, мысли, просьба, задача, черновик
- List heading: план, цели, шаги, ссылки, источники, пример, примеры, ответ, результаты, плюсы, минусы
- Media: цитата, текст, куплет, припев
- Time: сегодня, вчера, завтра, сейчас, and the seven day names
- Self: я, мы

Not on the list, on purpose:

- "Claude", "ChatGPT", "Human", "Anon": real speakers.
- Names that are also words ("Will", "Mark", "Hope", "Вера", "Надежда").
- The poster's own name. The rule fires and nothing is lost.

## Open questions

1. "Does the rule apply to replies, or only to a thread's first post?"
2. "Is one word strict enough, or do two words count as a speaker?"
3. "Is 'quote' an exception word, or does 'Quote:' also move the byline?"
4. "Is the feature flag on or off for a new site?"

## Effort snapshot

`v3/speaker_byline` · Step 1 intake and handoff · 2026-12-30 UTC · rater: Claude (single, exposed; `post_card.php`, `thread_root_card.php` and `thread.php` inspected before rating) · **0.30** for Option A (B 0.30, C 0.55; alternatives, not summed) · scope v1 from `4ee3cb3` · reference R1 · measured time unknown.

## Enhancement Requests

None.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*
