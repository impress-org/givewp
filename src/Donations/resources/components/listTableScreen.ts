import type {ListTableFieldRoles, ListTableScreen} from '@givewp/components/ListTable/state/types';

/**
 * On narrow screens each donation is a card with the amount, the donor under it, then the status, the
 * date, the campaign and the form.
 *
 * @since 4.21.0
 */
const fieldRoles: ListTableFieldRoles = {
    primary: 'amount',
    description: 'donor',
    secondary: ['status', 'createdAt', 'campaign', 'form'],
};

/**
 * The amount leads each row, as the link to the donation. The donor is a link to the donor.
 *
 * @since 4.21.0
 */
const titleField = 'amount';

/**
 * The Donations list keeps its view in the URL and its search term in the tab's history. Without
 * recurring giving every donation is one-time, so the Payment Type column starts hidden.
 *
 * @since 4.21.0 Lead with the amount, and add the card fields.
 * @since 4.21.0
 */
export function donationsListTableScreen(recurringDonationsEnabled: boolean): ListTableScreen {
    return recurringDonationsEnabled
        ? {key: 'donations', titleField, fieldRoles}
        : {key: 'donations', titleField, defaults: {hiddenFields: ['paymentType']}, fieldRoles};
}

/**
 * @since 4.21.0
 */
const listTableScreen: ListTableScreen = donationsListTableScreen(
    Boolean(window.GiveDonations?.recurringDonationsEnabled)
);

export default listTableScreen;
