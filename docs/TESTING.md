# 1.1.2 acceptance gate
This candidate retains the existing PHP integration tests and both HTTP MCP tests, and adds revision conflict, revision history, revoked secret email, atomic quota, unsafe image rejection and native REST bypass checks. GitHub Actions runs the WordPress/provider matrix and Plugin Check. Do not treat successful checks of 0.4.0 as verification of 1.0.0.

Run python3 scripts/build.py; PHP lint all PHP files; run GitHub Actions on a disposable WordPress site. See .github/workflows/checks.yml. Publish no test articles on production.

| Cycle | Acceptance test | Expected |
|---|---|---|
| 1 | Fresh install and backup/upgrade from 0.4.0 | Existing posts, roles, permissions, Brand Voice and settings intact; storage tables and cron ready |
| 2 | Actual external ChatGPT OAuth connection, challenge/discovery, tools/list, Connection Doctor | HTTPS PKCE, exact callback, explicit admin consent, no secrets exposed; revoke denies later access |
| 3 | Draft, categories/tags, valid image upload and featured image, revision conflict/rollback, review and manual publish | Agent cannot publish, foreign/pending/private edits denied; human controls publication |
| 4 | Abuse tests: unauthorized REST, invalid input and image, quota/concurrent requests, replay, refresh/revoke, stale write, security plugins | Fail closed; audit records metadata, no secrets; no privilege escalation |
| 5 | Supported WordPress/PHP matrix, official MCP Adapter, Yoast, Rank Math, AIOSEO; optionally Google live read-only | Verified frontend SEO; no plugin errors; Google read-only reports if configured |

Record site/environment, versions, test ID, result, date and remediation. Real ChatGPT compatibility and production deployment must be separately confirmed. Do not publish externally until these five cycles are accepted.

New WooCommerce tests cover hidden/private/password products, proposal isolation, permission opt-in, stale revisions, rejection/withdrawal, approved metadata, commercial fields unchanged, and public title/description output on Yoast and Rank Math. AIOSEO product proposal is denied; its existing article support is regression-tested.

1.1.2 checks: combined review refuses agent access, stale review, missing providers and unsupported proposals, then applies verified SEO and publishes only by explicit human editor action. Unicode keyword checks cover title, description, intro, headings, body, alt and slug. Provider-specific branches must run against activated real plugins.
