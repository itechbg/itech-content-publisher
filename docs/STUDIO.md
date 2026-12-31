# Content Studio 1.1.1
Access: Tools → iTech Content Studio, administrator only. Per-agent tool permissions retain the legacy three defaults (save-draft, submit-review, search-public). All other tools are opt-in. The editorial preset enables 23 non-Google abilities, with no publishing permission. Disable individual permissions to revoke tool use immediately.

## Abilities
| Area | Abilities |
|---|---|
| Content | save-draft, submit-review, search-public, list-drafts, get-draft, content-inventory |
| Revision | rollback-draft, revision-history, restore-revision |
| Media | list-media, media-alt, upload-image, set-featured-image |
| SEO | seo-preview, quality-check, internal-links, content-gap, link-audit |
| Context | list-terms, site-taxonomy, site-context, editorial-calendar |
| Connection | connection-doctor |
| Optional Google | search-console, analytics-report |

Drafts are owned by one dedicated author and only managed drafts are editable through tools. Save accepts title/content and optional id, expected_revision, excerpt, slug, existing category/tag IDs, owned featured_media, SEO proposals and planned_date. On update use the revision fingerprint from get-draft, and reject stale edits. Plugin-managed writes serialize via a database advisory lock; it is not a lock on direct human edits or other plugins. A duplicate slug check is not a global WordPress uniqueness guarantee.

Rollback restores the latest unchanged draft edit within 72 hours; history retains up to five prior snapshots (72-hour validity), explicit restore requires the current fingerprint. Never restores published/pending posts and does not undo SEO provider writes, media or other plugins. Expired snapshots are inaccessible; retained post metadata is not a backup.

Media upload decodes/re-encodes JPEG/PNG/WebP, 4 MiB maximum (or site limit) / 16 megapixels; requires upload capability and explicit permission, no remote fetching. Featured image must be owned; no delete API. Link audit checks local URL resolution heuristically; no network crawling. Quality checks are signals, not factual accuracy, plagiarism or ranking verification. Content-gap is bounded keyword coverage, not market research.

SEO preview presents proposals. On a pending draft a separate editor reviews current values and applies SEO title and description through exactly one active provider (Yoast 29+, Rank Math, AIOSEO 4.9.8+). Yoast and Rank Math now also support approved focus keyword, Open Graph and X/Twitter titles and descriptions; canonical remains manual. See [WooCommerce SEO](WOOCOMMERCE.md). Provider API writes may be partial; verify actual frontend metadata. Previous SEO values are recorded for editor reference; no universal automatic provider rollback.

Editorial queue shows recent managed draft/pending/future posts and proposed dates; actual date and publication are under WordPress editor control. Brand Voice generates editable local starter from public content and metadata; not an AI model or a third-party call. Google reports are explicitly optional, read-only and bounded.

Rate limiting uses atomic database counters per author/minute. Activity log records time, author, tool, result and object ID, without content or credentials; export up to 1000 latest records in JSON. Hourly WordPress cron prunes rate counters and logs older than 30 days. Logs before upgrade remain in legacy options; not included in the new export. Infrastructure request limits and backups are still recommended.
