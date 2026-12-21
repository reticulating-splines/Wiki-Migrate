# CELOS Rink Schedule

Shows the City of Toronto's drop-in skating times (leisure skate, shinny and so on) on rink pages, from Toronto Open Data's [Registered Programs and Drop-in Courses Offering](https://open.toronto.ca/dataset/registered-programs-and-drop-in-courses-offering/) (Open Government Licence – Toronto). The City refreshes the data weekly and keeps about six weeks ahead. Past days drop out of the data.

## How it works

- **Which rink:** each page has a City location ID (post meta `celos_city_location_id`). It's the `id=` in the City's facility page URL, e.g. Dufferin Grove is 87. Editors set it in the page's **Rink schedule** panel.
- **Where it shows:** just above the page's tabs (and the separator line before them), so it comes first. A page without tabs gets it at the end. To put it somewhere else, add the **Rink schedule** block. It uses the page's ID unless you give it one.
- **Data:** a daily WP-Cron job downloads `drop-in.csv` (about 4.5 MB). It keeps only the `Skate - Drop-In` rows for locations that pages use, one option per location (`celos_rink_schedule_data_<id>`). If a download fails or comes back empty, the previous data stays.
- **City notices:** an hourly job reads the City's live rink status feed (`skate_allupdates.json`, from the [Outdoor Artificial Ice Rinks](https://open.toronto.ca/dataset/outdoor-artificial-ice-rinks/) dataset). Any notice for the rink, such as a closure, repairs or no hockey, shows in a box above the schedule, red when the City marks it closed (status 0). Because pages can sit in a cache, the page script also asks this site for the current notices (`/wp-json/celos-rinks/v1/notices/<id>`, cached 5 minutes) and swaps them in. A "Closed for the Season" notice more than two weeks old is hidden when the City also lists skating there from today on, since the City sometimes leaves last season's notice up.
- **On the page:** every week from this one on is in the HTML. A small script shows one week at a time ("Previous / Next week") and marks today. That way a page held in a cache for a day still opens on the right week. Wide screens get a grid (programs × days) and phones get a list of days. Without the script, every week shows.

## Commands

```bash
wp celos-rinks import-map wp-content/plugins/celos-rink-schedule/cityrinks-map.json   # set IDs from slug → ID
wp celos-rinks map dufferin-park-rink 87                                              # one page (0 removes)
wp celos-rinks refresh                                                                # fetch now
wp celos-rinks status                                                                 # pages, IDs, sessions
wp eval 'celos_rs_refresh_notices();'                                                  # fetch notices now
```

`cityrinks-map.json` holds the cityrinks.ca mapping: 51 pages. Rinks the City doesn't schedule, such as the Bentway, Harbourfront, natural rinks and some others, are left out.

The `celos_rink_schedule_updated` action fires after each refresh, e.g. to purge a page cache.
