# Agent instructions

Procedures for agents working on this project: follow the one that matches the task. These are instructions for development work; the prompts the application itself loads at runtime live in [`prompts/`](../../prompts/) and are not listed here.

- [Feedback triage](feedback_triage.md): after `./v3 import-instance`, turn new site feedback into feedback item changes.
- [Completion reconciliation prompt](feedback_completion_prompt.txt): after deployments, verify completed work, update task statuses directly and open a PR; no new feedback intake or application fixes.
- [Thread to pull request](thread_to_pr.md): when someone pastes a ZenMemes thread asking for a change, build it, open a PR, and reply in the thread. The person-facing side of this is [Contribute with an agent](../contribute_with_an_agent.md).
- [Backlog to pull request](backlog_to_pr.md): when a prompt from the Backlog page or `./v3 feedback start` names feedback item files, build them as one cycle and open a PR.
- [Image to theme](image_to_theme.md): when someone gives you an image and asks for a theme that looks like it, build it as an ordinary theme behind its own flag and open a PR.
- [Nightly discovery run](nightly_discovery.md): what an unattended nightly run does, from picking a question to posting the question and its answer, for any agent; the last section sets it up as a Claude Code scheduled task. Ilya's run reads [`docs/discoveries/candidates.txt`](../discoveries/candidates.txt).
- [Research questions](research_questions.md): how an agent takes the most-liked `#nextdiscovery` thread, researches it and answers in the thread. It replaces the nightly run once zenmemes.com's sweep has switched over.
- [Claude posting skill](claude_zenmemes_skill.md): the source of Claude's `zenmemes-posting` skill, which posts through `public/quill.py` and reports trouble to one standing thread. Edit it here, then install the same text in the skill.
