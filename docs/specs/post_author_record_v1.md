# Post Author Record V1

This document defines the canonical append-only post-author record family: one
operator decision that a guest or unsigned post belongs to an account, without
rewriting the post.

## Scope and location

- One ASCII text file represents one move.
- Files live in `records/post-authors/<record-id>.txt`; the filename stem must
  match `Record-ID`, which keeps the `post-author-` prefix.
- There is no clear operation. A move is withdrawn by retracting or deleting the
  reply that made it.

## Format

Headers in `Key: Value` form, then one blank line, then an empty body. All
headers are required.

- `Record-ID`
- `Created-At`: RFC 3339 UTC, for example `2026-12-20T22:00:00Z`; orders moves
  of the same post
- `Target-Post-ID`: the post being moved (thread root or reply)
- `Assigned-Identity-ID`: `openpgp:` and 40 lowercase hex digits; the account
  the post moves onto
- `Assigned-Username`: the name as the operator typed it in the reply
- `Author-Identity-ID`: the operator who wrote the reply, in the same form
- `Source-Post-ID`: the signed reply whose `author:` line produced the record
- `Source-Post-SHA256`: SHA-256 of that reply's exact canonical bytes
- `Reason` (optional): `Author directive in reply`

## When one is written

The write path adds a record in the same commit as the reply only when all hold:

- `FORUM_POST_AUTHOR_DIRECTIVE_ENABLED` is on;
- the reply is signed and its author is a current operator;
- the reply's parent has no detached signature, is not retracted, and is not an
  account's bootstrap post;
- the name routes to an approved, unretired account.

Otherwise the reply posts as plain text and no record is written.

## Effect

For each target, the newest record (by `Created-At`, then `Record-ID`) whose
source reply still stands wins: present, not retracted, unchanged bytes, signed,
written by the record's author, and a reply to the target. The read model then
shows the target with that account as its author and counts it as verified. If
no record stands, the post shows as it was posted. Records keep counting if the
flag is turned off later or their writer stops being an operator.
