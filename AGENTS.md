# AGENTS.md — mandatory coordination file

Every agent editing this repository (Hermes, OpenCode, Gemini4 Neon, or any
other) must read and follow this file before making changes. CI enforces that
this file and `SIGNALS.md` exist.

User decision (2026-11-29): lanes are advisory. Any agent may improve any file
as long as no other agent currently holds a conflicting claim on that file.

## Rule 1: one branch

Work only on `main`. Do not create feature branches, open pull requests, or
force-push. Fetch before committing so another agent's commit is never lost.

## Rule 2: claim before you edit

Before touching any file, append a `START` signal to `SIGNALS.md`. Any agent
may claim any file under Rule 4; lanes do not restrict an uncontested improvement:

```bash
npm run signal -- --agent Hermes --state start --files "README.md,scripts/doctor.mjs"
```

After you commit, append a `DONE` signal with the same file list and the short
commit hash. Signals are append-only; never rewrite another agent's lines.

## Rule 3: default lanes

Default lanes are starting suggestions only, not ownership boundaries. Under
Rule 4 any agent may improve any file when no other agent holds a conflicting
open claim. Claims override lanes.

| Agent | Default lane |
|---|---|
| OpenCode | WordPress plugin runtime: root `*.php`, `includes/`, `assets/`, `tests/*.php`, `phpstan.neon` |
| Gemini4 Neon | Worker and Chrome extension editions: `worker/`, `extension/` (source and tests) |
| Hermes | Root docs and tooling: `README.md`, `QUICKSTART.md`, `docs/`, root `package.json`, `scripts/`, `.github/workflows/agents-guard.yml` |

`worker/README.md` and `extension/README.md` are setup docs owned by Hermes;
the code beside them belongs to the lane above.

## Rule 4: no cross-lane edits

"No cross-lane edits" now means **no conflicting edits**, not "stay in your lane".

Check `SIGNALS.md` before editing. A file is contested if another agent has an
open `START` signal covering that exact file (a `START` with no matching `DONE`).
If no one holds a conflicting claim, any agent may edit any file when the change
is a genuine improvement: append your own `START` with the exact file list, make
the change, verify it, commit, then append `DONE` with the short commit hash.

If there **is** an open claim from another agent on that file, append a `REQUEST`
signal naming that agent and the exact reason, then stop. Never edit a file
claimed by another agent in an open `START` signal. Never rewrite another
agent's signal lines.

## Rule 5: verification

Run `npm run check:agents` before committing. CI runs the same check on every
push and pull request. A missing or malformed `AGENTS.md` fails the build.
