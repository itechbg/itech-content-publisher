# Setup 1.1.2 — direct ChatGPT connection

## Requirements and upgrade
- Backup database and plugin, use a staging site first.
- WordPress 6.9+, PHP 7.4+, HTTPS, pretty permalinks and a root-domain WordPress installation (no subdirectory).
- Install and activate the official WordPress MCP Adapter. No special settings are required for its standard API. The iTech plugin registers a separate server.
- Upgrade using the ZIP in Plugins → Add New → Upload Plugin → Replace current. Existing authors, articles, Brand Voice, permissions, and OAuth state are retained. The new tables are created on activation/init. New tools are not automatically enabled for existing accounts.
- Revoke any previously shared or emailed Application Password and rotate any exposed login password before testing.

## Connect from ChatGPT
1. Open Tools → iTech Content Studio → Direct ChatGPT connection.
2. Select the dedicated author or create it automatically. Never use your administrator as the agent.
3. Optionally select the editorial preset (replaces current per-tool grants, excludes Google); click Enable / reset ChatGPT connection. Reset invalidates earlier local OAuth grants.
4. Copy the dedicated MCP server URL displayed there, normally `https://your-site.example/wp-json/mcp/itech-content-server`.
5. In an eligible ChatGPT account, add a custom MCP app with OAuth authentication using that URL. If the client requests a redirect other than the exact supported `https://chatgpt.com/connector_platform_oauth_redirect`, stop and report the callback URI (not the authorization code or tokens). Do not relax redirect validation.
6. Approve access as a site administrator in the consent screen. The access token represents only the dedicated author. No password is passed to ChatGPT.
7. Invoke Connection Doctor, Site Context and Search Public. Create a test draft, review it and submit it for review. The editor publishes separately.
8. To disconnect, click Disable and revoke, then remove the app in the client.

The supported OAuth profile is a single public client with exact callback, authorization code + S256 PKCE, opaque short-lived access credentials, rotating refresh tokens, fixed audience and admin consent. It is not a general OAuth provider. No OIDC, arbitrary callbacks, multi-client registration or subdirectory discovery. Local automated OAuth tests do not establish live ChatGPT compatibility.

## Connection Doctor
Check HTTPS and the actual public URL, pretty permalinks, installed MCP Adapter, and local OAuth status. The public protected resource document should be available on `/.well-known/oauth-protected-resource/wp-json/mcp/itech-content-server` (when the API prefix is wp-json), and issuer info at `/.well-known/oauth-authorization-server/itech-oauth`. Anonymous MCP access should return an OAuth challenge. A loopback failure can be caused by host DNS/WAF; local status is not proof of an external handshake. If the server refuses credentials, verify Authorization forwarding and proxy HTTPS configuration; never disable authentication. Check the real handshake from the client.

## Legacy clients and REST
Use Connection Manager to provision a native WordPress Application Password. Copy it once to the client's secure credential store. Setup emails contain only connection details and placeholders, never passwords. Revoke individual passwords in the panel. Legacy clients may use the official default MCP server or plugin REST routes with HTTPS Basic authentication. The default MCP server is shared with other active abilities: for maximum isolation use the dedicated OAuth server; third-party abilities on the shared server have their own permissions. The dedicated agent cannot use unrelated core REST routes; upload images with upload-image. WordPress admin and other plugins are not a complete sandbox. Use no other roles or privileged capabilities on this account.

## Editorial workflow
Enable the minimum tools or use the editorial preset. Ask the client to read the editable site context before drafting, search existing content, generate original content, inspect quality and use existing categories/tags. Image upload accepts only bounded JPEG/PNG/WebP bytes with matching format, no URLs. Upload from an authorized source and set featured image using the owned attachment ID. Draft saving supports an optional expected_revision fingerprint; clients should always pass it for edits. Submit to pending; an editor then reviews the SEO proposal and publishes/schedules from WordPress.

## Google (optional)
Not necessary for ChatGPT connection. Enable the individual Search Console or Analytics tool only when authorized. Configure in wp-config.php/environment (never in Brand Voice or chat). Use read-only credentials for your own properties:
- ITECH_CP_GSC_PROPERTY (e.g. sc-domain:example.com)
- ITECH_CP_GA4_PROPERTY (numeric property ID)
- Either ITECH_CP_GOOGLE_ACCESS_TOKEN (short-lived, manually renewed), or ITECH_CP_GOOGLE_CLIENT_ID, ITECH_CP_GOOGLE_CLIENT_SECRET and the individual ITECH_CP_GSC_REFRESH_TOKEN / ITECH_CP_GA4_REFRESH_TOKEN.
- Obtain the separate refresh tokens from your own Google Cloud OAuth client using the exact read-only scopes webmasters.readonly and analytics.readonly respectively. Refresh happens on demand, with no credential persistence in plugin options. Google setup/consent is a separate service; not one-click. No access token is cached.
- Results are limited to 25 rows for a recent fixed date window. Live Google validation is pending.

Legacy external OAuth introspection (optional) remains configurable through ITECH_CP_OAUTH_ISSUER, ITECH_CP_OAUTH_INTROSPECTION, ITECH_CP_OAUTH_CLIENT_ID, ITECH_CP_OAUTH_CLIENT_SECRET, ITECH_CP_OAUTH_SUBJECT, ITECH_CP_OAUTH_USER_ID, ITECH_CP_OAUTH_AUDIENCE. Not needed for the local server.

## WooCommerce
Enable individual WooCommerce permissions only when needed. See [WooCommerce SEO](WOOCOMMERCE.md). The editorial preset does not turn them on.

### Consent screen (1.1.1)
Review the website, dedicated agent, currently granted tools and OAuth scopes before choosing Approve connection or Deny. The screen uses local CSS only and does not change existing grants on upgrade. A newly exchanged approval replaces the previous grant as before.

### SEO approval and publication (1.1.2)
Open the pending article’s iTech SEO review. Review the content and advisory phrase checks. Apply displayed suggestions only, or explicitly select Approve SEO & Publish. The latter requires a separate publishing editor, exactly one active provider, all proposed fields supported and a fresh review fingerprint. Unverified writes block publication. AIOSEO uses its REST-exposed scalar fields; older structured keyword fields are deliberately left for manual handling. Existing URLs are not changed automatically.
