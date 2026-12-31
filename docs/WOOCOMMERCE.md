# WooCommerce SEO — 1.1.0 acceptance candidate

Requires active WooCommerce. Tools are **off by default**, including when existing users upgrade. Activate only the necessary `woo-*` permissions in Tools → iTech Content Studio. The default editorial preset deliberately does not enable WooCommerce. Refresh the MCP tool list in the client.

## Available operations

| Tool | Purpose |
|---|---|
| woo-products | Public product search, category filter, 20 per page |
| woo-product-seo | Public product detail, descriptions, explicit SEO fields, featured-image alt and revision |
| woo-seo-audit | Bounded page of missing metadata/content/image and length heuristics |
| woo-categories | Category descriptions, URL and missing-description signal |
| woo-seo-duplicates | Exact duplicate explicit titles/descriptions within the selected page |
| woo-seo-propose | Queue nonempty allowlisted SEO text, requires expected_revision |
| woo-seo-status | See your own proposal status |
| woo-seo-withdraw | Withdraw your own pending proposal |

Product visibility is checked per product: published, no password, not hidden, no variation records. No sales, prices, stock, customers, orders, financial data, or private products are returned or edited by these tools. No URL fetches. SEO scores are heuristic, explicit metadata only: inherited template values and rendered SEO are not measured by the audit. Duplicates are page-local, not site-wide.

## Workflow
1. Search product or category and run the audit.
2. Get the exact product detail and copy its revision fingerprint.
3. Propose only fields requiring change. Example: `{"id":123,"expected_revision":"<64-character fingerprint>","title":"A descriptive SEO title","description":"An accurate description"}`.
4. A human with publish_products and edit_post can review in WooCommerce → iTech Product SEO. Review shows current/proposed values. Approve/reject with a nonce. A stale revision or changed provider rejects approval. Another agent cannot replace an existing pending proposal.
5. Check published rendered title and description, social metadata and provider analysis. No price, stock, slug, canonical, robots, schema, product content or category fields are directly modified. Yoast uses its validated metadata API and a normal post update to trigger indexables; WordPress modified time and third-party save hooks may run. Back up before approval.

## Provider support
Exactly one provider active. Yoast SEO and Rank Math: editor-approved SEO title, meta description, focus keyword, Open Graph title/description, X/Twitter title/description. Existing article workflow now also supports these seven fields for both plugins. Provider meta API and permissions are checked; Rank Math checks on-page general and, when needed, social permission. Yoast checks advanced metadata permission. The canonical and indexing directives remain manual. Empty fields never clear live values. Metadata readback is verified; rollback on write failure is best effort. Social network cache/Yoast indexables may require reindexing/purge/verification.

AIOSEO retains existing article title/description support, but WooCommerce provider metadata is **read-only/unavailable** for AIOSEO; proposal creation is refused. WooCommerce category SEO metadata editing, full-catalog duplicate crawling, rendered audit and multilingual mapping remain future work.

No live production site was changed. Run the new integration fixture and frontend check on disposable WordPress plus WooCommerce and both providers before approving the candidate.

Implementation references: https://github.com/Yoast/wordpress-seo/blob/trunk/inc/class-wpseo-meta.php ; https://github.com/rankmath/seo-by-rank-math/blob/master/wpml-config.xml ; https://woocommerce.github.io/code-reference/classes/WC-Product.html .
