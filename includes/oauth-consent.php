<?php
/** Standalone OAuth approval view. Included only after request and administrator validation. */
defined( 'ABSPATH' ) || exit;
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php esc_html_e( 'Authorize ChatGPT connection', 'itech-content-publisher' ); ?></title>
<style>
:root{color-scheme:light;--text:#142639;--muted:#526478;--line:#dce4ec;--accent:#075b86;--surface:#fff}
*{box-sizing:border-box}
body{margin:0;min-height:100vh;background:#eef3f8;color:var(--text);font:16px/1.5 system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}
.shell{width:min(100% - 32px,620px);margin:clamp(24px,6vh,64px) auto}
.brand{display:flex;align-items:center;gap:12px;margin:0 0 20px;font-weight:700;letter-spacing:-.02em}
.mark{display:grid;place-items:center;width:42px;height:42px;border-radius:12px;background:#063d59;color:#fff;font-size:19px;font-weight:800;letter-spacing:-.08em}
.brand small{display:block;color:var(--muted);font-size:12px;font-weight:500;letter-spacing:0}
.card{background:var(--surface);border:1px solid var(--line);border-radius:20px;box-shadow:0 12px 40px #173a5610;overflow:hidden}
.intro,.permissions,.actions{padding:24px 28px}
.intro{border-top:5px solid var(--accent)}
h1{font-size:clamp(23px,4.7vw,32px);line-height:1.16;letter-spacing:-.045em;margin:4px 0 12px}
h2{font-size:16px;margin:0 0 12px}
p{margin:0 0 12px}
.muted{color:var(--muted);font-size:14px}
.context{margin:18px 0 0;display:grid;gap:0;border:1px solid var(--line);border-radius:12px;padding:3px 14px;background:#f8fafc}
.context div{display:grid;grid-template-columns:110px 1fr;gap:12px;padding:10px 0;min-width:0}
.context div+div{border-top:1px solid var(--line)}
dt{color:var(--muted);font-size:13px}dd{margin:0;font-size:14px;font-weight:600;overflow-wrap:anywhere;min-width:0}
.site-url{display:block;font-weight:400;font-size:12px;color:var(--muted)}
.permissions{border-top:1px solid var(--line)}
.rules{list-style:none;padding:0;margin:0 0 16px}
.rules li{display:flex;gap:10px;align-items:baseline;margin:8px 0;font-size:14px}
.rules li::before{content:"";flex:none;width:7px;height:7px;border-radius:50%;background:#167653}
details{border:1px solid var(--line);border-radius:10px;padding:12px;font-size:13px}
summary{cursor:pointer;font-weight:600;color:#174e6d}
details ul{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:5px 16px;padding:4px 0 0 17px;margin:12px 0 0}
details li{overflow-wrap:anywhere}code{font:12px/1.5 ui-monospace,monospace}
.actions{background:#f8fafc;border-top:1px solid var(--line)}
.buttons{display:flex;gap:10px;margin-top:18px}
button{border:1px solid var(--line);border-radius:10px;padding:12px 16px;min-height:48px;font:inherit;font-weight:700;cursor:pointer}
.allow{flex:2;background:var(--accent);border-color:var(--accent);color:white}
.deny{flex:1;background:white;color:var(--text)}
.allow:hover{background:#064a6e}.deny:hover{background:#e8eef4}
button:focus-visible,summary:focus-visible{outline:3px solid #0078b8;outline-offset:3px}
.footer{margin:16px 0;text-align:center;color:var(--muted);font-size:12px}
@media(max-width:420px){.shell{width:calc(100% - 24px);margin:18px auto}.intro,.permissions,.actions{padding:20px}.context div{grid-template-columns:1fr;gap:2px}.buttons{flex-direction:column}.allow,.deny{width:100%}}
@media(prefers-color-scheme:dark){:root{color-scheme:dark;--text:#e9f1fb;--muted:#a9bdd0;--line:#35475a;--accent:#0876a7;--surface:#172433}body{background:#101b28}.context,.actions{background:#1d2c3c}.deny{background:#25364a}.deny:hover{background:#30465d}summary{color:#8ed6fd}.rules li::before{background:#6ad7a8}}
</style>
</head>
<body>
<main class="shell">
  <div class="brand"><span class="mark" aria-hidden="true">iT</span><div>iTech Content Publisher<small><?php esc_html_e( 'Secure site connection', 'itech-content-publisher' ); ?></small></div></div>
  <section class="card" aria-labelledby="consent-title">
    <div class="intro">
      <h1 id="consent-title"><?php esc_html_e( 'Connect ChatGPT to your website', 'itech-content-publisher' ); ?></h1>
      <p class="muted"><?php esc_html_e( 'Review the account and permissions before authorizing access.', 'itech-content-publisher' ); ?></p>
      <dl class="context">
        <div><dt><?php esc_html_e( 'Application', 'itech-content-publisher' ); ?></dt><dd>ChatGPT</dd></div>
        <div><dt><?php esc_html_e( 'Website', 'itech-content-publisher' ); ?></dt><dd><?php echo esc_html( get_bloginfo( 'name' ) ); ?><span class="site-url"><?php echo esc_html( home_url( '/' ) ); ?></span></dd></div>
        <div><dt><?php esc_html_e( 'Agent account', 'itech-content-publisher' ); ?></dt><dd><?php echo esc_html( $agent->user_login ); ?></dd></div>
      </dl>
    </div>
    <div class="permissions">
      <h2><?php esc_html_e( 'What ChatGPT can access', 'itech-content-publisher' ); ?></h2>
      <ul class="rules">
        <li><?php esc_html_e( 'Only the tools enabled for this dedicated agent in Content Studio.', 'itech-content-publisher' ); ?></li>
        <li><?php esc_html_e( 'No administrator access or direct publishing.', 'itech-content-publisher' ); ?></li>
        <li><?php esc_html_e( 'You can change permissions or revoke the connection at any time in WordPress.', 'itech-content-publisher' ); ?></li>
      </ul>
      <details>
        <summary><?php /* translators: %d is the number of enabled MCP tools. */ printf( esc_html__( 'Enabled tools (%d)', 'itech-content-publisher' ), count( $grants ) ); ?></summary>
        <?php if ( $grants ) : ?>
          <ul><?php foreach ( $grants as $grant ) : ?><li><code><?php echo esc_html( $grant ); ?></code></li><?php endforeach; ?></ul>
        <?php else : ?>
          <p><?php esc_html_e( 'No tools are currently enabled.', 'itech-content-publisher' ); ?></p>
        <?php endif; ?>
      </details>
      <p class="muted" style="margin-top:12px;margin-bottom:0"><?php esc_html_e( 'Requested access:', 'itech-content-publisher' ); ?> <code><?php echo esc_html( $p['scope'] ); ?></code></p>
    </div>
    <div class="actions">
      <p class="muted"><?php esc_html_e( 'Only approve if you initiated this connection. The previous ChatGPT grant is replaced when the new authorization is exchanged.', 'itech-content-publisher' ); ?></p>
      <form method="post" action="<?php echo esc_url( $action ); ?>">
        <?php wp_nonce_field( $nonce, '_wpnonce', false ); ?>
        <?php foreach ( $p as $key => $value ) : ?>
          <input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value ); ?>">
        <?php endforeach; ?>
        <div class="buttons">
          <button type="submit" class="deny" name="consent" value="deny"><?php esc_html_e( 'Deny', 'itech-content-publisher' ); ?></button>
          <button type="submit" class="allow" name="consent" value="approve"><?php esc_html_e( 'Approve connection', 'itech-content-publisher' ); ?></button>
        </div>
      </form>
    </div>
  </section>
  <p class="footer"><?php esc_html_e( 'Authorization is handled by this WordPress site. No external OAuth provider is used.', 'itech-content-publisher' ); ?></p>
</main>
</body>
</html>
