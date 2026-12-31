from pathlib import Path
from zipfile import ZipFile, ZIP_DEFLATED
root = Path(__file__).resolve().parents[1]
dist = root / 'dist'
dist.mkdir(exist_ok=True)
archive = dist / 'itech-content-publisher-1.1.2.zip'
with ZipFile(archive, 'w', ZIP_DEFLATED) as z:
    for name in ['itech-content-publisher.php', 'readme.txt', 'LICENSE', 'includes/class-itech-cp-storage.php', 'includes/class-itech-cp-editorial.php', 'includes/class-itech-cp-seo.php', 'includes/class-itech-cp-seo-fields.php', 'includes/class-itech-cp-woo.php', 'includes/class-itech-cp-studio.php', 'includes/class-itech-cp-connections.php', 'includes/class-itech-cp-setup.php', 'includes/class-itech-cp-oauth.php', 'includes/oauth-consent.php', 'docs/SETUP.md', 'docs/STUDIO.md', 'docs/WOOCOMMERCE.md', 'docs/TESTING.md', 'SECURITY.md']:
        z.write(root / name, 'itech-content-publisher/' + name)
with ZipFile(archive) as z:
    assert z.testzip() is None
print(archive)
