# JS Links – SEO Link Obfuscation

WordPress plugin that hides selected links from crawlers while keeping them clickable and keyboard-accessible.

- WordPress.org: https://wordpress.org/plugins/js-links/
- Plugin documentation and changelog: [readme.txt](readme.txt)

## Releasing a new version

Releases to WordPress.org are automatic (GitHub Actions, [10up/action-wordpress-plugin-deploy](https://github.com/10up/action-wordpress-plugin-deploy)).

1. Bump the version in `jslinks.php` (header `Version:` and `JSLINKS_VERSION`) and `Stable tag:` in `readme.txt`, and add a changelog entry.
2. Commit and push to `main`.
3. Push a tag named after the version (no `v`):
   ```
   git tag 2.3.0
   git push origin 2.3.0
   ```

The workflow refuses to deploy if the tag, the plugin version and the stable tag differ.

Files listed in `.distignore` stay out of the WordPress.org package. Banners and icons live in `.wordpress-org/` and are synced to the SVN `assets/` folder on each release.

Required repository secrets: `SVN_USERNAME` (WordPress.org username) and `SVN_PASSWORD` (SVN password generated in the WordPress.org profile).
