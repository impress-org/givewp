import {SubscriptionPeriod} from './subscriptionPeriod';

const translations = {
    monthly: 'monthly',
    quarterly: 'čtvrtletně',
    yearly: 'ежегодно',
};

jest.mock('@wordpress/i18n', () => ({
    __: (text: string) => translations[text] ?? text,
}));

describe('SubscriptionPeriodLabel.capitalize', () => {
    it('capitalizes an ASCII label', () => {
        expect(new SubscriptionPeriod('month').label().capitalize().adjective()).toBe('Monthly');
    });

    it('capitalizes a first letter with a diacritic', () => {
        expect(new SubscriptionPeriod('quarter').label().capitalize().adjective()).toBe('Čtvrtletně');
    });

    it('capitalizes a non-Latin first letter', () => {
        expect(new SubscriptionPeriod('year').label().capitalize().adjective()).toBe('Ежегодно');
    });
});
