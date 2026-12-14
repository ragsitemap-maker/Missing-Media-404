# Missing Media 404

**English** | [繁體中文](README.zh-TW.md)

**[Download the WordPress plugin · 0.5.1 ZIP](https://github.com/ragsitemap-maker/Missing-Media-404/releases/download/v0.5.1/missing-media-404-0.5.1.zip)**  ·  [Release notes](https://github.com/ragsitemap-maker/Missing-Media-404/releases/tag/v0.5.1)

WordPress 6.0+  ·  PHP 7.4+

Respond to confirmed missing local upload images with a short 404 response. This avoids rendering the full theme error page when WordPress already knows the file is missing.

## Install or update

1. Back up your site files and database before updating. Download `missing-media-404-0.5.1.zip` above.
2. Open **Plugins → Add New Plugin → Upload Plugin** in WordPress. Upload the ZIP and activate the plugin.
3. Keep the `missing-media-404/` directory on upgrades. GitHub’s automatic source archives are for developers.

## Getting started

Open **Tools → Missing Media 404** to review the main switch. The response feature starts enabled and works without a scan. Use the report to review affected pages and full image URLs, then ignore or restore individual entries.

The request must reach WordPress. Errors already handled by a CDN or the web server are outside this plugin’s scope.



License · [GPL-2.0-or-later](https://www.gnu.org/licenses/old-licenses/gpl-2.0.html)
