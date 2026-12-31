# iTech Content Publisher 1.1.2

**Release candidate for site acceptance tests; do not install on a production site without a backup and staging validation.** GPL-2.0-or-later. WordPress 6.9+ (Abilities API), PHP 7.4+. The supported version matrix for this candidate must pass CI and local acceptance before release.

Direct ChatGPT ↔ WordPress connection via a dedicated MCP Adapter server and a local, opt-in OAuth 2.1-profile authorization server. No external OAuth provider, paid service, AI API key or WordPress.org account is required for this direct connection. The official MCP Adapter must be active. Client eligibility and callback compatibility need live validation.

33 editorial and WooCommerce abilities: draft preparation/review, media, SEO suggestions, links, bounded quality checks, editorial scheduling proposals, site context, activity, and optional Google reports. New permissions are opt-in. The dedicated role cannot publish; a human editor approves and publishes. Editor-approved title/description, focus keyword and social text for Yoast and Rank Math; AIOSEO supports article scalar fields exposed by its REST API, including focus keyword and social text when available. WooCommerce SEO tools are opt-in.

- [Install and configure](docs/SETUP.md)
- [WooCommerce SEO](docs/WOOCOMMERCE.md)
- [Feature and permission reference](docs/STUDIO.md)
- [Five acceptance test cycles](docs/TESTING.md)
- [Security and limitations](SECURITY.md)

Build a WordPress installable ZIP with `python3 scripts/build.py`. Open **Tools → iTech Content Studio**. Never share credentials in chat or email.
