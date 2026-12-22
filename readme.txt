=== iTech Content Publisher ===
Contributors: itechbg
Tags: editorial, drafts, rest api, mcp, publishing
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.2.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Prepare article drafts through WordPress Abilities API, with editorial approval before publication.

== Description ==

iTech Content Publisher is a free development preview for editorial workflows. It registers three restricted WordPress abilities: save an article draft, submit a draft for review, and search public articles. An editor reviews and publishes through the normal WordPress editor. No API in this plugin publishes an article.

The plugin stores SEO suggestions. A separate editor can explicitly apply them to Yoast SEO 29+, Rank Math, or AIOSEO 4.9.8+. Exactly one provider must be active. It does not generate independent frontend metadata.

The optional WordPress MCP Adapter makes these abilities discoverable to compatible MCP clients. It is not bundled or required for REST access. The plugin does not make outbound requests, collect telemetry, or require a paid service.

Source and development: https://github.com/itechbg/itech-content-publisher

== Installation ==

1. Install and activate the plugin on a test WordPress site version 6.9 or later.
2. Create a separate user with the iTech Content Author role, with no additional roles.
3. On an HTTPS site, create an Application Password for that account.
4. Configure a compatible client using the WordPress Abilities API or install the optional WordPress MCP Adapter.
5. Review submitted drafts in Posts before publishing.

== Frequently Asked Questions ==

= Can it publish automatically? =

No. The dedicated role has no publishing capability. Use a separate editor account for review and publishing or scheduling.

= Does it send data to an AI service? =

No. A separately configured client may send data to its own provider. The plugin itself only processes authenticated requests.

= Can I uninstall it? =

Yes. Articles and editorial suggestions are retained deliberately. Revoke application passwords and remove or reassign the dedicated accounts yourself.

== Changelog ==

= 0.2.2 =
* Editor-approved SEO provider synchronization, pending-post protection and MCP HTTP integration test.

= 0.1.0 =
* Initial development preview with draft and review abilities.
