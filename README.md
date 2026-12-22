# iTech Content Publisher

GPL-2.0-or-later, development preview 0.3.2. **Not a production release.**
WordPress 6.9+ (Abilities API). No required paid service or telemetry. Optional OAuth introspection and Google read-only reports use explicitly configured external services.

The assistant creates and submits drafts; a human editor publishes or schedules them in WordPress. SEO title and description are applied only after editor approval. Adapters target Yoast SEO 29+, Rank Math, and AIOSEO 4.9.8+ using their existing metadata interfaces. Extended tools are opt-in per agent. See [Studio and connections](docs/STUDIO.md) for precise support and limitations.

See [setup](docs/SETUP.md), [security](SECURITY.md), and [release gate](docs/TESTING.md). Build the installable ZIP with `python3 scripts/build.py`.

Open Tools → iTech Content Studio for the guided setup, editable starter Brand Voice, per-author permissions and connection URL. The starter profile is generated locally using public metadata, not an external AI service.

Connection Manager creates a dedicated user and native WordPress Application Password in one operation or issues a new credential for an existing dedicated author. The site administrator receives connection details; secret email is deliberately opt-in.

Version 0.4.0 adds a local OAuth 2.1-profile preview for direct ChatGPT access.
The dedicated MCP server exposes only iTech abilities, requests explicit
site-admin consent, and retains the author permission model. See SETUP.md
for the exact callback, prerequisites, and known limitations.
