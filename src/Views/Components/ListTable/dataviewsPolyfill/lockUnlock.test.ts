const shared: Record<string, unknown> = {};

jest.mock(
    '@wordpress/private-apis',
    () => ({
        __dangerousOptInToUnstableAPIsOnlyForCoreModules: () => ({lock: jest.fn(), unlock: () => shared}),
    }),
    {virtual: true}
);

import {unlock} from './lockUnlock';

describe('DataViews unlock', () => {
    afterEach(() => {
        delete shared.kebabCase;
        delete shared.Menu;
    });

    it('adds kebabCase when WordPress no longer shares it', () => {
        shared.Menu = 'menu';

        const apis = unlock({});

        expect(apis.Menu).toBe('menu');
        expect(apis.kebabCase('resendEmail_receipts')).toBe('resend-email-receipts');
    });

    it('keeps the kebabCase WordPress shares', () => {
        shared.kebabCase = () => 'from-wordpress';

        expect(unlock({}).kebabCase('trash')).toBe('from-wordpress');
    });
});
