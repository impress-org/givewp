const FAILED_RETURN_ARGS = ['givewp-event', 'givewp-listener', 'givewp-embed-id'];

/**
 * Whether the page URL says the donor came back to this form from a payment that did not go through.
 * These are the args of DonateControllerData::getFailedUrl().
 *
 * @since TBD
 */
export function isFailedPaymentReturn(pageUrl: string, embedId: string | null): boolean {
    // Not `new URL()`: it throws on a malformed origin-url, and that would stop the form from loading.
    const query = pageUrl.split('#')[0].split('?').slice(1).join('?');
    const params = new URLSearchParams(query);

    return (
        params.get('givewp-event') === 'donation-failed' &&
        (params.get('givewp-embed-id') || '') === (embedId || '')
    );
}

/**
 * Takes the failed return out of the address bar, so a reload does not show the message again.
 *
 * @since TBD
 */
export function clearFailedPaymentReturn(pageUrl: string): void {
    try {
        const cleanUrl = new URL(pageUrl);

        FAILED_RETURN_ARGS.forEach((arg) => cleanUrl.searchParams.delete(arg));
        window.top.history.replaceState(window.top.history.state, '', cleanUrl.toString());
    } catch (error) {
        // A malformed origin-url has nothing to clean, and a form on another site cannot change the
        // address of the page that holds it.
    }
}
