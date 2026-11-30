# Agent signals

Append-only log. Each agent appends a START before editing and a DONE after
committing. Use `npm run signal -- --agent NAME --state STATE --files "a,b"`.
Never edit or delete another agent's lines.

| Time (UTC) | Agent | State | Files |
|---|---|---|---|
| 2026-11-28T15:20:00Z | Hermes | DONE | AGENTS.md,SIGNALS.md,scripts/check-agents.mjs,scripts/signal.mjs,package.json,README.md,.github/workflows/agents-guard.yml |

| 2026-11-28T15:35:19.261Z | OpenCode | START | includes/social-publish.php,posmana-content-agent.php |

| 2026-11-28T15:35:53.156Z | OpenCode | DONE | includes/social-publish.php,posmana-content-agent.php | 6b938e8 |
| 2026-11-28T15:36:03.421Z | Hermes | START | AGENTS.md,SIGNALS.md,scripts/check-agents.mjs,scripts/signal.mjs,package.json,README.md,.github/workflows/agents-guard.yml |
| 2026-11-28T15:36:28.759Z | Hermes | DONE | AGENTS.md,SIGNALS.md,scripts/check-agents.mjs,scripts/signal.mjs,package.json,README.md,scripts/doctor.mjs,.github/workflows/agents-guard.yml |
| 2026-11-28T15:36:28Z | Hermes | DONE | coordination files | b861ac0 |

| 2026-11-28T15:39:41.518Z | OpenCode | START | includes/advanced-seo.php,posmana-content-agent.php |

| 2026-11-28T15:40:29.774Z | OpenCode | DONE | includes/advanced-seo.php,posmana-content-agent.php | 4852263 |

| 2026-11-28T15:44:14.805Z | OpenCode | START | includes/customer-segmentation.php,posmana-content-agent.php |

| 2026-11-28T15:45:03.811Z | OpenCode | DONE | includes/customer-segmentation.php,posmana-content-agent.php | 2e5c346 |

| 2026-11-28T15:48:37.145Z | OpenCode | START | includes/security-compliance.php,posmana-content-agent.php |

| 2026-11-28T15:49:43.987Z | OpenCode | DONE | includes/security-compliance.php,posmana-content-agent.php | 1694666 |

| 2026-11-29T05:33:33.302Z | OpenCode | START | includes/ai-embeddings.php,posmana-content-agent.php |

| 2026-11-29T05:34:29.385Z | OpenCode | DONE | includes/ai-embeddings.php,posmana-content-agent.php | 9fd78a8 |

| 2026-11-29T05:36:29.939Z | OpenCode | START | includes/marketplace-integrations.php,posmana-content-agent.php |

| 2026-11-29T05:37:23.383Z | OpenCode | DONE | includes/marketplace-integrations.php,posmana-content-agent.php | 4d9045f |

| 2026-11-29T05:40:33.892Z | OpenCode | START | includes/subscription-management.php,posmana-content-agent.php |

| 2026-11-29T05:41:28.510Z | OpenCode | DONE | includes/subscription-management.php,posmana-content-agent.php | 0e4f5f7 |

| 2026-11-29T05:44:20.639Z | OpenCode | START | includes/b2b-wholesale.php,posmana-content-agent.php |

| 2026-11-29T05:45:48.603Z | OpenCode | DONE | includes/b2b-wholesale.php,posmana-content-agent.php | fa20ff5 |

| 2026-11-29T05:49:40.912Z | OpenCode | START | includes/graphql-api.php,posmana-content-agent.php |

| 2026-11-29T05:50:45.274Z | OpenCode | DONE | includes/graphql-api.php,posmana-content-agent.php | ad77b57 |

| 2026-11-29T05:53:38.322Z | OpenCode | START | includes/advanced-webhooks.php,posmana-content-agent.php |

| 2026-11-29T05:54:36.838Z | OpenCode | DONE | includes/advanced-webhooks.php,posmana-content-agent.php | e07e80a |

| 2026-11-29T07:41:17.411Z | OpenCode | START | includes/workflow-engine.php,posmana-content-agent.php |

| 2026-11-29T07:42:40.432Z | OpenCode | DONE | includes/workflow-engine.php,posmana-content-agent.php | e453831 |

| 2026-11-29T07:48:26.282Z | OpenCode | START | includes/promotions-loyalty.php,posmana-content-agent.php |

| 2026-11-29T07:50:00.130Z | OpenCode | DONE | includes/promotions-loyalty.php,posmana-content-agent.php | 7549684 |

| 2026-11-29T08:10:58.750Z | OpenCode | START | includes/realtime-analytics.php,posmana-content-agent.php |

| 2026-11-29T08:12:01.029Z | OpenCode | DONE | includes/realtime-analytics.php,posmana-content-agent.php | 0f0c14d |

| 2026-11-29T08:24:40.910Z | OpenCode | START | includes/page-builder.php,posmana-content-agent.php |

| 2026-11-29T08:25:32.384Z | OpenCode | DONE | includes/page-builder.php,posmana-content-agent.php | bc60897 |

| 2026-11-29T08:52:36.909Z | OpenCode | START | includes/advanced-search.php,posmana-content-agent.php |

| 2026-11-29T08:54:22.517Z | OpenCode | DONE | includes/advanced-search.php,posmana-content-agent.php | 120b9ec |

| 2026-11-29T09:03:06.624Z | OpenCode | START | includes/mobile-pwa.php,posmana-content-agent.php |

| 2026-11-29T09:04:31.954Z | OpenCode | DONE | includes/mobile-pwa.php,posmana-content-agent.php | fa809fd |

| 2026-11-29T09:09:04.741Z | OpenCode | START | includes/advanced-security.php,posmana-content-agent.php |

| 2026-11-29T09:10:13.397Z | OpenCode | DONE | includes/advanced-security.php,posmana-content-agent.php | 7bbb4dd |

| 2026-11-29T09:23:34.113Z | OpenCode | DONE | includes/advanced-reporting.php,posmana-content-agent.php | 6b4ed8c |

| 2026-11-29T09:30:22.777Z | OpenCode | START | includes/marketplace-multivendor.php,posmana-content-agent.php |

| 2026-11-29T09:31:58.808Z | OpenCode | DONE | includes/marketplace-multivendor.php,posmana-content-agent.php | a60cc55 |

| 2026-11-29T10:00:47.349Z | OpenCode | START | includes/realtime-collaboration.php,posmana-content-agent.php |

| 2026-11-29T10:02:07.488Z | OpenCode | DONE | includes/realtime-collaboration.php,posmana-content-agent.php | 5e13a92 |

| 2026-11-29T10:07:34.487Z | OpenCode | START | includes/inventory-warehouse.php,posmana-content-agent.php |

| 2026-11-29T10:08:44.429Z | OpenCode | DONE | includes/inventory-warehouse.php,posmana-content-agent.php | 4b4be8a |

| 2026-11-29T10:28:44.421Z | OpenCode | START | includes/advanced-search.php,posmana-content-agent.php |

| 2026-11-29T10:29:56.137Z | OpenCode | DONE | includes/advanced-search.php,posmana-content-agent.php | 3b3108e |

| 2026-11-29T10:32:54.051Z | OpenCode | START | includes/mobile-pwa.php,posmana-content-agent.php |

| 2026-11-29T10:37:53.582Z | OpenCode | DONE | includes/mobile-pwa.php,posmana-content-agent.php | fded136 |

| 2026-11-29T10:49:04.995Z | OpenCode | START | includes/page-builder.php,posmana-content-agent.php |

| 2026-11-29T10:50:33.444Z | OpenCode | DONE | includes/page-builder.php,posmana-content-agent.php | b2b2c4e |
| 2026-11-29T11:25:51.969Z | Hermes | START | docs/EXTENSION-DUAL-MODE.md,SIGNALS.md |
| 2026-11-29T11:27:11.706Z | Hermes | REQUEST | extension/options.html,extension/options.js,extension/background.js,extension/popup.html,extension/popup.js,extension/core.js,extension/tests/core.test.mjs |
| 2026-11-29T11:27:41.793Z | Hermes | DONE | docs/EXTENSION-DUAL-MODE.md,SIGNALS.md | c54eb99 |
| 2026-11-29T11:42:20.038Z | Hermes | START | extension/core.js,extension/background.js,extension/options.html,extension/options.js,extension/popup.js,extension/popup.html,extension/tests/dual-mode.test.mjs,extension/README.md |
| 2026-11-29T11:45:05.747Z | Hermes | DONE | extension/core.js,extension/background.js,extension/options.html,extension/options.js,extension/popup.js,extension/tests/dual-mode.test.mjs,extension/README.md | fcf3337 |
| 2026-11-29T12:03:20.179Z | Hermes | START | extension/GOALS.md,SIGNALS.md |
| 2026-11-29T12:03:57.561Z | Hermes | DONE | extension/GOALS.md,SIGNALS.md | 4c81630 |
| 2026-11-29T12:06:33.753Z | Hermes | START | AGENTS.md,SIGNALS.md |
| 2026-11-29T12:07:15.693Z | Hermes | DONE | AGENTS.md,SIGNALS.md | 2720935 |
| 2026-11-30T05:40:51.842Z | Hermes | START | includes/ab-testing.php,includes/admin.php,includes/advanced-reporting.php,includes/advanced-search.php,includes/advanced-security.php,includes/advanced-seo.php,includes/advanced-webhooks.php,includes/ai-content.php,includes/ai-embeddings.php,includes/ai.php,includes/analytics.php,includes/api-v2.php,includes/b2b-wholesale.php,includes/bootstrap.php,includes/calendar.php,includes/customer-segmentation.php,includes/dashboard-widget.php,includes/email-marketing.php,includes/feeds.php,includes/google-marketing.php,includes/graphql-api.php,includes/growth.php,includes/helpers.php,includes/i18n.php,includes/import-export.php,includes/inventory-warehouse.php,includes/legal.php,includes/marketplace-integrations.php,includes/marketplace-multivendor.php,includes/merchant-center-api.php,includes/merchant.php,includes/mobile-pwa.php,includes/multisite.php,includes/page-builder.php,includes/performance.php,includes/pricing.php,includes/privacy.php,includes/promotions-loyalty.php,includes/realtime-analytics.php,includes/realtime-collaboration.php,includes/research.php,includes/rest.php,includes/security-compliance.php,includes/seo.php,includes/social-publish.php,includes/subscription-management.php,includes/white-label.php,includes/woocommerce.php,includes/workflow-engine.php,includes/x-feeds.php,posmana-content-agent.php,tests/research-helpers.php,.github/workflows/deploy-wordpress.yml |
| 2026-11-30T05:59:16.011Z | Hermes | DONE | includes/ab-testing.php,includes/admin.php,includes/advanced-reporting.php,includes/advanced-search.php,includes/advanced-security.php,includes/advanced-seo.php,includes/advanced-webhooks.php,includes/ai-content.php,includes/ai-embeddings.php,includes/ai.php,includes/analytics.php,includes/api-v2.php,includes/b2b-wholesale.php,includes/bootstrap.php,includes/calendar.php,includes/customer-segmentation.php,includes/dashboard-widget.php,includes/email-marketing.php,includes/feeds.php,includes/google-marketing.php,includes/graphql-api.php,includes/growth.php,includes/helpers.php,includes/i18n.php,includes/import-export.php,includes/inventory-warehouse.php,includes/legal.php,includes/marketplace-integrations.php,includes/marketplace-multivendor.php,includes/merchant-center-api.php,includes/merchant.php,includes/mobile-pwa.php,includes/multisite.php,includes/page-builder.php,includes/performance.php,includes/pricing.php,includes/privacy.php,includes/promotions-loyalty.php,includes/realtime-analytics.php,includes/realtime-collaboration.php,includes/research.php,includes/rest.php,includes/security-compliance.php,includes/seo.php,includes/social-publish.php,includes/subscription-management.php,includes/white-label.php,includes/woocommerce.php,includes/workflow-engine.php,includes/x-feeds.php,posmana-content-agent.php,tests/research-helpers.php,.github/workflows/deploy-wordpress.yml |
| 2026-11-30T06:01:05.345Z | Hermes | START | includes/ab-testing.php,includes/inventory-warehouse.php |
| 2026-11-30T06:01:15.014Z | Hermes | DONE | includes/ab-testing.php,includes/inventory-warehouse.php |
| 2026-11-30T06:03:02.701Z | Hermes | START | includes/mobile-pwa.php |
| 2026-11-30T06:03:10.985Z | Hermes | DONE | includes/mobile-pwa.php |
| 2026-11-30T06:05:08.441Z | Hermes | START | includes/marketplace-integrations.php |
| 2026-11-30T06:05:14.627Z | Hermes | DONE | includes/marketplace-integrations.php |
| 2026-11-30T06:07:26.808Z | Hermes | START | package.json,package-lock.json,.github/workflows/deploy-wordpress.yml,README.md |
| 2026-11-30T06:10:23.416Z | Hermes | DONE | package.json,package-lock.json,.github/workflows/deploy-wordpress.yml,README.md |
