# Bejaan Resorts — All Public Pages, Static Source Export

This kit is a reproducible mirror builder for `https://bejaanresorts.com/`.
It discovers the WordPress sitemap index and links, downloads HTML pages and linked public CSS, JS, images, font and media assets, and rewrites URL references to a static folder. `capture-report.json` lists every captured page, downloaded asset, and any failure.

**It does not include the private WordPress PHP files, original theme/plugin source, MySQL database, secrets, hidden content, or a working WP backend.** Elementor popups, AJAX features, animated page state, and contact form submission cannot be guaranteed with a static mirror. See the report for incomplete files.

## Run (Windows/Linux/macOS with internet access)

```bash
python -m pip install -r requirements.txt
python mirror.py --output bejaan-export --zip BejaanResorts-All-Pages-Public-Frontend.zip
```

Preview the resulting `bejaan-export/site`:

```bash
cd bejaan-export/site
python -m http.server 8080
```

Open `http://localhost:8080/`.

## QA acceptance

- Compare original/export at 1440×900 and 390×844 using Playwright screenshot regression tests.
- Exercise Experiences dropdown using hover, keyboard, and click on desktop and mobile.
- Verify the hero & feature Swiper carousels, Elementor popup links, video autoplay, lazy images, scroll animation, form UI and in-site routing.
- Check `capture-report.json` for 404 and missing media.
- Validate all content is permitted for local QA and public output.

If true WordPress editable source is required, download the theme/plugins/uploads and database backup from the site's WordPress/hosting administrator instead of trying to obtain those from public HTTP.
