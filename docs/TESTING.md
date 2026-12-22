# Release gate

Do not submit version 0.2.1 to WordPress.org. This is a development preview. At least five independent, successful WordPress integration runs of the final candidate are required; syntax checks are not integration tests.

The CI matrix provisions fresh WordPress/MySQL sites with 7.1.2, 7.1.3, 7.1.4, 7.1.5 and 7.2, using PHP 8.2/8.3. Tests exercise actual WordPress ability registration, REST dispatch, role permissions, draft persistence, HTML filtering, Bulgarian SEO suggestions, duplicate slug, another user's draft, approval and public search. The WordPress Plugin Check job must also pass. CI activates the MCP Adapter and tests the SEO provider on separate database-backed installations. Real MCP transport and HTTPS application-password authentication require additional staging verification.

Additional mandatory staging checks:
- Real HTTPS Application Password authentication and revocation.
- Actual MCP Adapter discovery and execution with a compatible client.
- Article draft, media, chosen category/tag, editor review, publication/scheduling, and frontend display.
- Confirm integrations with the SEO plugin installed on staging; review and apply the suggestions, then inspect frontend output.
- Retest after each code change. Record final commit, site version, PHP version, test dates and results.
- Make the final release version and Tested up to header match verified evidence, rebuild, and run checks again. File WordPress.org submission only after passing.

No claims of passing tests until CI and manual evidence are collected.
