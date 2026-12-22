# Release gate

Do not submit version 0.3.0 to WordPress.org. This is a development preview. At least five independent, successful WordPress integration runs of the final candidate are required; syntax checks are not integration tests.

The CI matrix provisions fresh WordPress/MySQL sites with 7.1.2, 7.1.3, 7.1.4, 7.1.5 and 7.2, using PHP 8.2/8.3. Tests exercise actual WordPress ability registration, REST dispatch, role permissions, draft persistence, HTML filtering, Bulgarian SEO suggestions, duplicate slug, another user's draft, approval and public search. The WordPress Plugin Check job must also pass. CI activates the MCP Adapter and tests the SEO provider on separate database-backed installations. CI also exercises the actual MCP HTTP transport with an application password on disposable localhost. Production HTTPS connectivity and revocation require staging verification.

Additional mandatory staging checks:
- Real HTTPS Application Password authentication and revocation.
- Actual MCP Adapter discovery and execution with a compatible client.
- Article draft, media, chosen category/tag, editor review, publication/scheduling, and frontend display.
- Confirm integrations with the SEO plugin installed on staging; review and apply the suggestions, then inspect frontend output.
- Retest after each code change. Record final commit, site version, PHP version, test dates and results.
- Make the final release version and Tested up to header match verified evidence, rebuild, and run checks again. File WordPress.org submission only after passing.

No claims of passing tests until CI and manual evidence are collected.

## Verified run: v0.2.1

GitHub Actions run 51175232584, 22 December 2026: all five integration jobs passed. MCP Adapter 0.7.4 was installed and actual anonymous rejection, application-password authentication, MCP initialize/list/execute and draft creation passed. Yoast 29.1, Rank Math 1.0.285 and AIOSEO 5.0.7 applied and verified title/description. WordPress 7.1.2/7.1.3/7.1.4/7.1.5/7.2, PHP 8.2.37 and 8.3.38.

https://github.com/itechbg/itech-content-publisher/actions/runs/51175232584

The 0.2.2 changes address Plugin Check findings; repeat all checks before release.

## Studio test gate

New tests cover default-deny grants, own/foreign draft reads, undo and stale snapshots, quality/calendar/brand/diagnostics, audit, rate limit, OAuth validation and mocked Google requests. Live OAuth discovery and Google credentials require staging.
