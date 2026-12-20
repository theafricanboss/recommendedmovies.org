# recommendedmovies.org

Type in a movie or TV show you loved and get a ranked page of what to watch next.

Live site: [recommendedmovies.org](https://recommendedmovies.org)

Each results page combines four kinds of recommendations:

- **Recommended based on theme**: films and shows about the same thing, across both movies and TV, matched through TMDB keywords (see `inc/concepts.php`).
- **Same cast & genre**: titles that share actors and at least one genre.
- **Closely ranked**: a score across franchise, crew, cast, themes, genre, era and audience ratings.
- **Other related from this cast**: everything the lead actors have appeared in.

All data and artwork comes from [TMDB](https://www.themoviedb.org/). This site uses the TMDB API but is not endorsed or certified by TMDB.

Designed and developed by [TheAfricanBoss](https://theafricanboss.com), which also builds business websites, eCommerce platforms, web applications, mobile apps and integrations. Need a website? [Book a call](https://theafricanboss.com/schedule) and let's build yours. See [House promotion](#house-promotion) for how the site promotes these services.

## Requirements

- PHP 7.4 or later (developed on PHP 8.0) with the `curl`, `mbstring`, `iconv` and `zlib` extensions
- [Composer](https://getcomposer.org/)
- A [TMDB API key](https://www.themoviedb.org/settings/api)
- Apache with `mod_rewrite` and `.htaccess` enabled (`AllowOverride All`) in production

## Setup

The `client` folder is the web root. The `.env` file and the cache folder sit one level above it, so neither can be reached from the web:

```
recommended-movies/
├── .env                  # TMDB_API_KEY=...
├── storage/              # created automatically
│   ├── page-cache/       # rendered pages, one file per title
│   ├── tmdb-cache/       # shared TMDB lists (home page, sitemap, genres)
│   ├── locks/            # limits on simultaneous page builds
│   └── presence.json     # live visitor count
└── client/               # web root (this repository)
```

1. Install dependencies from the `client` folder:
    ```
    composer install
    ```
2. Create `../.env` (next to the `client` folder) with your TMDB key:
    ```
    TMDB_API_KEY=your_tmdb_api_key
    ```

### Running locally

PHP's built-in server ignores `.htaccess`, so start it with the router script. The router applies the same rules locally:

```
php -S localhost:8090 router.php
```

Then open `http://localhost:8090`. Without `router.php`, title pages such as `/movie/27205-inception` show the home page instead.

### Deploying

**Before uploading**

1. Back up the live site, including any existing `.htaccess`. If the server already has one (for example from cPanel), merge these rules into it instead of overwriting it.
2. Check the server runs PHP 8.x (7.4 at least) with `curl`, `mbstring`, `iconv` and `zlib`.
3. Put `.env` (with `TMDB_API_KEY`) one level above the web root, and make sure PHP can create and write the `storage` folder next to it.
4. Upload the `client` folder as the web root, without `.git` or the ignored logo drafts, then run `composer install --no-dev` (or upload `vendor/`).
5. If page markup changed since the last deploy, raise `PAGE_CACHE_VERSION` in `inc/functions.php` (see [Caching](#caching-and-crawler-load)).

**Right after uploading**

6. If the site is behind Cloudflare: **Caching > Configuration > Purge Everything**, so it stops serving old pages. Also check:
    - SSL/TLS mode is **Full (strict)**, or **Full** if the host has no certificate. **Flexible** combined with the HTTPS redirect can loop.
    - Cloudflare's managed robots.txt feature (AI Crawl Control) is off, so it does not replace this site's `robots.txt`.
7. Check that:
    - `/`, `/movie/27205-inception`, `/search.php?t=movie&n=Fast+%26+Furious` and `/sitemap.xml` load.
    - `/inc/functions.php`, `/.env`, `/vendor/autoload.php` and `/nope` show the "Page not found" page.
    - `http://` and `www.` addresses redirect to `https://recommendedmovies.org`.
    - The whole site returning a 500 error means the host does not allow `Options` in `.htaccess`: delete the `Options -Indexes` line.
8. Submit `sitemap.xml` in Google Search Console and Bing Webmaster Tools. Run one title page through Google's Rich Results Test and the Facebook Sharing Debugger.
9. In GA4 and GTM: set up site search, the `share` event and the promotion events (see [Analytics](#analytics)). In GTM Preview, check both banner modes: with your system time zone set to a European one (for example Europe/Paris), the Accept / Decline banner shows, and no `_ga` cookie is set until you accept. With a non-European time zone, the implied-consent notice shows once and stays closed after you close it. Also check that the promo bar and floating button link to the booking page.

**Ongoing**

- Monitor `/` and one title page with an uptime service (for example UptimeRobot or Better Stack), so TMDB or hosting problems are noticed before visitors report them.

## URLs

| URL                                               | Page                                                         |
| :------------------------------------------------ | :----------------------------------------------------------- |
| `/`                                               | Home: search, plus popular and top rated movies and shows    |
| `/movie/{tmdb-id}-{slug}`, `/tv/{tmdb-id}-{slug}` | Recommendations for one title, e.g. `/movie/27205-inception` |
| `/search.php?t={movie\|tv}&n={title}`             | Search by name (what the search forms submit)                |
| `/about.php`, `/privacy.php`                      | About page and privacy policy                                |
| `/sitemap.xml`                                    | Generated by `sitemap.php`                                   |

The number in a title URL is the TMDB id and the slug is for readability. Old `/search.php?t=…&id=…` links and wrong or missing slugs get a 301 redirect to the correct URL. The redirect keeps query parameters such as `utm_*`. Name searches are not redirected, so analytics still records them as site searches; their canonical tag points to the title URL.

## Project structure

```
index.php         Home page
404.php           "Page not found" page
search.php        Results page for one title (by id or by name)
about.php         About page
privacy.php       Privacy policy
presence.php      Live visitor count for the badge (JSON)
sitemap.php       XML sitemap of trending, popular and top rated titles
router.php        Router for PHP's built-in server (local development only)
.htaccess         Clean URLs, sitemap and icon aliases, blocks vendor/ and project files
robots.txt        Crawler rules and crawl delays
llms.txt          Site summary for AI answer engines
inc/
  functions.php   TMDB client and caching, recommendation engine, URL helpers
  concepts.php    Thematic (keyword-based) similarity
  listing.php     Card and shelf rendering
  header.php      <head>, meta tags, structured data, consent defaults, promo bar, site header
  footer.php      Footer, floating promo button, live visitor badge, cookie notice, share button and page scripts
assets/
  app.css         The only stylesheet the site loads
  fonts/          Inter (self-hosted, woff2) and its licence
  logo.png        Cinematic logo: header and link previews
  logo-flat.png   Flat logo, source of the favicons and app icons
  default.jpg     1200x630 link preview image
  favicon*, apple-touch-icon.png, android-chrome-*.png, site.webmanifest
```

The Inter typeface is self-hosted in `assets/fonts` (SIL Open Font License, see `assets/fonts/OFL.txt`), so visitors' browsers do not contact Google Fonts.

Missing pages, and the files `.htaccess` blocks, show `404.php`. Error pages are never cached, so a brief TMDB outage cannot leave a CDN serving "Nothing found" for hours.

PHP errors are logged, not shown to visitors, unless the site runs on `localhost` or PHP's built-in server.

## Caching and crawler load

An uncached results page needs roughly 20 to 50 TMDB calls, and every page links to about 60 more titles, so a crawler can always find uncached pages. These limits keep that from exhausting the hosting plan, whose process and disk limits are shared by every site on it:

- **One file per title.** A finished page is saved gzipped in `../storage/page-cache` for 7 days (`PAGE_CACHE_TTL`). The TMDB responses behind it are not stored. A typed search adds one tiny file that remembers which title it meant, then shares that title's page. "No such title" answers are remembered for 1 day. The folder is capped at 10,000 files.
- **At most 6 pages are built at once** (`MAX_PAGE_BUILDS`), and only one request builds a given title. Other requests get an expired copy if there is one, otherwise a `503` "try again shortly" page with `Retry-After: 120`. Locks are empty files in `../storage/locks`.
- **When TMDB fails**, an older copy is served if there is one. A page built from incomplete answers is kept for 10 minutes only (`PAGE_CACHE_RETRY`), so an outage does not cause a rebuild on every visit.
- **Shared connections.** A title's own data is fetched in one merged call. The rest share up to 4 connections (`TMDB_MAX_CONNECTIONS`) over HTTP/2.
- **Shared lists** (home page, sitemap, genres) are cached in `../storage/tmdb-cache`, capped at 1,000 files.
- **Cleanup** runs at most once an hour per folder, after the response is sent, and deletes at most 2,000 files per run.
- **After changing page markup, raise `PAGE_CACHE_VERSION`** in `inc/functions.php`. Stored pages are then rebuilt as they are visited, and the old ones stay available as a fallback. Then purge the CDN and the LiteSpeed cache, which can otherwise keep old pages for up to 12 hours.
- **LiteSpeed cache.** On LiteSpeed hosts, `CacheLookup on` in `.htaccess` plus the `X-LiteSpeed-Cache-Control` header let the server answer repeat visits without starting PHP. A working setup shows `X-LiteSpeed-Cache: hit` on the second request. Each cached page is a file that counts towards the inode limit.
- **HTTP caching.** Pages send `Cache-Control` headers so a CDN can serve them without reaching PHP. Results pages are kept 5 minutes in the browser and 12 hours on the CDN; the home page 10 minutes and 6 hours.
- **Stylesheet.** Pages link `app.css?v=<file modification time>`, so editing the stylesheet changes its URL and browsers fetch the new one on their next page view. That is why `.htaccess` can let browsers keep CSS for 30 days.
- **Cloudflare.** If the site is behind Cloudflare, add a Cache Rule to cache `/`, `/movie/*`, `/tv/*`, `/search.php` and the text pages, using the origin's cache headers. A rate limiting rule on the results pages also helps against bots that ignore `robots.txt`.
- **Crawlers.** `robots.txt` lets search engines and AI search bots index everything. AI training bots get a 60-second crawl delay and are kept off results pages. Bytespider is blocked, in `robots.txt` and with a 403 in `.htaccess`. To block another crawler that ignores `robots.txt`, add its name to that `.htaccess` rule.

## Live visitor badge

The badge at the bottom left reads "{n} live users". It needs no database.

- **What it counts:** visitors that pinged `presence.php` in the last 30 minutes. Every ping counts, bots included, but each visitor counts once however many pages they open. It shows recent activity, not only people on the site at this second.
- **Pings:** each visitor's browser pings at most once every 5 minutes, however many pages or tabs are open, and only while a tab is visible (`inc/footer.php`). The last count and ping time are kept in local storage (`rm-live`). If another ping is being saved at that moment, the server answers `{"busy": true}` instead of waiting. Each reply carries the current count, so the number updates without a reload, up to 5 minutes behind. This works on cached pages too. Bots that do not run JavaScript never ping, so they are not counted.
- **Minimum:** below 5 visitors the server answers `{"count": null}` and the badge stays hidden.
- **Telling visitors apart:** a keyed hash of IP address and browser name, with a key replaced daily. People on one network with identical browsers count as one.
- **Storage:** `../storage/presence.json`, outside the web root and this repository. It holds no IP addresses. Deleting it only resets the count.
- **Settings:** `PRESENCE_WINDOW` and `PRESENCE_MIN` at the top of `presence.php`. If you change either, update `privacy.php` and `llms.txt` too.
- **CDN:** the response is sent with `Cache-Control: no-store`. Do not add a Cloudflare rule that caches `/presence.php`.
- **Layout:** styles are in section 16 of `assets/app.css`. On screens up to 1320px the badge is hidden while the cookie notice is showing. Error pages built by `echo_error()` do not show it.

## SEO and sharing

- Every page has a canonical URL, Open Graph and Twitter card tags. Link previews use the title's backdrop, or `assets/default.jpg` on other pages.
- Structured data (JSON-LD): `WebSite` and `Organization` on the home page; on results pages, a `CollectionPage` about the searched title with an `ItemList` of up to 20 recommendations.
- Results pages have a **Share recommendations** button: the native share sheet on phones, copy link elsewhere.
- Submit `https://recommendedmovies.org/sitemap.xml` in Google Search Console and Bing Webmaster Tools.

## Analytics

Google Analytics 4 is loaded through Google Tag Manager (container `GTM-MJZ9H2HL` in `inc/header.php`).

- **Site search:** in GA4, under Enhanced measurement > Site search, set the search term query parameter to `n` and the additional (category) parameter to `t`.
- **Consent:** Google Consent Mode v2, with two banner modes (`inc/footer.php`):
    - **EEA, UK and Switzerland: opt-in.** Analytics starts denied, and an Accept / Decline banner (equal styling) shows until the visitor chooses. Accept updates `analytics_storage` to granted, so GA4 sets cookies there too. Ad storage stays denied; the site runs no ads.
    - **Everywhere else: implied consent.** Analytics is granted, and a notice ("By using this site, you consent to our use of cookies…") shows until it is closed (`rm-cookie-notice` in local storage).
    - **Cookie settings** (footer and privacy page) opens the Accept / Decline banner for anyone, so consent can be withdrawn. The choice is saved as `rm-consent` and overrides the defaults on every page.
    - Who gets the opt-in is decided in `site_head_assets()` (`inc/functions.php`) by both Google's IP-based region list and the browser's time zone (European zones, Cyprus and the EU outermost regions). Either one is enough to require opt-in. Pages are cached and shared, so this is done in the browser, not on the server.
- **Shares:** the share button pushes a `share` event to the dataLayer with `method`, `content_type` and `item_id`. To record it in GA4, add a Custom Event trigger for `share` and a GA4 Event tag in GTM.
- **Promotions:** the floating button pushes GA4's standard `view_promotion` event (the first time its details open) and `select_promotion` event (CTA click), with `promotion_id`, `promotion_name` and `creative_slot` (`floating_button`). Add Custom Event triggers and GA4 Event tags for both in GTM. The announcement bar has no JavaScript; its clicks show up on the booking site through the link's `utm_*` parameters (`utm_content=announcement_bar` or `floating_button`).

## House promotion

Every page that uses `inc/header.php` and `inc/footer.php` carries two promotions for TheAfricanBoss web design and development. Both link to `https://theafricanboss.com/schedule` in a new tab.

- **Announcement bar** (top of `inc/header.php`): HTML and CSS only, always shown, not dismissible. It scrolls away with the page, so the sticky header offsets are unaffected.
- **Floating button** (bottom right, `inc/footer.php`): a rocket button. Hovering with a mouse opens a details card; a click or tap keeps it open; Esc, the close button or a click elsewhere closes it. On screens under 860px it is hidden while the cookie notice is showing, so the two do not overlap.

- **Credit links:** "Built by The African Boss" in the footer, and a "Who built this" section on `about.php`. `llms.txt` and the `creator` field in the home and about pages' JSON-LD also name TheAfricanBoss.

Every link to the booking page carries `utm_source=recommendedmovies&utm_medium=referral&utm_campaign=site_promo`, with `utm_content` set to `announcement_bar`, `floating_button`, `footer` or `about_page`.

Styles are in section 15 of `assets/app.css`. Error pages built by `echo_error()` do not show either promotion. After changing either one, raise `PAGE_CACHE_VERSION` and purge the CDN and LiteSpeed cache, so cached results pages pick up the new markup.

## Contributing

You can help the project by adding features, cleaning the code and so on.

1. Fork it
2. Create your feature branch: `git checkout -b my-new-feature`
3. Commit your changes: `git commit -am 'Add some feature'`
4. Push to the branch: `git push origin my-new-feature`
5. Submit a pull request
