=== iTech Content Publisher ===
Contributors: itechbg
Tags: editorial, drafts, rest api, mcp, publishing
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Prepare article drafts through WordPress Abilities API, with editorial approval before publication.

== Description ==

iTech Content Publisher is a free release candidate for editorial workflows. It registers restricted content, editorial, media discovery, quality and analytics abilities. New tools require explicit administrator permission. An editor reviews and publishes through the normal WordPress editor. No API in this plugin publishes an article.

The plugin stores SEO suggestions. A separate editor can explicitly apply them to Yoast SEO 29+, Rank Math, or AIOSEO 4.9.8+. Exactly one provider must be active. It does not generate independent frontend metadata.

The optional WordPress MCP Adapter makes these abilities discoverable to compatible MCP clients. It is not bundled or required for REST access. The plugin does not collect telemetry. Optional external OAuth token introspection and Google read-only reporting require explicit configuration and make outbound HTTPS requests. See the source repository documentation for required accounts, scopes and data flows.

Source and development: https://github.com/itechbg/itech-content-publisher

== Installation ==

1. Install and activate the plugin on a test WordPress site version 6.9 or later.
2. Activate the official MCP Adapter and open Tools → iTech Content Studio.
3. Enable the direct ChatGPT OAuth connection with a dedicated author and optionally apply the editorial permissions preset.
4. Add the displayed dedicated MCP URL in a compatible client and approve as administrator.
5. Review submitted drafts in Posts before publishing. See docs/SETUP.md for prerequisites and test limitations.

== Frequently Asked Questions ==

= Can it publish automatically? =

No. The dedicated role has no publishing capability. Use a separate editor account for review and publishing or scheduling.

= Does it send data to an AI service? =

No. A separately configured client may send data to its own provider. The plugin itself only processes authenticated requests.

= Can I uninstall it? =

Yes. Articles and editorial suggestions are retained deliberately. Revoke application passwords and remove or reassign the dedicated accounts yourself.

== Changelog ==

= 1.1.2 =
* Explicit editor-only Approve SEO & Publish action with stale review and verified data checks.
* Unicode phrase checks, length guidance, image alt checks and short slug suggestions. Never automatically changes published URLs.
* AIOSEO scalar title, description, focus keyword and social fields through its REST API when exposed; structured legacy keywords remain manual.

= 1.1.1 =
* Responsive, branded OAuth consent page with account and enabled-tool review.
* Local-only assets, restrictive consent-page CSP and no changes to existing tokens or grants.

= 1.1.0 =
* Eight opt-in WooCommerce catalog and SEO review tools.
* Product SEO audit, category descriptions, page-local duplicates and human-approved product proposals.
* Yoast and Rank Math editor-approved focus keyword and social metadata for articles and products.
* AIOSEO article title/description retained; no AIOSEO product writes.
* WooCommerce integration and rendered frontend regression tests.


= 1.0.0 =
* Direct OAuth connection wizard, editorial permissions preset, and local diagnostics.
* Database-backed quota, activity retention/export, serialized writes and optional revision fingerprint.
* Bounded revision history, image upload and featured image tools, SEO preview, public inventory and topic/links analysis.
* Editorial queue and optional Google token refresh using explicitly configured read-only credentials.
* Native REST access restricted for dedicated agents; setup emails never contain passwords.
* Release candidate: complete acceptance tests before production use.


= 0.4.0 =
* Opt-in local OAuth authorization code/PKCE server with dedicated MCP endpoint, explicit administrator consent, rotating refresh tokens, and revocation.
* No external authorization provider needed for the local OAuth flow. Existing Basic and external OAuth integrations remain available.

= 0.3.2 =
* Administrator-only one-click connection provisioning and native Application Password generation and revocation.
* Setup email to the site administrator; passwords excluded by default, with explicit per-operation opt-in.
* One-time server-rendered credential display bypasses JavaScript conflicts.

= 0.3.1 =
* Generate a local editable starter Brand Voice on activation and migrate blank older profiles once.
* Add non-destructive preview, setup checklist, user and credential shortcuts, and embedded MCP setup instructions.
* Bundle the configuration manual with the installable ZIP.

= 0.3.0 =
* Per-agent permissions, activity records, draft undo, editorial tools, optional OAuth resource server and Google reports.

= 0.2.2 =
* Editor-approved SEO provider synchronization, pending-post protection and MCP HTTP integration test.

= 0.1.0 =
* Initial development preview with draft and review abilities.

== External services ==

Optional Google reports use Search Console and Analytics Data APIs. Google receives the configured OAuth access token, property ID and reporting parameters only when an enabled tool is called. See https://developers.google.com/webmaster-tools/v1/searchanalytics/query and https://developers.google.com/analytics/devguides/reporting/data/v1/rest/v1beta/properties/runReport. Google terms: https://developers.google.com/terms and privacy: https://policies.google.com/privacy. Optional OAuth token introspection sends the bearer token and resource credentials to your configured authorization server only. Consult that provider’s terms and privacy policy before enabling.
