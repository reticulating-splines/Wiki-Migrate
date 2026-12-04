# pmwiki2wp

Move a [PmWiki](https://www.pmwiki.org/) site into WordPress, so it can be edited with the block editor (Gutenberg, core blocks only). This includes farms of several wikis served under one domain.

Built to move the CELOS family of community sites in Toronto (publicbakeovens.ca, celos.ca, cityrinks.ca, dufferinpark.ca, cayley.ca) off PmWiki 2.2 and Henrik's *FoldersCMS* skin. The parser knows that skin's recipes, but the pipeline is general.

What it does:

- **Pages.** Each wiki page becomes a WordPress page. Folders (groups) become parent pages, and the page's creation and last-edited dates are kept. Password-protected groups become private pages.
- **Markup.** Wiki markup becomes valid core blocks: headings, lists, images with captions and alignment, separators, tables (`||` and `(:table:)`), columns, tabs (`core/tabs`), galleries (`thumblist`), raw HTML (`(:html:)`), and boxed groups for letter, announce, document, crossbar and sidebar boxes.
- **Includes and page lists.** `includepage` and `includefieldpage` (cross-wiki includes) become a dynamic *Include page* block, so included content stays in sync. `pagelist` becomes a list of links, with backlinks and group and name filters.
- **Media.** Uploads, InterMap shortcuts (`Gardens-Uploads:x.jpg`, `Cob-Photos:y.jpg`) and plain files the wiki linked to (photo and PDF folders) are all imported into the Media Library.
- **Old addresses.** Old URLs keep working: `wiki.php?n=Group.Page`, `/prefix/wiki/wiki.php/Group/Page` and `/wiki/uploads/...` redirect (301) to their new addresses.
- **Look.** The **celos** block theme recreates the FoldersCMS look: header tabs, a *Folder contents* box, a *Folders* list, and per-page wiki sidebars. It works at phone width.
- **Accessibility.** The theme targets WCAG 2.1 AA, which AODA requires:
  - text colours meet the contrast minimums;
  - keyboard focus is clearly visible;
  - the skip link goes to `<main>`;
  - sidebar box titles are real headings and navigation is labelled;
  - images get alt text from their captions or readable file names;
  - links never open new windows;
  - animation is reduced when the visitor asks for it.
- **Search engines.** Each page gets a meta description (its excerpt), Open Graph tags, and JSON-LD for the website, the page and its breadcrumb trail. Core XML sitemaps are kept, without the sidebar pages. All of this steps aside if an SEO plugin is active.
- **Language models.** `/llms.txt` serves a Markdown outline of the site with a one-line summary of each page. Pages are plain semantic HTML.

## Layout

```
tools/pmwiki2wp/
  pmwiki.py      PmWiki page files -> a neutral content tree (no WordPress knowledge)
  gutenberg.py   content tree -> block markup that matches the editor's own serializer
  build.py       driver: export (parse, plan pages, list media) and content (serialize)
  wp/import.php  WP-CLI phases: setup | media | pages | content | site
  new-site.sh    scaffold a local wp-env WordPress for one site
  migrate.sh     run every phase; safe to re-run (it updates rather than duplicates)
  deploy.sh      push the local build to a server over SSH
  qa.py          report wiki markup that survived conversion
  emdash_seed.py the same content tree -> an EmDash (Cloudflare) seed, experimental
shared/celos/    the block theme
examples/        the site-config.json used for each CELOS site
```

## Use

You need Python 3.10+, Docker and Node (for [`@wordpress/env`](https://www.npmjs.com/package/@wordpress/env)).

1. Make a folder for the site with the PmWiki backup inside it, plus a `site-config.json` (see `examples/`). For example `MySite/mysite.org/wiki/wiki.d`, with `"source": "mysite.org"`.
2. Scaffold a local WordPress for it (8891 is the port):
   ```bash
   tools/pmwiki2wp/new-site.sh MySite 8891
   ```
3. Start it:
   ```bash
   (cd MySite/wordpress && npx @wordpress/env start)
   ```
4. Run the migration:
   ```bash
   tools/pmwiki2wp/migrate.sh MySite
   ```
5. Check it at `http://localhost:8891/`. The local login is `admin` / `password`.
6. Check for markup that didn't convert:
   ```bash
   python3 tools/pmwiki2wp/qa.py MySite
   ```
7. Deploy. This sets the site to "discourage search engines"; switch that off at go-live.
   ```bash
   tools/pmwiki2wp/deploy.sh MySite user@host /path/to/wordpress https://new.example.org
   ```

### site-config.json

| key | meaning |
| --- | --- |
| `source` | the backup folder, relative to the site folder |
| `hosts` | the old domain(s); absolute links to them become internal links |
| `title`, `tagline`, `timezone`, `contact_email` | site settings |
| `source_url` | optional link to this code; "How this site was made" then says the tools are open source and links to it |
| `umami_website_id`, `umami_script` | optional: count visits with a self-hosted [Umami](https://umami.is/) as well as Koko (the theme adds the script for visitors who are not signed in, on the site's own address only); Privacy and "How this site was made" then mention it. `umami_script` defaults to `https://stats.broadreachcanada.ca/script.js` |
| `wikis` | for farms: `[{"prefix": "oven", "dir": "oven/wiki", "title": "Bake Ovens & Food", "slug": "bake-ovens"}]`. The first wiki is the top level and the others become sections. Leave this out for a single wiki at `wiki/`. |
| `logo`, `extra_media`, `extra_files` | header logo (`Group/file.jpg` for an upload, or `file:path` relative to `source`) |
| `tabs`, `folders`, `folders_title` | header tabs and the left Folders list. By default they're read from `Site.HeaderBlock` and `Site.FolderList`. |
| `sidebar_right` | block markup for the right column. `{{media:Group/file}}`, `{{media-id:...}}` and `{{page:Group.Page}}` are filled in. |
| `sidebar_left_pages`, `sidebar_right_pages` | wiki pages (e.g. `Site.SiteSidebar`) to convert into the theme's sidebars |
| `page_sidebars` | `true` shows each page's `Page-Sidebar`, `Group.Sidebar` and `DepartmentSidebar` beside it, as the FoldersCMS skin did |
| `intermap_files` | InterMap sources (`local/farmmap.txt`, `Site.InterMap`) for `Name-Uploads:` style links |
| `static_files` | `true` imports plain files on the old site that pages link to (photos, PDFs) |
| `front_style` | an extra style for the home page only (`chalkboard`) |

## Limits

- Conditional markup (`(:if:)`), forms, page variables and most custom recipes are dropped. Their content is kept where there is any.
- Links to pages that never existed (PmWiki's "?" links) become plain text. `export/content_report.json` lists them.
- Media that doesn't exist in the backup is listed in `export/missing_uploads.json`.

## Credits

Built by [Word and Data](https://wordanddata.com/) to move the CELOS sites to WordPress.

## Licence

MIT
