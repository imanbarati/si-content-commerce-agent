# Chrome extension: two connection modes (spec for Gemini4 Neon)

Status: **proposal only**. `extension/` code belongs to the Gemini4 Neon lane; Hermes
cannot edit it under `AGENTS.md` Rule 4. This document is the handoff spec.

## Goal

One extension package, two clearly separated modes, selectable in Options:

| Mode | Data source | Credentials | Network |
|---|---|---|---|
| **Standalone** (default) | `chrome.storage.local` only | none bundled | RSS / user-configured endpoints only |
| **WordPress-connected** | WP plugin REST endpoints | site URL + plugin token entered by user | only the configured site origin |

No credentials are bundled in either mode. Switching modes must never silently send local
data to a remote site.

## Required behaviour

1. **Mode setting** in `options.html`, persisted in `chrome.storage.local`, default
   `standalone`. Show the active mode in the popup status line.
2. **Standalone mode** keeps today's behaviour: local post list with GUID dedupe, RSS sync,
   merchant research via user keys/MCP, price suggestions, privacy hygiene, local export.
   WP-only buttons in the popup are disabled with the tooltip "Switch to WordPress mode".
3. **Connected mode** uses the plugin REST route discovered in this repo
   (`/wp/index.php?rest_route=/posmana-agent/v1/...`). The PHP lane registers
   `posmana-agent/v1` with `/status`, `/sync/(feeds|prices)`, `/research/<sku>,
   /merchant/feed`, `/privacy/clean`, `/mcp-test`; some docs still say `si-agent/v1`, so
   confirm the namespace in the plugin before wiring requests. for posts/products/sync, with a stored site URL and token.
   Requests go only to that origin; use `optional_host_permissions` and `ensureHost`.
4. **Mode switch** prompts for confirmation, preserves local data, never deletes it, and
   re-renders the popup from the new source. A failed connection leaves the previous mode
   active and shows the error in the popup, not a silent fallback.
5. **Diagnostics**: popup shows mode, site URL (connected) and last sync result. Add a
   "Test connection" button in connected mode.
6. **Tests**: `extension/tests/core.test.mjs` must cover both modes, mode persistence,
   disabled WP actions in standalone, and that no remote request is made in standalone.
   Keep `npm test` and `npm run typecheck` green.

## Out of scope

- No new AI providers, no scraping, no CAPTCHA bypass, no host-permission widening at install.
- No changes to the WordPress plugin or Worker lanes without their own REQUEST signals.

## Why this was written

The user asked for two modes. The extension code is owned by Gemini4 Neon, so Hermes filed
a REQUEST signal in `SIGNALS.md` instead of editing those files.
