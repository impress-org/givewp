import {toCampaignId} from './toCampaignId';

describe('toCampaignId', () => {
    it('accepts positive integers', () => {
        expect(toCampaignId(12)).toBe(12);
        expect(toCampaignId('12')).toBe(12);
    });

    it('ignores anything that is not a positive integer', () => {
        [0, -3, 1.5, NaN, Infinity, '', '0', '-3', '1.5', '12abc', '12/comments', ' 12', null, undefined, {}, [12]].forEach(
            (value) => expect(toCampaignId(value)).toBeNull()
        );
    });
});
