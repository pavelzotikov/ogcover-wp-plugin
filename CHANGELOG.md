# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.0] - 2026-04-09

### Added
- Initial public release of `ogCover Generator` WordPress plugin.
- Automatic OG image generation on save/publish for **blog posts** and **static pages** (`post` and `page`).
- **Page Template ID** (optional): separate template for static pages; if empty, pages use the same template as blog posts (**Template ID**).
- Meta box and manual “Update cover” regeneration in the editor for posts and pages.
- Bulk sync for all published **posts** and **pages**.
- Homepage / front cover via dedicated **Home Template ID**; `og:image` on the front page prefers that image, then falls back to the static front page’s generated cover if needed.
- `README.md` and `README.ru.md` with cross-links; release notes for quota watermark behaviour (optional in ogCover account settings).
- Automatic update check via plugin metadata endpoint.

### Changed
- Plugin implementation in `includes/class-ogcover-plugin.php`; packaging via `package-plugin.sh` (PHP, docs, and both READMEs in the zip).
- Manual regenerate AJAX uses `edit_post` for the target content.

### Security
- Nonces are required for AJAX actions.
- Capability checks on generation and sync endpoints.
