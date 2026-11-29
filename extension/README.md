# Chrome extension edition

Manifest V3 extension that runs the same agent logic in the browser. No WordPress
install and no local server needed.

## Two connection modes

Choose in **Settings → Connection mode**:

- **Standalone** (default): everything stays in `chrome.storage.local`; RSS, research,
  price suggestions and privacy hygiene work exactly as before. No site URL or credentials
  are needed, and no request is sent to a WordPress site.
- **WordPress-connected**: feeds, prices and research are handled by the plugin REST API
  (`/wp/index.php?rest_route=/posmana-agent/v1/...`). Requires a site URL, a WordPress
  username and an application password (WP 5.6+). Use **Test connection** in Settings.
  Credentials are stored locally and sent only to the configured origin via `ensureHost`.

`cleanText` and ad-CSV analysis are always local in both modes. Switching modes does not
delete local data.

## Install

1. Open `chrome://extensions`.
2. Enable Developer mode.
3. Choose **Load unpacked** and select this `extension/` folder.
4. Open the extension popup, then **Settings** to configure feeds, products and endpoints.

## Permissions

- `storage` — keeps settings and local results in this browser only.
- `alarms` — hourly feed sync while the browser runs.
- `optional_host_permissions` — Chrome asks for access to an origin only when
  you configure an endpoint there. No blanket host permission is granted at
  install time.

No credentials are bundled. Keys and tokens entered in Settings live in
`chrome.storage.local` on your machine.

## What it does

- Sync RSS feeds into a local post list with GUID deduplication.
- Merchant research with Google News RSS, Google Custom Search API (your key),
  DeepSeek Search (your key) or your MCP endpoint. Fact-checks prices against
  fetched sources.
- Price suggestions from your configured MCP bridges, with undercut/margin rules.
- Merchant bridge mode `off/from/to/both` with a shared token.
- Privacy hygiene: removes hidden Unicode controls and exotic spaces from text you own.

## Compliance

No Google SERP scraping, no CAPTCHA bypass, no IP rotation, no watermark removal.
See `../docs/GOOGLE-COMPLIANCE.md`, `../docs/SEO-ETHICS.md` and `../docs/PRIVACY.md`.

## Tests

```bash
cd extension
npm test
```
