/**
 * Returns the value as a campaign ID when it is a positive integer, otherwise null.
 *
 * @since 4.21.1.1
 */
export function toCampaignId(value: unknown): number | null {
    const id = typeof value === 'number' ? value : typeof value === 'string' && /^\d+$/.test(value) ? Number(value) : NaN;

    return Number.isSafeInteger(id) && id > 0 ? id : null;
}
