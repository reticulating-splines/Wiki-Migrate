# CELOS Admin

A single, self-contained WordPress plugin that makes the admin calm and pleasant for the CELOS sites (publicbakeovens.ca, dufferinpark.ca, celos.ca, cityrinks.ca, cayley.ca, publiccommons.ca).

It has two jobs:

1. Ease Jutta's move from PmWiki, where she clicked **Edit** and typed.
2. Make the admin nicer for everyone.

It uses only core WordPress APIs. It makes no external requests, needs no build step, and relies on no third-party admin plugin. That matters because admin plugins see everything (see the Admin Menu Editor Pro incident, September 2026).

Tested on WordPress 7.1.5 with PHP 8.3, with the `celos` block theme. It needs WordPress 6.6 or newer and PHP 7.4 or newer.

## What it does

### Simple mode (a mode, not a restriction)

- **Where the switch is.** Every user who can edit has a **Simple mode: on/off** switch in the admin bar, and the same checkbox under *My profile*.
- **Defaults.** The choice is saved per user, in the user meta `celos_simple_mode`. It starts **on** for Editors and below and **off** for Administrators. An Editor who is later made an Administrator keeps Simple mode on (unless they had already switched it off).
- **Nothing is locked.** Simple mode only changes what is shown. Every screen still opens by its address, and switching off brings everything back at once.
- **Security.** The switch is a nonce-checked `admin-post.php` action that also requires `edit_posts`.

When Simple mode is on:

| Area | What you see |
|---|---|
| **Home** (replaces the Dashboard) | A big **Find a page to edit** box that searches page titles as you type (arrow keys and Enter work). Pages that only *mention* the words are listed after title matches. Also: big buttons for **Add a page**, **All pages, by folder**, **Add photos or files**, **Go to the site** and **How to…**. Two lists: **Pages you edited recently**, and **Recent changes (whole site)**, which works like PmWiki's RecentChanges and shows who changed each page, with **View** and **Undo last change** links. |
| **Menu** | Home, Pages, Photos & files, Menus, My profile. **Menus** appears only for people allowed to edit menus (Administrators). |
| **Pages** | A **folder tree**, like PmWiki groups. Pages with pages inside them are folders; top-level pages that aren't folders sit together under "Main pages". Each row shows the page's folder, when it last changed, **View**, and **Add page inside**, plus Draft/Private/Sidebar-box badges. A filter box opens the matching folders as you type, and a **Recently changed** view lists the newest changes. **Plain list (more tools)** opens WordPress's own list, for searching page text and bulk actions. |
| **On the site** | The busy admin bar is replaced by a small **✎ Edit this page · History · New page · Site admin** link at the bottom right. It is phone-friendly and leaves room at the end of the page. |
| **Editor: blocks** | Only Paragraph, Heading, List, Image, Separator, Columns, Group, the **Letter / Announcement / Document boxes**, and the theme's **Include page** and **Pages in this section**. Blocks a page *already* uses (for example tabs) stay allowed on that page, so old content still edits. |
| **Editor: design** | Only the theme's colours and font sizes. No custom colours, gradients, duotone, font sizes, line height, letter spacing, borders, shadows, padding or margins. No code editor, font uploads, block locking or custom-fields panel. |
| **Editor: layout** | No welcome guide, no "choose a pattern" pop-up and no pre-publish checklist. The toolbar is fixed at the top, buttons show text labels, and these preferences are re-applied each time, so the editor always opens the same way. The block tools in that toolbar (bold, italic, link, align, move, ⋮) stay as icons with tooltips, and "Hide block tools" is hidden, so the bar fits a 1024–1366px laptop screen without buttons running into each other. |
| **Editor: patterns** | WordPress's sample patterns and the online pattern directory are hidden; the site's own patterns remain. |
| **Wording** | **Save changes** instead of "Save", **Take off the site** instead of "Switch to draft", **Page outline** instead of "Document Overview", **Type the page title**, and a body hint that explains Enter and +. Help tabs, Screen Options, update nags and WordPress footer credits are hidden. The footer links to the how-to page. |

### For everyone, whatever the mode

- **Folder line under the title.** Every page shows "📁 In folder: Dufferin Grove Park" right under its title in the editor, or a note that it is the home page or at the top level. A **Move to another folder** button opens a searchable picker listing every folder, and you can also type to find any page. A page can't be moved inside itself. The move takes effect on save, and a message says so.
- **Add page inside.** Links from the folder tree and the site's "New page" link create the new page already in the right folder.
- **Box styles in the inserter.** Letter box, Announcement box and Document box appear as their own blocks, and are named that way in the outline.
- **Ready-made patterns** (category *CELOS*). They use the theme's Letter and Framed styles when the CELOS theme is active, and plain blocks otherwise:
  - **Letter:** date, greeting, body and signature in a letter box.
  - **Diary entry with photo:** today's date as a heading, a framed photo on the right, the text, and a divider.
  - **Photo with caption.**
- **PmWiki habits that keep working:**
  - `!! ` at the start of a line makes a heading (`!!! ` and `!!!! ` make smaller ones).
  - `* ` starts a list, `---` then Enter makes a divider, and `[[` searches for a page to link (these three are built into WordPress).
  - Adding `?action=edit` to any page address opens the editor, signing in first if needed. `?action=diff` opens the page's history, and `?action=login` signs in and returns to the page.
- **How to edit this site.** A one-screen guide under Home (Simple mode) or Dashboard (full admin), with a PmWiki → WordPress cheat sheet.
- **Clearer save messages:** "Changes saved.", "Published. It is now on the site.", "Taken off the site (now a draft)."
- **"Last edited by" is recorded on every save.** The block editor skips this, so Recent changes couldn't otherwise say who changed what.
- **CELOS green admin colour scheme.** It is the default for anyone who hasn't chosen a scheme, and anyone can pick another under *My profile*. It covers the classic screens and WordPress 7's block editor, which otherwise falls back to blue for custom schemes.
- **Image defaults.** Inserted images are *Large* and don't link to the file.
- **Longer sign-ins.** On the sign-in screen, **Keep me signed in on this computer** (WordPress's "Remember Me") starts ticked, and a remembered sign-in lasts a year instead of 14 days. Unticking it gives the usual sign-in that ends when the browser closes, for shared computers.

## Install on another CELOS site

1. Copy the `celos-admin` folder into `wp-content/plugins/`. Leave the folder name and contents unchanged; there is nothing to build.
2. Activate **CELOS Admin** under Plugins, or run `wp plugin activate celos-admin`.
3. Give Jutta the **Administrator** role, so she can edit menus, and turn Simple mode on for her: tick it under *Users → her name*, or run `wp user meta update <her login> celos_simple_mode 1`. (If her account starts as an Editor and is then promoted, Simple mode stays on by itself.) Other non-technical editors can have the **Editor** role, where Simple mode is already on.
4. Optional: open **How to edit this site** and check its wording suits that site.

For wp-env, add `"plugins": ["../../shared/celos-admin"]` to the site's `.wp-env.json`. This is how publicbakeovens.ca loads it. `tools/pmwiki2wp/new-site.sh` rewrites that file, so the same line belongs in its template; the migration session owns that script.

To keep the plugin up to date, re-copy the folder. It has no settings stored in the database apart from per-user meta.

## What's configurable

Everything is a filter, so a site can change it from a few lines in the theme or an mu-plugin. There is no settings screen to maintain.

| Filter | Default | Use |
|---|---|---|
| `celos_admin_simple_mode_default` `( bool $on, WP_User $user )` | on unless the user can `manage_options` | Change who starts in Simple mode. |
| `celos_admin_is_simple` `( bool $on, int $user_id )` | the stored choice | Force the mode on or off. |
| `celos_admin_simple_menu` `( string[] $slugs )` | Home, Pages, Media, Profile, Menus | Add `'edit.php'` to keep **Posts** on a site that uses them. |
| `celos_admin_simple_blocks` `( string[] $blocks )` | the ten or so listed above | Allow more blocks in Simple mode, e.g. `core/table`. |
| `celos_admin_find_post_types` `( string[] $types )` | `['page']` | Make Find a page, Home and the folder picker also search Posts. |
| `celos_admin_default_color_scheme` `( bool $on )` | `true` | Return `false` to leave WordPress's default colour scheme alone. |
| `celos_admin_remember_days` `( int $days, int $user_id )` | `365` | How long a "Keep me signed in" sign-in lasts. `0` keeps WordPress's 14 days. |
| `celos_admin_remember_by_default` `( bool $on )` | `true` | Return `false` to leave the box unticked and WordPress's wording. |
| action `celos_admin_calm_notices` | — | Fires when Simple mode quietens notices; remove your own nags here. |

Per-user settings are kept in user meta: `celos_simple_mode` ('1'/'0'), `celos_admin_color_chosen`, and WordPress's own `persisted_preferences` for the editor.

The colour scheme CSS is generated from WordPress's default scheme. After a big WordPress update, run `python3 tools/build-colors.py /path/to/wp-admin/css/colors/modern/colors.css` and look over the admin.

## Refinements considered

Each item below is marked kept or dropped, with the reason.

| Idea | Decision | Why |
|---|---|---|
| Quick-jump command palette | **Dropped (core has it)** | WordPress 7.1 ships an admin-wide palette (⌘K / Ctrl+K in the admin bar) that already searches pages and admin screens, and it respects the trimmed menu. In Simple mode, the big Home search box is the obvious route for Jutta. |
| Page search reachable from anywhere | **Kept, as Home + the folder filter** | One big search box is easier to discover than a keyboard shortcut. The site's "Site admin" link lands on it. |
| Clearer save and publish feedback | **Kept** | Plain messages ("Changes saved.") for everyone, and "Save changes" on the button in Simple mode. |
| "Undo last change" through revisions | **Kept** | On Home, "Undo last change" opens the version before the last save, where *Restore This Revision* puts it back. On the site, "History" (PmWiki's word) and `?action=diff` open the latest change. No custom restore code, so nothing new can go wrong. |
| "View this page" link after saving | **Dropped (core has it)** | WordPress already shows *View Page* in the save message and in the editor header. |
| Image defaults (size, alignment, captions) | **Kept, size and link only** | Large size, no link to the file. Alignment is left to the patterns, because a forced default breaks full-width photos. Captions can't be defaulted, but the patterns include a caption, and the how-to explains it. |
| Less nagging from admin notices | **Kept, in Simple mode** | Update and maintenance nags, help tabs and Screen Options are hidden. Other plugins' notices are *not* blanket-hidden, because hiding real errors is worse. Sites can add their own through `celos_admin_calm_notices`. |
| Faster media insertion | **Kept, lightly** | An "Add photos or files" button on Home, and the how-to teaches drag-and-drop onto the page, which core already does well. A custom uploader was dropped as duplicating core. |
| CELOS green admin colour scheme | **Kept** | Readable (primary green has 6:1 contrast on white). It is the default only for people who haven't chosen a scheme, and it covers WordPress 7's new editor colours. |
| Mobile-friendly admin tweaks | **Kept, for this plugin's screens** | Home, the folder tree, the edit link and the mode switch were all checked at phone width. Core's admin is already responsive, so global CSS hacks were dropped. |
| PmWiki habits (`!!` headings, `?action=edit`) | **Kept (added)** | Cheap, and they turn Jutta's muscle memory into a feature. |
| "Add page inside" a folder | **Kept (added)** | PmWiki created pages in the current group. This does the same, without a separate parent-picking step. |
| Recording "last edited by" | **Kept (added)** | Needed for Recent changes to name who changed what. The block editor doesn't record it. |
| Drag-and-drop page reordering in the tree | **Dropped** | Easy to do by accident and hard to notice. The folder picker in the editor is deliberate and reversible before saving. |
| Hiding Simple-mode screens from admins entirely | **Dropped** | The brief says mode, not restriction, so every screen stays reachable by URL. |
| "Remember me" ticked by default, longer sign-in | **Kept (your decision)** | Fewer password prompts for Jutta. The box can still be unticked on a shared computer, and the length is a filter. |
| Menus for Jutta | **Kept (your decision): Jutta is an Administrator with Simple mode on** | Menus need `edit_theme_options`. Making her an Administrator was preferred over giving every Editor the Site Editor. Simple mode keeps her admin calm; the full admin is one click away if she ever needs it. |
| Duplicate page | **Dropped (core has it)** | WordPress 7's editor already has *Duplicate* in the page's ⋮ menu. |
| Custom-built uploader or media picker | **Dropped** | Core's drag-and-drop and Media Library are good, and a second way to do the same thing adds confusion. |

## Files

```
celos-admin.php          bootstrap
inc/mode.php             Simple mode state, admin-bar switch, profile checkbox
inc/folders.php          folder labels, history/undo links, "add page inside"
inc/rest.php             /celos-admin/v1/find and /folders (title search, folder list)
inc/menu.php             Simple mode menu and admin bar
inc/home.php             Home screen, "pages you edited", last-editor tracking
inc/pages.php            Pages by folder (tree, filter, recently changed)
inc/howto.php            How to edit this site
inc/frontend.php         "Edit this page" link, ?action=edit/diff/login
inc/editor.php           allowed blocks, calmer theme.json, editor settings, labels
inc/patterns.php         Letter, Diary entry with photo, Photo with caption
inc/polish.php           colour scheme, quiet notices, footer, image defaults
inc/login.php            longer sign-ins ("Keep me signed in" ticked, one year)
assets/*.js|css          no build step; plain JS on WordPress's own packages
tools/build-colors.py    regenerates assets/colors-celos.css
```
