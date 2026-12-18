<?php
require './inc/functions.php';

$page_title = 'About | Recommended Movies and TV shows';
$page_description = 'How Recommended Movies and TV shows picks what to watch next: cast, genres, themes and closest matches, built on TMDB data.';
$page_canonical = SITE_URL . '/about.php';
$page_jsonld = [[
    '@context' => 'https://schema.org',
    '@type' => 'AboutPage',
    'name' => $page_title,
    'url' => $page_canonical,
    'isPartOf' => ['@type' => 'WebSite', 'name' => 'Recommended Movies and TV shows', 'url' => SITE_URL . '/'],
    'creator' => ['@type' => 'Organization', 'name' => 'TheAfricanBoss', 'url' => 'https://theafricanboss.com'],
]];
header('Cache-Control: public, max-age=3600, s-maxage=86400');
include './inc/header.php';
?>

    <article class="shell prose">
        <h1>About Recommended Movies and TV shows</h1>
        <p class="prose__meta">Find your next favourite in seconds.</p>

        <p>
            Type in a movie or TV show you loved and we pull together the titles most likely to
            land with you next. It is free, needs no account, and works for both films and series.
        </p>

        <h2>How the recommendations work</h2>
        <p>Every results page is built from several signals about the title you searched:</p>
        <ul>
            <li><strong>Theme</strong>: films and shows about the same thing, whichever medium they are in.</li>
            <li><strong>Same cast and genre</strong>: titles that share actors and at least one genre.</li>
            <li><strong>Closely ranked</strong>: a score across franchise, crew, cast, themes, genre, era and audience ratings.</li>
            <li><strong>Other work from the cast</strong>: everything the leads have appeared in.</li>
        </ul>
        <p>
            Each page also links to where you can watch the title and to its IMDb page, and every
            recommendation opens its own page of recommendations, so you can keep exploring.
        </p>

        <h2>Where the data comes from</h2>
        <p>
            Titles, artwork, cast, ratings and streaming availability come from
            <a href="https://www.themoviedb.org/" target="_blank" rel="noopener noreferrer">The Movie Database (TMDB)</a>.
            This site uses the TMDB API but is not endorsed or certified by TMDB.
        </p>

        <h2>Open source</h2>
        <p>
            The site is open source. Ideas, fixes and features are welcome on
            <a href="https://github.com/theafricanboss/recommendedmovies.org" target="_blank" rel="noopener noreferrer">GitHub</a>.
        </p>

        <h2>Who built this</h2>
        <p>
            Recommended Movies and TV shows is designed and developed by
            <a href="https://theafricanboss.com/schedule?utm_source=recommendedmovies&amp;utm_medium=referral&amp;utm_campaign=site_promo&amp;utm_content=about_page" target="_blank" rel="noopener">TheAfricanBoss</a>.
            We design and develop business websites, eCommerce platforms, web applications, mobile apps and
            integrations. Like this website? Book a call and let's build yours.
        </p>

        <h2>Contact</h2>
        <p>
            Questions, feedback or a title we got wrong? Email
            <a href="mailto:info@theafricanboss.com">info@theafricanboss.com</a>.
        </p>
    </article>

<?php include './inc/footer.php'; ?>
