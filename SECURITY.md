# Security

Use HTTPS and a dedicated iTech Content Author user with no additional roles. Never connect as administrator or share passwords in chat. Application passwords are revocable and inherit the user’s permissions, including standard WordPress REST endpoints. The role may create/edit its own unpublished posts and upload media; it cannot publish or edit other users' posts by default. Third-party plugins can change permissions, so test the actual deployment.

The custom abilities scope edits to managed drafts owned by the caller, use WordPress KSES for HTML, validate existing taxonomy IDs and image ownership, and refuse anonymous calls. SEO suggestions have no frontend effect until a separate authorized editor applies them. Duplicate slug checks are advisory (not atomic); serialize creation requests. WordPress core handles authentication, media uploads and revisions. No external URL fetching, custom tokens or telemetry.

Revoke application passwords and remove/reassign dedicated users when retiring the integration. The role remains on deactivation or removal so that existing accounts and content are not silently reassigned.

For vulnerabilities use GitHub private vulnerability reporting if enabled or contact iTech privately via https://itech.bg/. Do not include credentials or production article content in reports.

## Studio security review

New abilities default off; authorization remains role + per-tool permission + object ownership. OAuth is fail-closed and external, HTTPS only, exact issuer/audience/subject/scope/expiry and dedicated role, no bearer token storage or redirects. Google reports use fixed endpoints, explicit opt-in and externally supplied short-lived tokens. Audit records omit payloads/credentials. Rate limiter and bounded option audit are not atomic; use infrastructure limits and independent logs if concurrency or audit integrity matter. Draft rollback does not cover live posts or provider metadata and is not a backup. Native WP API and other plugins are outside per-tool policy. Media ALT can affect uses of an image elsewhere, so use dedicated draft assets. Test external OAuth and Google live before release.

Connection provisioning is an administrator-only, nonce-checked POST operation.
It uses native WordPress user and Application Password APIs, verifies the
credential hash, and does not persist plaintext in plugin settings, audit
records, or URLs. A no-cache server-rendered response displays credentials
once. Setup email contains nonsecret details by default; enabling the explicit
password-in-email option intentionally sends plaintext to the configured site
administrator and may leave copies in mail systems or mail logs. Prefer a
password manager. A dedicated service account has no email inbox; the site
administrator manages it. The plugin does not override core Application
Password availability restrictions, and other plugins can still interfere with
WordPress account creation or email delivery.
