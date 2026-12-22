# Security

Use HTTPS and a dedicated iTech Content Author user with no additional roles. Never connect as administrator or share passwords in chat. Application passwords are revocable and inherit the user’s permissions, including standard WordPress REST endpoints. The role may create/edit its own unpublished posts and upload media; it cannot publish or edit other users' posts by default. Third-party plugins can change permissions, so test the actual deployment.

The custom abilities scope edits to managed drafts owned by the caller, use WordPress KSES for HTML, validate existing taxonomy IDs and image ownership, and refuse anonymous calls. SEO suggestions have no frontend effect until a separate authorized editor applies them. Duplicate slug checks are advisory (not atomic); serialize creation requests. WordPress core handles authentication, media uploads and revisions. No external URL fetching, custom tokens or telemetry.

Revoke application passwords and remove/reassign dedicated users when retiring the integration. The role remains on deactivation or removal so that existing accounts and content are not silently reassigned.

For vulnerabilities use GitHub private vulnerability reporting if enabled or contact iTech privately via https://itech.bg/. Do not include credentials or production article content in reports.
