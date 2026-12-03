/**
 * Parses a URL exactly once. Returns the parsed URL only for the http/https schemes; null for
 * anything else, including a value that fails to parse.
 *
 * @since TBD
 */
export function isHttpUrl(url: string | null): URL | null {
    if (!url) {
        return null;
    }

    try {
        const parsed = new URL(url, window.location.href);

        return parsed.protocol === 'http:' || parsed.protocol === 'https:' ? parsed : null;
    } catch {
        return null;
    }
}

/**
 * Whether a parsed URL's origin matches this page's origin, or the site's home URL the server
 * printed alongside the embed script.
 *
 * @since TBD
 */
export function isSiteUrl(url: URL | null): boolean {
    if (!url) {
        return false;
    }

    if (url.origin === window.location.origin) {
        return true;
    }

    const homeUrl = (window as any).givewpDonationFormEmbedHomeUrl;

    if (typeof homeUrl !== 'string') {
        return false;
    }

    const homeOrigin = isHttpUrl(homeUrl);

    return homeOrigin !== null && url.origin === homeOrigin.origin;
}

/**
 * Whether a parsed URL is a same-site GiveWP donation form frame route. Used for a value that
 * becomes an iframe src.
 *
 * @since TBD
 */
export function isFormFrameUrl(url: URL | null): boolean {
    if (!isSiteUrl(url)) {
        return false;
    }

    const route = url.searchParams.get('givewp-route');

    return route === 'donation-form-view' || route === 'donation-confirmation-receipt-view';
}
