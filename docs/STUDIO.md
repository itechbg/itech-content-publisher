# iTech Content Studio 0.3.0 (development preview)

Install on staging, activate MCP Adapter and assign the dedicated iTech Content Author role. Tools > iTech Content Studio lets an administrator enable individual tools for each agent (up to 50 shown), set brand voice, review the last 200 execution records and configure a best-effort per-user rate limit. Existing three tools remain enabled on upgrade; all new tools are off until granted. Disabled tools do not remove permissions already available to WordPress's own API or other plugins. Activity records contain a user ID, time, tool name, result and optional object ID; no content or token is recorded. Retention is count-based. This bounded log and quota are not atomic under simultaneous requests; use a reverse proxy rate limit and an append-only external audit system for high-assurance deployments.

## Tools

- save-draft: existing fields plus focus_keyword, og_title, og_description, canonical (HTTPS same-host) and planned_date (YYYY-MM-DD). The additional SEO suggestions are displayed in the editorial box; a human applies these additional fields in the SEO provider. Automatic editor-approved provider synchronization is retained for SEO title and description.
- list-drafts/get-draft: only the agent's own managed drafts.
- rollback-draft: last successful managed draft edit, for up to 72 hours; compares snapshot to current content and refuses stale/foreign/pending/published content. Never reverts published posts or SEO provider writes. Snapshot is not a site backup; expired snapshots can remain as private metadata until overwritten.
- list-media/media-alt: owned images only; refuses edits to images attached to a non-owned/non-draft article. A media item may be reused elsewhere: use draft-only assets. Upload via authenticated native WordPress multipart /wp/v2/media (WordPress MIME and size policy); no URL fetching, image generation or compression facility is included.
- list-terms: discover existing category/tag IDs. Assignment is part of save-draft.
- quality-check: words, headings, SEO lengths, featured image, same published title, internal links and unresolved local targets (not a reliable broken-link test for all URL types). No network crawling.
- internal-links: public article search by keyword; agent proposes placement in a new draft.
- editorial-calendar: owned managed articles including proposed date and actual WordPress status/date; editor schedules through core WordPress. No AI auto-publishing.
- site-context: administrator-defined brand guidance. Never put secrets into guidance.
- connection-doctor: basic HTTPS, WordPress, providers, ability and OAuth configuration status.
- search-console / analytics-report: opt-in 25-row recent performance reports via Google APIs. Query and page data may be sensitive; enable only with owner consent.

## External OAuth 2.1 authorization server

This plugin is an optional resource server, not an authorization server. The external provider must implement OAuth 2.1 including authorization code with PKCE, client registration as needed, token issuance, revocation and RFC 7662 introspection. Set the following constants in wp-config.php (outside the plugin and Git). Do not paste credentials into chat.

- ITECH_CP_OAUTH_ISSUER: HTTPS issuer URL.
- ITECH_CP_OAUTH_INTROSPECTION: public HTTPS introspection URL of that trusted issuer.
- ITECH_CP_OAUTH_CLIENT_ID / ITECH_CP_OAUTH_CLIENT_SECRET: confidential introspection credentials.
- ITECH_CP_OAUTH_SUBJECT: exact external subject for the one dedicated agent.
- ITECH_CP_OAUTH_USER_ID: corresponding WordPress user ID, with only the iTech Content Author role.
- ITECH_CP_OAUTH_AUDIENCE: exact resource identifier (normally the HTTPS MCP endpoint).
- Expected responses MUST have active=true, iss, aud, sub, unexpired integer exp, scope containing itech.content, and valid nbf if supplied. No token caching. Tokens are never accepted over HTTP; no redirect or arbitrary destination.

MCP Adapter is a separate dependency. REST protected resource metadata is at /wp-json/itech-content/v1/oauth-resource and a 401 response advertises it when configured. OAuth acceptance is limited to this plugin's REST namespace and the default MCP server route. Other exposed MCP tools are controlled by their own capabilities; disable unrelated MCP abilities and test the actual provider discovery, PKCE and consent with your intended client. ChatGPT support depends on account and client configuration. Application Passwords remain available. No OAuth server, refresh-token broker, or ChatGPT connection is bundled.

## Google reports

Configure read-only access externally using Google Cloud and the official authorization flow: scopes https://www.googleapis.com/auth/webmasters.readonly and https://www.googleapis.com/auth/analytics.readonly. Set ITECH_CP_GOOGLE_ACCESS_TOKEN (short-lived access token, externally rotated), ITECH_CP_GSC_PROPERTY (verified property such as sc-domain:example.com), ITECH_CP_GA4_PROPERTY (numeric property ID). Enable each report tool per agent. Google requests are sent only when an enabled report is invoked, through fixed HTTPS API endpoints with TLS verification/no redirects. The plugin does not obtain/refresh Google tokens itself and does not send article content to Google. CI uses mocked upstream responses; test real property access before deployment.
