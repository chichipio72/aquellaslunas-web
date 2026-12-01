(function () {
    'use strict';
    const key = 'aquellasLunasAndroidAppDismissedUntil';
    const mode = document.querySelector('meta[name="android-app-promotion"]')?.content || 'off';
    const android = /android/i.test(navigator.userAgentData?.platform || navigator.userAgent || '');
    const banner = document.querySelector('[data-android-app-banner]');
    const presentation = document.querySelector('[data-app-presentation]');
    const allowedSources = ['banner', 'menu', 'qr'];
    const requestedSource = new URLSearchParams(location.search).get('source');
    let origin = allowedSources.includes(requestedSource) ? requestedSource : 'direct';
    if (origin === 'direct' && document.referrer) {
        try { origin = new URL(document.referrer).origin === location.origin ? 'internal' : 'external'; } catch (_) { /* No referrer needed. */ }
    }
    const track = (name, placement) => {
        try {
            window.aquellasLunasTrackAnalyticsEvent?.(name, {
                source: placement === 'banner' ? 'banner' : origin,
                placement, promotion_mode: mode, platform: android ? 'android' : 'other',
            });
        } catch (_) { /* Analytics must never block navigation or dismissal. */ }
    };
    document.querySelectorAll('[data-app-play]').forEach((link) => {
        link.addEventListener('click', () => track('app_google_play_click', link.dataset.appPlay));
        // Capture keyboard/new-tab actions as well, without intercepting navigation.
        link.addEventListener('auxclick', (event) => {
            if (event.button === 1) track('app_google_play_click', link.dataset.appPlay);
        });
    });
    if (presentation) track('app_presentation_view', 'presentation');
    if (!banner || !android || mode === 'off') return;
    let dismissed = false;
    let impression = false;
    const dismissedUntil = () => {
        try { return Number(localStorage.getItem(key)) || 0; } catch (_) { return 0; }
    };
    function trackImpression() {
        if (!banner.hidden && !impression && document.visibilityState === 'visible') {
            const rect = banner.getBoundingClientRect();
            if (rect.top < innerHeight && rect.bottom > 0) {
                impression = true;
                track('app_banner_impression', 'banner');
            }
        }
    }
    const update = () => {
        banner.hidden = dismissed || dismissedUntil() > Date.now();
        trackImpression();
    };
    banner.querySelector('[data-app-dismiss]').addEventListener('click', () => {
        dismissed = true;
        banner.hidden = true;
        try { localStorage.setItem(key, String(Date.now() + 30 * 86400000)); } catch (_) { /* Still dismiss for this page. */ }
        track('app_banner_dismiss', 'banner');
    });
    window.addEventListener('storage', (event) => { if (event.key === key) update(); });
    window.addEventListener('pageshow', update);
    document.addEventListener('visibilitychange', trackImpression);
    if ('IntersectionObserver' in window) {
        const observer = new IntersectionObserver(trackImpression);
        observer.observe(banner);
    } else {
        window.addEventListener('scroll', trackImpression, { passive: true });
    }
    update();
})();
