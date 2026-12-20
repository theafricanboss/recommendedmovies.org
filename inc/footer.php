    </main>

    <footer class="site-footer">
        <div class="shell site-footer__inner">
            <span>Data and artwork by <a href="https://www.themoviedb.org/" target="_blank" rel="noopener noreferrer">TMDB</a>. This site uses the TMDB API but is not endorsed or certified by TMDB.</span>
            <nav class="site-footer__links">
                <a href="/about.php">About</a>
                <a href="/privacy.php">Privacy</a>
                <a href="/privacy.php">Cookies</a>
                <button class="link-button d-none" type="button" data-consent-open>Cookies</button>
                <a href="https://github.com/theafricanboss/recommendedmovies.org" target="_blank" rel="noopener noreferrer">GitHub</a>
                <a href="mailto:info@theafricanboss.com">Contact</a>
                <a href="https://theafricanboss.com/schedule?utm_source=recommendedmovies&amp;utm_medium=referral&amp;utm_campaign=site_promo&amp;utm_content=footer" target="_blank" rel="noopener">Built by The African Boss</a>
            </nav>
        </div>
    </footer>

    <div class="promo-fab" data-promo-fab>
        <div class="promo-fab__panel" id="promo-fab-panel" aria-labelledby="promo-fab-title">
            <button class="promo-fab__close" type="button" aria-label="Close" data-promo-fab-close>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
            </button>
            <h2 class="promo-fab__title" id="promo-fab-title">Need a website? <span>Let's build yours.</span></h2>
            <p class="promo-fab__text">We design and develop business websites, eCommerce platforms, web applications, mobile apps and integrations.</p>
            <ul class="promo-fab__tags">
                <li>Websites</li>
                <li>eCommerce</li>
                <li>Web apps</li>
                <li>Mobile apps</li>
                <li>Integrations</li>
            </ul>
            <a class="btn promo-fab__cta" href="https://theafricanboss.com/schedule?utm_source=recommendedmovies&amp;utm_medium=referral&amp;utm_campaign=site_promo&amp;utm_content=floating_button" target="_blank" rel="noopener" data-promo-fab-cta>
                Book a free Zoom consultation
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
            </a>
            <p class="promo-fab__note">Book a call now at a time that suits you.</p>
        </div>
        <button class="promo-fab__button" type="button" aria-expanded="false" aria-controls="promo-fab-panel" data-promo-fab-toggle>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4.5 16.5c-1.5 1.26-2 5-2 5s3.74-.5 5-2c.71-.84.7-2.13-.09-2.91a2.18 2.18 0 0 0-2.91-.09z"/><path d="m12 15-3-3a22 22 0 0 1 2-3.95A12.88 12.88 0 0 1 22 2c0 2.72-.78 7.5-6 11a22.35 22.35 0 0 1-4 2z"/><path d="M9 12H4s.55-3.03 2-4c1.62-1.08 5 0 5 0"/><path d="M12 15v5s3.03-.55 4-2c1.08-1.62 0-5 0-5"/></svg>
            <span class="sr-only">Need a website? See how we can help</span>
            <span class="promo-fab__dot" aria-hidden="true"></span>
        </button>
    </div>

    <!-- Live visitor count: filled in and shown by the script below. -->
    <p class="live-badge" data-live-badge hidden>
        <span class="live-badge__dot" aria-hidden="true"></span>
        <span><strong data-live-count></strong> live users</span>
    </p>

    <!-- Two modes, set by the script below: "notice" (implied consent, outside
         the EEA/UK/CH) and "choice" (opt-in, EEA/UK/CH and "Cookie settings"). -->
    <div class="consent" role="region" aria-live="polite" aria-label="Cookie consent" data-consent data-mode="notice" hidden>
        <p class="consent__text" data-consent-mode="notice">
            By using this site, you consent to our use of cookies for analytics, as described in our
            <a href="/privacy.php">Privacy policy</a>.
        </p>
        <p class="consent__text" data-consent-mode="choice">
            We use Google Analytics cookies to see how people use this site so we can improve it.
            They are only set if you accept, and you can change your choice at any time under Cookie settings.
            <a href="/privacy.php">Privacy policy</a>
        </p>
        <div class="consent__actions" data-consent-mode="choice">
            <button class="btn" type="button" data-consent-choice="denied">Decline</button>
            <button class="btn" type="button" data-consent-choice="granted">Accept</button>
        </div>
        <button class="consent__close" type="button" aria-label="Close cookie notice" data-consent-mode="notice" data-consent-close>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
        </button>
    </div>

    <script>
    (function () {
        'use strict';

        // TMDB serves its artwork from a CDN that some networks block outright.
        // Marking a failed image hands the card back to its styled empty state,
        // so a blocked CDN degrades to a clean grid rather than broken icons.
        document.addEventListener('error', function (event) {
            var img = event.target;
            if (!img || img.tagName !== 'IMG') return;
            img.dataset.fallback = '1';
        }, true);

        // Header gains a border once the page is scrolled off the top.
        var header = document.querySelector('[data-site-header]');
        if (header) {
            var onScroll = function () {
                header.classList.toggle('site-header--scrolled', window.scrollY > 8);
            };
            onScroll();
            window.addEventListener('scroll', onScroll, { passive: true });
        }

        // Long shelves render collapsed; everything is in the DOM already, so
        // this stays purely additive — with JS off you simply see every card.
        document.querySelectorAll('[data-collapse]').forEach(function (shelf) {
            var limit = parseInt(shelf.getAttribute('data-collapse'), 10);
            var cards = Array.prototype.slice.call(shelf.querySelectorAll('.card'));
            var button = shelf.querySelector('[data-more]');
            if (!button || cards.length <= limit) return;

            var expanded = false;
            var apply = function () {
                cards.forEach(function (card, i) {
                    card.hidden = !expanded && i >= limit;
                });
                button.textContent = expanded
                    ? 'Show less'
                    : 'Show all ' + cards.length;
                button.setAttribute('aria-expanded', String(expanded));
            };
            button.addEventListener('click', function () {
                expanded = !expanded;
                apply();
                if (!expanded) shelf.scrollIntoView({ block: 'start' });
            });
            apply();
        });

        // Live title filter across every shelf on the page.
        var filter = document.querySelector('[data-filter]');
        if (filter) {
            var shelves = Array.prototype.slice.call(document.querySelectorAll('.shelf'));
            filter.addEventListener('input', function () {
                var term = filter.value.trim().toLowerCase();
                shelves.forEach(function (shelf) {
                    var matches = 0;
                    shelf.querySelectorAll('.card').forEach(function (card) {
                        var hit = !term || (card.dataset.title || '').indexOf(term) !== -1;
                        card.hidden = !hit;
                        if (hit) matches++;
                    });
                    shelf.hidden = term !== '' && matches === 0;
                    var more = shelf.querySelector('[data-more]');
                    if (more) more.hidden = term !== '';
                });
                if (!term) {
                    // Restore the collapsed state the "show more" buttons manage.
                    document.querySelectorAll('[data-collapse]').forEach(function (shelf) {
                        var button = shelf.querySelector('[data-more]');
                        if (button && button.getAttribute('aria-expanded') === 'false') {
                            var limit = parseInt(shelf.getAttribute('data-collapse'), 10);
                            shelf.querySelectorAll('.card').forEach(function (card, i) {
                                card.hidden = i >= limit;
                            });
                        }
                    });
                }
            });
        }

        // Cookie consent. EEA/UK/CH visitors (window.rmConsentOptIn, set in
        // site_head_assets) get the Accept / Decline banner until they choose;
        // everyone else gets the implied-consent notice until they close it.
        // "Cookie settings" opens the Accept / Decline banner for anyone.
        var consent = document.querySelector('[data-consent]');
        if (consent) {
            var showConsent = function (mode) {
                consent.setAttribute('data-mode', mode);
                consent.hidden = false;
            };
            var savedChoice = null;
            var noticeSeen = null;
            try {
                savedChoice = localStorage.getItem('rm-consent');
                noticeSeen = localStorage.getItem('rm-cookie-notice');
            } catch (e) {}
            var hasChoice = savedChoice === 'granted' || savedChoice === 'denied';
            if (window.rmConsentOptIn) {
                if (!hasChoice) showConsent('choice');
            } else if (!noticeSeen && !hasChoice) {
                showConsent('notice');
            }

            consent.querySelectorAll('[data-consent-choice]').forEach(function (button) {
                button.addEventListener('click', function () {
                    var value = button.getAttribute('data-consent-choice');
                    try { localStorage.setItem('rm-consent', value); } catch (e) {}
                    if (typeof gtag === 'function') {
                        gtag('consent', 'update', { analytics_storage: value });
                    }
                    consent.hidden = true;
                });
            });
            consent.querySelector('[data-consent-close]').addEventListener('click', function () {
                try { localStorage.setItem('rm-cookie-notice', '1'); } catch (e) {}
                consent.hidden = true;
            });
            document.querySelectorAll('[data-consent-open]').forEach(function (reopen) {
                reopen.addEventListener('click', function () { showConsent('choice'); });
            });
        }

        // Share button: the native share sheet on phones, copy-to-clipboard
        // elsewhere. Each share is sent to analytics as a GA4 "share" event.
        document.querySelectorAll('[data-share]').forEach(function (button) {
            var label = button.querySelector('[data-share-label]');
            var original = label ? label.innerHTML : '';
            var flash = function (text) {
                if (!label) return;
                label.textContent = text;
                setTimeout(function () { label.innerHTML = original; }, 2000);
            };
            var track = function (method) {
                window.dataLayer = window.dataLayer || [];
                window.dataLayer.push({
                    event: 'share',
                    method: method,
                    content_type: button.getAttribute('data-share-type') || 'page',
                    item_id: button.getAttribute('data-share-id') || ''
                });
            };
            button.addEventListener('click', function () {
                var data = {
                    title: button.getAttribute('data-share-title') || document.title,
                    text: button.getAttribute('data-share-text') || '',
                    url: button.getAttribute('data-share-url') || location.href
                };
                if (navigator.share) {
                    navigator.share(data).then(function () { track('native'); }).catch(function () {});
                } else if (navigator.clipboard) {
                    navigator.clipboard.writeText(data.url).then(function () {
                        flash('Link copied');
                        track('copy_link');
                    }, function () { window.prompt('Copy this link:', data.url); });
                } else {
                    window.prompt('Copy this link:', data.url);
                }
            });
        });

        // Floating "build yours" button: hovering opens the details on mouse
        // devices; a click or tap pins it open. Escape or a click elsewhere
        // closes it. Opens and CTA clicks go to GA4 as promotion events.
        var fab = document.querySelector('[data-promo-fab]');
        if (fab) {
            var fabToggle = fab.querySelector('[data-promo-fab-toggle]');
            var fabViewed = false;
            var trackPromo = function (event) {
                window.dataLayer = window.dataLayer || [];
                window.dataLayer.push({
                    event: event,
                    promotion_id: 'build-your-website',
                    promotion_name: 'Build your website',
                    creative_slot: 'floating_button'
                });
            };
            var markViewed = function () {
                if (fabViewed) return;
                fabViewed = true;
                trackPromo('view_promotion');
            };
            var setFabOpen = function (open) {
                fab.classList.toggle('is-open', open);
                fabToggle.setAttribute('aria-expanded', String(open));
                if (open) markViewed();
            };
            var closeFab = function () {
                setFabOpen(false);
                // Keep hover from reopening it until the pointer leaves.
                fab.classList.add('is-hover-off');
                fabToggle.focus();
            };
            fabToggle.addEventListener('click', function () {
                setFabOpen(!fab.classList.contains('is-open'));
            });
            fab.querySelector('[data-promo-fab-close]').addEventListener('click', closeFab);
            fab.querySelector('[data-promo-fab-cta]').addEventListener('click', function () {
                trackPromo('select_promotion');
            });
            fab.addEventListener('mouseenter', markViewed);
            fab.addEventListener('mouseleave', function () {
                fab.classList.remove('is-hover-off');
            });
            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape' && fab.classList.contains('is-open')) closeFab();
            });
            document.addEventListener('click', function (event) {
                if (fab.classList.contains('is-open') && !fab.contains(event.target)) setFabOpen(false);
            });
        }

        // Live visitor badge: one ping per visitor every 5 minutes, however
        // many pages or tabs they open. The last ping time and count are kept
        // in local storage, so other pages show the number without asking the
        // server. It counts visitors over the last 30 minutes and answers null
        // when there are too few to show (see presence.php).
        var badge = document.querySelector('[data-live-badge]');
        if (badge && window.fetch) {
            var pingEvery = 5 * 60 * 1000;
            var live = { at: 0, count: null };
            var readLive = function () {
                try {
                    var saved = JSON.parse(localStorage.getItem('rm-live'));
                    if (saved && typeof saved.at === 'number' && saved.at <= Date.now()) live = saved;
                } catch (e) {}
            };
            var saveLive = function () {
                try { localStorage.setItem('rm-live', JSON.stringify(live)); } catch (e) {}
            };
            var showLive = function () {
                var show = typeof live.count === 'number';
                if (show) badge.querySelector('[data-live-count]').textContent = live.count.toLocaleString('en-US');
                badge.hidden = !show;
            };
            var ping = function () {
                if (document.hidden) return;
                readLive();
                if (Date.now() - live.at < pingEvery) { showLive(); return; }
                live.at = Date.now();
                saveLive();
                fetch('/presence.php', { method: 'POST', cache: 'no-store' })
                    .then(function (response) { return response.ok ? response.json() : {}; })
                    .then(function (data) {
                        if (!data.busy) live.count = typeof data.count === 'number' ? data.count : null;
                        saveLive();
                        showLive();
                    })
                    .catch(function () { badge.hidden = true; });
            };
            ping();
            setInterval(ping, 30 * 1000);
            document.addEventListener('visibilitychange', ping);
        }

        // Highlight the shelf currently in view in the jump nav.
        var links = Array.prototype.slice.call(document.querySelectorAll('.subnav__link'));
        if (links.length && 'IntersectionObserver' in window) {
            var byId = {};
            links.forEach(function (link) { byId[link.getAttribute('href').slice(1)] = link; });
            var observer = new IntersectionObserver(function (entries) {
                entries.forEach(function (entry) {
                    if (!entry.isIntersecting) return;
                    links.forEach(function (l) { l.classList.remove('is-active'); });
                    var link = byId[entry.target.id];
                    if (link) link.classList.add('is-active');
                });
            }, { rootMargin: '-140px 0px -70% 0px' });
            Object.keys(byId).forEach(function (id) {
                var section = document.getElementById(id);
                if (section) observer.observe(section);
            });
        }
    })();
    </script>
</body>

</html>
