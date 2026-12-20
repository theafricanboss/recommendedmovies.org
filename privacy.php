<?php
require './inc/functions.php';

$page_title = 'Privacy policy | Recommended Movies and TV shows';
$page_description = 'What data Recommended Movies and TV shows collects, why, and the choices you have.';
$page_canonical = SITE_URL . '/privacy.php';
header('Cache-Control: public, max-age=3600, s-maxage=86400');
include './inc/header.php';
?>

    <article class="shell prose">
        <h1>Privacy policy</h1>
        <p class="prose__meta">Last updated: 19 December 2026</p>

        <p>
            Recommended Movies and TV shows (<?php echo htmlspecialchars(preg_replace('#^https?://#', '', SITE_URL)); ?>)
            helps you find movies and TV shows to watch. We do not offer accounts, we do not sell
            data, and we do not run third-party ad networks. The only promotions on the site are for
            our own web design and development services (see <a href="#promotions">Our promotions</a>).
            This page explains the little we do collect.
        </p>

        <h2>Cookies and your consent</h2>
        <ul>
            <li>
                <strong>In the European Economic Area, the United Kingdom and Switzerland</strong>, we ask first.
                Analytics cookies are set only after you click <strong>Accept</strong> on the cookie banner.
                If you click <strong>Decline</strong>, or make no choice, Google Analytics sets no cookies.
                We work out whether to ask from your approximate location and your device's time zone, and
                ask whenever either points to these countries.
            </li>
            <li>
                <strong>Everywhere else</strong>, by using this site you consent to our use of cookies for
                analytics as described on this page. A notice says so on your first visit; closing it only
                hides the notice.
            </li>
            <li>
                Wherever you are, you can accept or decline analytics cookies, or change an earlier choice, at any time with
                <button class="link-button" type="button" data-consent-open><strong>Cookie settings</strong></button>
                (also in the footer).
            </li>
        </ul>
        <button class="link-button" type="button" data-consent-open>Manage Cookie Settings</button>

        <h2>What we collect</h2>
        <ul>
            <li>
                <strong>Analytics.</strong> We use Google Analytics (through Google Tag Manager) to understand
                how the site is used: pages viewed, titles searched, shares, clicks on our promotions,
                approximate location (country or city), device, browser and how you arrived.
                When analytics cookies are allowed (see above), Google Analytics uses cookies such as
                <code>_ga</code> to recognise returning visits. Our legal basis is your consent.
            </li>
            <li>
                <strong>Searches.</strong> The titles you search for are part of the page address
                (for example <code>/search.php?t=movie&amp;n=…</code>), so they appear in analytics and in
                standard server logs. Do not type personal information into the search box.
            </li>
            <li>
                <strong>Server logs.</strong> Like every website, our host records requests (IP address,
                browser, page and time) for security and to keep the site running.
            </li>
            <li id="live-count">
                <strong>Live visitor count.</strong> The "live users" badge at the bottom left shows how many visitors, including
                automated ones such as search engine bots, the site has seen in the last 30 minutes. It stays hidden
                when there are fewer than 5. To count each visitor once, our server turns your IP address and browser
                name into a scrambled code, using a secret key that is replaced about once a day, and stores that code
                with the time you were last seen. The count itself does not store your IP address, sets no cookies
                and is not shared with anyone. Your browser's local storage keeps the latest count and the time it was
                fetched, so it is not requested again on every page. Our legal basis is our legitimate
                interest in showing how active the site is.
            </li>
            <li>
                <strong>Your cookie choice.</strong> Whether you accepted or declined analytics, or closed the
                cookie notice, is stored in your browser's local storage, so we do not ask again on every page.
                This is not sent to us.
            </li>
        </ul>

        <h2 id="promotions">Our promotions</h2>
        <p>
            The bar at the top of each page and the round button at the bottom right promote web design and
            development services by the team behind this site. They are plain links, not ads from a third-party
            network, and they share nothing about you with anyone. If you follow one, you go to
            <code>theafricanboss.com</code>, and the link carries <code>utm_</code> parameters that only say you
            came from this site and which promotion you clicked. When you open the button's details or click
            its link, Google Analytics records that as an event, as described above. The booking page has
            its own privacy policy.
        </p>

        <h2>Third parties your browser connects to</h2>
        <ul>
            <li><strong>Google Analytics and Google Tag Manager</strong>: analytics, as above.
                See <a href="https://policies.google.com/privacy" target="_blank" rel="noopener noreferrer">Google's privacy policy</a>.</li>
            <li><strong>TMDB</strong>: posters and backdrops load from <code>image.tmdb.org</code>, which receives your IP address.
                See <a href="https://www.themoviedb.org/privacy-policy" target="_blank" rel="noopener noreferrer">TMDB's privacy policy</a>.</li>
        </ul>
        <p>Links to streaming services, IMDb, GitHub and <code>theafricanboss.com</code> take you to sites with their own privacy policies.</p>

        <h2>Your choices</h2>
        <ul>
            <li>
                Accept or decline analytics cookies, or withdraw your consent, at any time with
                <button class="link-button" type="button" data-consent-open><strong>Cookie settings</strong></button>.
                Withdrawing stops analytics cookies from then on; to remove cookies already set, delete them in your browser.
            </li>
            <li>
                You can also block or delete cookies in your browser settings, or install the
                <a href="https://tools.google.com/dlpage/gaoptout" target="_blank" rel="noopener noreferrer">Google Analytics opt-out browser add-on</a>.
                The site works the same either way.
            </li>
            <li>
                Depending on where you live (for example under the GDPR in the EU and UK, or the CCPA in
                California), you may have the right to access, correct or delete personal data about you.
                Because we have no accounts, we usually cannot link analytics data to you, but you can
                contact us and we will help where we can.
            </li>
        </ul>

        <h2>How long we keep data</h2>
        <p>
            Analytics data is kept for the retention period set in our Google Analytics property.
            Server logs are kept by our host for a limited period for security purposes.
            Codes in the live visitor count stop counting after 30 minutes and are deleted the next time
            the count updates.
        </p>

        <h2>Children</h2>
        <p>The site is not directed at children under 13 and we do not knowingly collect their data.</p>

        <h2>Changes</h2>
        <p>If this policy changes, we will update this page and the date at the top.</p>

        <h2>Contact</h2>
        <p>
            Email <a href="mailto:info@theafricanboss.com">info@theafricanboss.com</a> with any
            privacy question or request.
        </p>
    </article>

<?php include './inc/footer.php'; ?>
