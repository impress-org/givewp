import type {ListTableScreen} from '@givewp/components/ListTable/state/types';

/**
 * The Campaigns list keeps its view in the URL and its search term in the tab's history. On narrow
 * screens each campaign is a card with its title, status, goal and revenue.
 *
 * @since 4.21.0 Add the card fields.
 * @since 4.21.0
 */
const listTableScreen: ListTableScreen = {
    key: 'campaigns',
    fieldRoles: {primary: 'title', secondary: ['status', 'goal', 'donationsCount', 'donorsCount', 'revenue']},
};

export default listTableScreen;
