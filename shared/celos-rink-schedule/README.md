# CELOS Rink Schedule

Shows the City of Toronto's drop-in skating times (leisure skate, shinny and so on) on rink pages, from Toronto Open Data's [Registered Programs and Drop-in Courses Offering](https://open.toronto.ca/dataset/registered-programs-and-drop-in-courses-offering/) (Open Government Licence – Toronto). The City refreshes the data weekly and keeps about six weeks ahead. Past days drop out of the data.

## How it works

- **Which rink:** each page has a City location ID (post meta `celos_city_location_id`). It's the `id=` in the City's facility page URL, e.g. Dufferin Grove is 87. Editors set it in the page's **Rink schedule** panel.
- **Where it shows:** wherever the **Rink schedule** block is. On cityrinks.ca each rink page has it near the top, above the tabs, where the old wiki's welcome lines were. The editor shows a one-week preview; the schedule itself can't be edited there. A page with an ID but no block gets the schedule above its tabs (or at the end). The block uses the page's ID unless you give it one.
- **Data:** a daily WP-Cron job downloads `drop-in.csv` (about 4.5 MB). It keeps only the `Skate - Drop-In` rows for locations that pages use, one option per location (`celos_rink_schedule_data_<id>`). If a download fails or comes back empty, the previous data stays.
- **City notices:** an hourly job reads the City's live rink status feed (`skate_allupdates.json`, from the [Outdoor Artificial Ice Rinks](https://open.toronto.ca/dataset/outdoor-artificial-ice-rinks/) dataset). Any notice for the rink, such as a closure, repairs or no hockey, shows in a box above the schedule, red when the City marks it closed (status 0). Because pages can sit in a cache, the page script also asks this site for the current notices (`/wp-json/celos-rinks/v1/notices/<id>`, cached 5 minutes) and swaps them in. A "Closed for the Season" notice more than two weeks old is hidden when the City also lists skating there from today on, since the City sometimes leaves last season's notice up.
- **Rinks sitemap:** `/rinks-sitemap.xml` lists only the rink pages (those with a City location, plus every page the rink list at `/list-of-rinks/` links to), for submitting to Search Console on its own. On a site without that list (dufferinpark.ca) it has the page with the schedule and every page below it. It is also named in robots.txt. A rink page's lastmod moves when its schedule is refreshed.
- **Structured data:** rink pages carry schema.org JSON-LD: the rink as an `IceRink` (address and map point from the City's rink list, fetched with the schedule into `celos_rink_places`) and the next 14 days of sessions as `Event`s. Search engines and AI tools can then answer "when is public skating at Dufferin?".
- **Layout:** the grid follows the schedule's own width (a CSS container query), not the window's, so it fits beside the sidebars. Below about 600 px it becomes the list of days.
- **On the page:** every week from this one on is in the HTML. A small script shows one week at a time ("Previous / Next week", under the schedule) and marks today. On phones it shows today and half of the next day, fading out, with a "Show the rest of the week" button. On cityrinks.ca the block is also at the top of each rink page's Schedule tab (search results often link into that tab). That way a page held in a cache for a day still opens on the right week. Wide screens get a grid (programs × days) and phones get a list of days. Without the script, every week shows.

## Commands

```bash
wp celos-rinks import-map wp-content/plugins/celos-rink-schedule/cityrinks-map.json   # set IDs from slug → ID
wp celos-rinks map dufferin-park-rink 87                                              # one page (0 removes)
wp celos-rinks refresh                                                                # fetch now
wp celos-rinks status                                                                 # pages, IDs, sessions
wp eval 'celos_rs_refresh_notices();'                                                  # fetch notices now
```

`cityrinks-map.json` holds the cityrinks.ca mapping: 50 pages. Regent North is left out: that rink was removed in 2017, and the City's Regent Park schedule belongs to Regent South. Rinks the City doesn't schedule, such as the Bentway, Harbourfront, natural rinks and some others, are left out.

The `celos_rink_schedule_updated` action fires after each refresh, e.g. to purge a page cache.
