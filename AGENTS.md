# AGENTS.md — mandatory coordination file

Every agent editing this repository (Hermes, OpenCode, Gemini4 Neon, or any
other) must read and follow this file before making changes. CI enforces that
this file and `SIGNALS.md` exist.

## Rule 1: one branch

Work only on `main`. Do not create feature branches, open pull requests, or
force-push. Fetch before committing so another agent's commit is never lost.

## Rule 2: claim before you edit

Before touching any file, append a `START` signal to `SIGNALS.md`:

```bash
npm run signal -- --agent Hermes --state start --files "README.md,scripts/doctor.mjs"
```

After you commit, append a `DONE` signal with the same file list and the short
commit hash. Signals are append-only; never rewrite another agent's lines.

## Rule 3: default lanes

Claims override lanes. These are starting boundaries, not permanent ownership.

| Agent | Default lane |
|---|---|
| OpenCode | WordPress plugin runtime: root `*.php`, `includes/`, `assets/`, `tests/*.php`, `phpstan.neon` |
| Gemini4 Neon | Worker and Chrome extension editions: `worker/`, `extension/` (source and tests) |
| Hermes | Root docs and tooling: `README.md`, `QUICKSTART.md`, `docs/`, root `package.json`, `scripts/`, `.github/workflows/agents-guard.yml` |

`worker/README.md` and `extension/README.md` are setup docs owned by Hermes;
the code beside them belongs to the lane above.

## Rule 4: no cross-lane edits

If you need a file in another lane, append a `REQUEST` signal naming the owner
and the exact reason, then stop. Wait for the owner to claim and release it.
Never edit a file claimed by another agent in an open `START` signal.

## Rule 5: verification

Run `npm run check:agents` before committing. CI runs the same check on every
push and pull request. A missing or malformed `AGENTS.md` fails the build.
