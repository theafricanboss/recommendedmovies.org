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
├── storage/              # created automatically: cached pages and lists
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

1. Back up the live site, including any existing `.htaccess`. If the server already has one, merge these rules into it instead of overwriting it.
2. Check the server runs PHP 8.x (7.4 at least) with `curl`, `mbstring`, `iconv` and `zlib`.
3. Put `.env` (with `TMDB_API_KEY`) one level above the web root, and make sure PHP can create and write the `storage` folder next to it.
4. Upload the `client` folder as the web root, without `.git` or the ignored logo drafts, then run `composer install --no-dev` (or upload `vendor/`).
5. If page markup changed since the last deploy, raise `PAGE_CACHE_VERSION` in `inc/functions.php` (see [Caching](#caching)).

**Right after uploading**

6. Purge the CDN and server caches, so they stop serving old pages.
7. Check that:
    - `/`, `/movie/27205-inception`, `/search.php?t=movie&n=Fast+%26+Furious` and `/sitemap.xml` load.
    - Project files and unknown addresses show the "Page not found" page.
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
.htaccess         Clean URLs, sitemap and icon aliases, caching and security headers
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

Missing pages show `404.php`. Error pages are never cached.

## Caching

- **Results pages** are saved after they are first built, and repeat visits get the saved copy. Searching by name shares the title's page. If TMDB is unavailable, an older copy is served when there is one.
- **Shared lists** (home page, sitemap, genres) are cached separately.
- **After changing page markup, raise `PAGE_CACHE_VERSION`** in `inc/functions.php`, so stored pages are rebuilt. Then purge the CDN and server caches, which can otherwise keep old pages for hours.
- **HTTP caching.** Pages send `Cache-Control` headers for browsers and CDNs.
- **Stylesheet.** Pages link `app.css?v=<file modification time>`, so editing the stylesheet changes its URL and browsers fetch the new one on their next page view. That is why `.htaccess` can let browsers keep CSS for 30 days.
- **Crawlers.** `robots.txt` sets what each group of crawlers may visit and how fast. Search engines and AI search bots may index the whole site.

## Live visitor badge

The badge at the bottom left reads "{n} live users". It needs no database.

- **What it counts:** visitors seen in the last 30 minutes, not only people on the site at this second. Each visitor counts once however many pages they open. The number updates without a reload, on cached pages too (`inc/footer.php`, `presence.php`).
- **Minimum:** below 5 visitors the server answers `{"count": null}` and the badge stays hidden.
- **Privacy:** no IP addresses are stored.
- **Settings:** `PRESENCE_WINDOW` and `PRESENCE_MIN` at the top of `presence.php`. If you change either, update `privacy.php` and `llms.txt` too.
- **CDN:** `/presence.php` must never be cached.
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

Styles are in section 15 of `assets/app.css`. Error pages built by `echo_error()` do not show either promotion. After changing either one, raise `PAGE_CACHE_VERSION` and purge the CDN and server caches, so cached results pages pick up the new markup.

## Contributing

You can help the project by adding features, cleaning the code and so on.

1. Fork it
2. Create your feature branch: `git checkout -b my-new-feature`
3. Commit your changes: `git commit -am 'Add some feature'`
4. Push to the branch: `git push origin my-new-feature`
5. Submit a pull request
