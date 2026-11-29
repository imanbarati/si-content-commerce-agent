# Goals — Chrome extension edition

Living list, in the same style as `posmana-android/GOALS.md`. Status changes only after a
verified run — never on intent. The extension code lane is Gemini4 Neon; Hermes wrote this
file with the user's explicit authorization and appended the coordination signals.

## Achieved

| Goal | Evidence |
|---|---|
| Manifest V3 extension loads as a source folder | `extension/manifest.json` uses MV3 service worker `background.js` with `type: module`; static files `popup.html`, `options.html`, `privacy.html`, icons present. Loading in Chrome has **not** been verified in this session. |
| Two connection modes exist | `DEFAULT_SETTINGS.mode = 'standalone'`; Options has mode select, WP fields and Test connection; popup shows `Standalone` or `WordPress`. Commits `fcf3337`, `3a1909f` on `main`. |
| Standalone mode makes no WordPress request | `background.js` calls `wpRequest()` only when `isConnected(settings)` is true; `cleanText` and `analyzeAds` are always local. Covered by `tests/dual-mode.test.mjs`. |
| Connected mode targets the real plugin namespace | `wpRestUrl()` builds `/wp/index.php?rest_route=/posmana-agent/v1/<route>`; verified against `includes/rest.php` registrations (`/status`, `/sync/(feeds|prices)`, `/research/<sku>`). Auth is Basic over WP username + application password. |
| Built bundle contains the new mode code | `npm run build` regenerated `dist/`; `dist/options.js` contains `wpSiteUrl`, `dist/background.js` contains `posmana-agent/v1`, `dist/options.html` contains `Connection mode`. |
| Extension tests pass | `npm test` in `extension/`: 14/14 passed (10 existing + 4 dual-mode), 2026-11-29. |
| Types and parity are clean | `npm run typecheck` clean; root `npm run parity`: "All shared core functions have parity"; `npm run check:agents`: "Agent contract OK". |
| Repo coordination contract honoured | START and DONE signals appended around the edits; root docs REQUEST signal filed before the user authorized the lane override. |

## Verified this iteration

| Goal | Status | Evidence |
|---|---|---|
| Default mode is standalone | achieved | `tests/dual-mode.test.mjs`: `DEFAULT_SETTINGS.mode === 'standalone'`, `isConnected() === false`. |
| Connected mode requires complete credentials | achieved | Test asserts partial WP settings are rejected and full settings accepted. |
| Plain-permalink REST URL | achieved | Test asserts `wpRestUrl('https://posmana.com/','/status')` equals `https://posmana.com/wp/index.php?rest_route=/posmana-agent/v1/status`. |
| Basic auth header | achieved | Test asserts `wpAuthHeader()` equals `Basic btoa('admin:secret')` and rejects missing password. |
| esbuild distribution | achieved | `npm run build` printed "All assets copied"; dist file list includes all manifest-referenced assets. |

## Next goals (not verified / not started)

1. **Load unpacked in Chrome and exercise both modes.** Cannot be done in this session: no Chromium driver and no `computer_use` tool. Needs `chrome://extensions` → Developer mode → Load unpacked → `extension/` (or `dist/`), then open popup, Options → Test connection, and read any service-worker errors.
2. **Confirm the WP REST permission path.** `includes/rest.php` uses `current_user_can('manage_options')`, so a non-admin application password will fail; verify with an admin account on the target site.
3. **Add an end-to-end message test** that stubs `chrome.runtime.sendMessage` and asserts the popup and background agree on both mode paths; current tests cover helpers, not runtime messaging.
4. **Publish a packed `.zip`** from `dist/` with a version bump once Chrome verification is done.

## Non-goals

No Google SERP scraping, CAPTCHA bypass, IP rotation, watermark removal, or broader host
permissions at install time. No credentials bundled in the extension.
