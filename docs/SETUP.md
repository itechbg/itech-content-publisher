# Setup (staging first)

1. Back up the staging site. Install the ZIP under Plugins, activate, create a new user with only the iTech Content Author role.
2. Use HTTPS. Create a separate Application Password in that user's profile, store it in your client secret manager. Never use an administrator's password.
3. Use native WordPress Abilities REST routes. List abilities at `/wp-json/wp-abilities/v1/abilities`. Run write abilities with POST to `/wp-json/itech-content/v1/save-draft` and `/wp-json/itech-content/v1/submit-review`. Send an input object as JSON, e.g. `{"input":{"title":"Example","content":"<p>Text</p>","slug":"example","seo_title":"Example","seo_description":"Summary"}}`. Review the returned ID. For read-only search use GET /wp-json/itech-content/v1/search-public?query=example. These routes invoke the same permission-checked WordPress abilities as MCP.
4. Optional: install and activate the official WordPress MCP Adapter (https://github.com/WordPress/mcp-adapter). Follow its site-owner setup and use discover-abilities, get-ability-info and execute-ability for the three abilities in namespace itech-content. ChatGPT/other client connectivity depends on the client and account; not assured by this plugin.
5. For media upload use the core media endpoint with the same account. Supply the returned image attachment ID as featured_media. Categories and tags are existing term IDs, not names.
6. Submit the draft with `{"input":{"id":123}}` on submit-review. Sign in as a separate editor, inspect the article, source citations, image rights, internal links, and the SEO suggestions in the iTech editorial review box. Follow the SEO review link and confirm the suggestions to apply them to the active supported SEO plugin; inspect saved values before publishing. Publish or schedule manually. Never give the agent publishing permission.
7. For Bulgarian articles, choose the correct category and language in the editor. No multilingual plugin integration is claimed.

## SEO approval

After submitting the post to pending review, a separate editor opens the iTech editorial review box and follows the review link. The dedicated agent cannot apply SEO metadata. Only one SEO provider can be active. The editor sees the proposed values, then explicitly confirms the POST action. An old review fingerprint or missing nonce prevents applying stale data. Existing nonempty fields shown in the proposal will be replaced; empty suggestions do not clear fields. Yoast uses REST post meta (29+), AIOSEO uses its registered REST field (4.9.8+; requires general page capability), Rank Math uses its native post meta with its on-page capability check. If a provider rejects or normalizes a value, review manually. No direct SQL, global SEO settings, robots, redirects, schema, or analytics credentials are exposed. A failed operation may have partially saved individual fields; inspect the provider UI before retrying.

MCP transport: install the free official adapter from https://wordpress.org/plugins/mcp-adapter/. Its default endpoint is `/wp-json/mcp/mcp-adapter-default-server`. Configure a compatible client with a dedicated application password. Do not expose administrator credentials. The adapter can expose other plugins' abilities, so audit them independently and keep only the dedicated author role on the connected user.

## Guided setup (0.3.1)

1. Under Plugins, activate both iTech Content Publisher and the official MCP Adapter. No separate adapter settings page is necessary.
2. Open Tools → iTech Content Studio. Check HTTPS, adapter state, Application Password availability and the dedicated account.
3. If no account exists, use Add user. Use a unique username (e.g. itech-content-agent), a unique strong login password and the **iTech Content Author** role only. Do not select Administrator or Editor.
4. Edit that user and create an Application Password named for your client. Copy it once into the client's credential store. Revoke it from the user screen if needed.
5. The initial Brand Voice is produced locally from site name, description, locale and up to eight recent public non-password-protected posts and their categories. It is an editable starter, not AI-driven style analysis. On older installs, an empty profile is filled once. Existing nonempty profiles and later deliberate edits are retained.
6. Review the profile and click Save permissions and context. Generate new Brand Voice preview does not save until you explicitly click Save; Discard preview restores the current saved profile. Never include secrets. Enable site-context for the dedicated author so the client can retrieve it.
7. For editorial use, enable list-drafts, get-draft, list-terms, quality-check, internal-links and connection-doctor. Optionally enable rollback-draft, list-media, media-alt and editorial-calendar if needed. Leave analytics tools disabled until their read-only credentials are configured. The default three tools remain unchanged.
8. Copy the MCP server URL displayed in Studio. In a compatible MCP client use Streamable HTTP and HTTPS Basic authentication with the dedicated username/Application Password. See the [official site owner guide](https://github.com/WordPress/mcp-adapter/blob/trunk/docs/getting-started/site-owners.md) for client-specific setup, including local bridges when required. For ChatGPT see the [custom MCP connection guide](https://help.openai.com/en/articles/12584461-connecting-custom-mcp-servers-in-chatgpt). The plain Application Password method may not be supported by all clients; do not choose anonymous access. OAuth requires an external compatible authorization server configured as described in STUDIO.md; this plugin does not issue OAuth tokens itself.
9. Verify discovery, get-ability-info, and execute-ability for itech-content/connection-doctor. Then retrieve site-context, create a test draft, inspect it in Posts and submit for review. A human editor decides whether to publish. Verify the activity table and revoke any test credentials not needed.

### Troubleshooting

- No permissions checkboxes: there is no dedicated author account yet. Create one, then reopen the Studio.
- 401/403: check role, enabled tool, application password, HTTPS, and Authorization header forwarding. Test with a compatible client. Do not disable authorization checks or elevate the agent.
- 404: ensure both plugins are active; use the exact URL displayed in Studio. Check WordPress REST routes and permalink settings.
- No Google data: report tools are optional, require separate scope-limited credentials and property IDs in wp-config.php, and must be explicitly permitted. See STUDIO.md.
- Connection checklist is local configuration detection, not a live authentication or external reachability test.

## One-click Connection Manager (0.3.2)

Open **Tools → iTech Content Studio → Connection Manager**. Select the existing
dedicated author (for example itech-content-agent) or create a new account. Click
**Create secure connection**. New users receive a random 40-character login
password and a native WordPress Application Password. Existing users keep their
login password and permissions. If the standard username is already occupied
by an unrelated account, use the regular Users screen to create a different
dedicated author, then select that account.

No JavaScript is needed to reveal the resulting credentials. Copy them from
the one-time server-rendered result page. WordPress stores the hashes, not the
plaintext credentials. The plugin checks the newly stored hash locally; it
does not claim that external MCP traffic can reach your host. Activate the MCP
Adapter and test connectivity in the chosen client.

The setup email goes only to Settings → General → Administration Email Address.
By default it contains the username, MCP and REST URLs, credential name,
management and manual links, but no passwords. If you explicitly select **Also
include new passwords in email**, the message includes the new Application
Password and, for new accounts only, the login password. Email is not a secure
secret store: SMTP providers, mailboxes, backups or mail logging plugins may
retain plaintext. Use a password manager and revoke any exposed credentials.
A success result means WordPress accepted the email for sending, not that it
arrived. A failed send does not invalidate the credential.

Existing credentials are listed by name and creation time with individual
revoke buttons. Replacing a lost Application Password does not automatically
revoke any older password. Revoke the lost one explicitly. Core capabilities,
per-agent tool permissions and external OAuth configuration are not changed.

The setup form also offers a same-origin HTTPS MCP initialization probe. This
sends the new Application Password only to your own site's MCP endpoint,
without redirects, and times out after six seconds. A failed loopback need
not indicate an invalid credential (some hosts block loopback or use a
single-worker server). The result page and setup email provide a desktop MCP
JSON configuration for the official Automattic remote bridge. The email omits
the actual password unless the explicit secret-mail option was enabled.

## Direct ChatGPT OAuth connection (0.4.0 preview)

The local OAuth server runs entirely on your WordPress site. No WordPress.org
account, OAuth SaaS, external identity provider or API key is required.
Keep the official MCP Adapter activated locally. The previous Basic-auth MCP
endpoint and REST tools remain available as before.

1. Revoke any previously disclosed Application Passwords, and reset leaked
   login passwords. Open Tools → iTech Content Studio.
2. Select your dedicated author (or Create new dedicated author) in **Direct ChatGPT connection**. Click
   **Enable / reset ChatGPT connection**. This creates the local database
   state and registers the single public client. Root-site HTTPS and pretty
   permalinks are required; subdirectory home URLs are unsupported in this preview.
3. Choose and save the author permissions needed for editorial work. The
   connection grants no new WordPress capabilities and does not change the
   existing permissions. Include site-context, connection-doctor, list-drafts,
   get-draft, list-terms, quality-check and internal-links as needed.
4. Copy the new dedicated MCP URL, normally
   https://example.com/wp-json/mcp/itech-content-server.
5. In ChatGPT, if your account permits custom MCP plugins, choose Plugins →
   Add custom MCP server, paste the URL and choose OAuth / dynamic client
   registration, public client (no client secret). If ChatGPT shows its
   callback, verify the exact URI is
   https://chatgpt.com/connector_platform_oauth_redirect.
6. When redirected to WordPress, sign in as a site administrator and explicitly
   approve the dedicated author grant. ChatGPT obtains tokens; no credentials
   should be pasted in chat. Test a read-only tool and then a draft.
7. Click Disable and revoke to invalidate local OAuth credentials. Reset
   invalidates all existing local OAuth credentials and creates a new client ID.
   Recreate the ChatGPT connection after reset.

Discovery is served at /.well-known/oauth-authorization-server/itech-oauth
and /.well-known/oauth-protected-resource/wp-json/mcp/itech-content-server.
A host that blocks .well-known paths or strips Authorization must be fixed
at the hosting layer; do not disable authentication. The fixed callback and
single public client are intentional restrictions; callback-ID-specific
redirects, OIDC, arbitrary client registration, CIMD and other client modes
are not supported in this preview. No claim is made that every ChatGPT
account supports this integration until tested in the live client.
