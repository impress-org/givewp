import {clearFailedPaymentReturn, isFailedPaymentReturn} from './failedPaymentReturn';

const FAILED = 'https://example.org/donate/?givewp-event=donation-failed&givewp-listener=show-donation-form';

describe('isFailedPaymentReturn', () => {
    it.each([
        ['the form the donor used', `${FAILED}&givewp-embed-id=embed-1`, 'embed-1', true],
        ['a form that is not embedded', FAILED, null, true],
        ['another form on the page', `${FAILED}&givewp-embed-id=embed-1`, 'embed-2', false],
        ['a completed donation', 'https://example.org/?givewp-event=donation-completed', null, false],
        ['a page with no args', 'https://example.org/donate/', null, false],
        ['args that are only in the fragment', 'https://example.org/#?givewp-event=donation-failed', null, false],
        ['a malformed URL', 'http://', null, false],
    ])('checks %s', (_, pageUrl, embedId, expected) => {
        expect(isFailedPaymentReturn(pageUrl, embedId)).toBe(expected);
    });
});

describe('clearFailedPaymentReturn', () => {
    it('removes only the failed return args from the address bar', () => {
        window.history.replaceState(null, '', '/');

        clearFailedPaymentReturn(`${window.location.origin}/donate/?lang=nl&givewp-event=donation-failed&givewp-listener=show-donation-form&givewp-embed-id=embed-1`);

        expect(window.location.pathname + window.location.search).toBe('/donate/?lang=nl');
    });

    it('does nothing with a relative URL, so the form still loads', () => {
        expect(() => clearFailedPaymentReturn('/donate?givewp-event=donation-failed')).not.toThrow();
    });
});
