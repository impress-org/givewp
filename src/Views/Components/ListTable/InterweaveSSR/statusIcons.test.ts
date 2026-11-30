import {readFileSync} from 'fs';
import {resolve} from 'path';

const src = (...path: string[]) => readFileSync(resolve(__dirname, '..', '..', '..', '..', ...path), 'utf8');
const styles = readFileSync(resolve(__dirname, 'styles.scss'), 'utf8').replace(/\/\/.*$/gm, '');

// Each status list column prints `statusBadge--{value}`. A value with no rule here shows the word with no icon.
// `give_subscription` is the renewal type, which the list shows as Completed, so it needs none.
describe('status icons', () => {
    it.each([
        ['Donations', 'Donations/ValueObjects/DonationStatus.php'],
        ['Campaigns', 'Campaigns/ValueObjects/CampaignStatus.php'],
        ['Forms', 'DonationForms/ValueObjects/DonationFormStatus.php'],
        ['Subscriptions', 'Subscriptions/ValueObjects/SubscriptionStatus.php'],
    ])('%s: every status value has an icon rule', (_screen, file) => {
        const values = [...src(file).matchAll(/^\s*const [A-Z_]+\s*=\s*'([a-z_]+)';/gm)].map((match) => match[1]);

        expect(values.length).toBeGreaterThan(0);
        expect(
            values.filter((value) => value !== 'give_subscription' && !new RegExp(`&--${value}\\b`).test(styles))
        ).toEqual([]);
    });
});

// Each status colors its icon only. The word keeps the text color of the cell.
describe('status icon colors', () => {
    it.each([
        ['emerald', ['completed']],
        ['green', ['active', 'publish']],
        ['blue', ['pending', 'processing']],
        ['blue', ['refunded']],
        ['red', ['failed', 'cancelled', 'abandoned', 'revoked', 'expired']],
        ['red', ['trash', 'trashed']],
        ['yellow', ['failing', 'suspended']],
        ['orange', ['draft']],
        ['purple', ['upgraded']],
    ])('%s: %s', (hue, values) => {
        values.forEach((value) => {
            const rule = new RegExp(`&--${value}\\b[^{}]*\\{\\s*--icon-color: var\\(--givewp-${hue}-\\d+,`);

            expect(styles).toMatch(rule);
        });
    });

    it('leaves the word in the cell color', () => {
        const badge = styles.slice(styles.indexOf('.statusBadge {'), styles.indexOf('.subscriptionStatus {'));

        expect(badge).toContain('background-color: var(--icon-color, var(--givewp-grey-500, #737373))');
        expect(badge).not.toMatch(/(?<![-\w])color:(?! CanvasText)/);
    });
});

// A reached goal has its own mark, a solid green circle, so it does not read as a Completed status.
describe('goal progress', () => {
    const goal = styles.slice(styles.indexOf('.givewp-goal-progress {'), styles.indexOf('.goalProgress {'));

    it('draws the achieved check as a solid green circle', () => {
        expect(goal).toContain('mask: $icon-achieved center / contain no-repeat');
        expect(goal).toContain('background-color: #19661c');
        expect(goal).not.toContain('$icon-completed');
    });

    it('draws the ring and the check 20px, a little larger than the status circle', () => {
        expect(goal).toMatch(/&__ring,\s*&__check \{[^}]*height: 20px;\s*width: 20px;/);
        expect(goal).not.toMatch(/padding: 4px|margin-inline-start/);
        // The mask is cropped to the circle, so the check fills the same 20px as the ring.
        expect(readFileSync(resolve(__dirname, 'styles.scss'), 'utf8')).toMatch(/\$icon-achieved: url\("[^"]*viewBox='4 4 16 16'/);
    });

    // A basis wider than the label would wrap a short label under the ring with room to spare: the cell box is
    // sized from the label. A minimum width counts in that size, so the two stay side by side.
    it('keeps a short label beside the ring on small screens', () => {
        expect(goal).toMatch(/flex: 1 1 0;\s*min-inline-size: 7rem;/);
    });

    it('sets no color or weight of its own on the text', () => {
        expect(goal).not.toMatch(/(?<![-\w])color:(?! CanvasText)/);
        expect(goal).not.toContain('font-weight');
    });
});
