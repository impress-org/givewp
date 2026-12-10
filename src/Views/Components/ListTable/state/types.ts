import type {Density, Filter, ViewTable} from '@wordpress/dataviews';
import type {FilterDeclaration, StatusVocabularyEntry} from '../filters/types';

/**
 * The view of a list table. The list always renders the DataViews table layout.
 *
 * @since 4.21.0
 */
export type ListTableView = ViewTable;

/**
 * The screens that can keep a view in the URL and store a layout. Keep this list equal to the keys in
 * `src/Framework/ListTable/Layouts/ListTableScreens.php`; `screenKeys.test.ts` checks it.
 *
 * @since 4.21.0
 */
export const LIST_TABLE_SCREEN_KEYS = [
    'campaigns',
    'donation-forms',
    'campaign-forms',
    'donations',
    'donors',
    'subscriptions',
    'event-tickets',
    'subscription-donations',
] as const;

/**
 * @since 4.21.0
 */
export type ListTableScreenKey = (typeof LIST_TABLE_SCREEN_KEYS)[number];

/**
 * The density of the table, as DataViews offers it.
 *
 * @since 4.21.0
 */
export type ListTableDensity = Density;

/**
 * Which columns a card shows in the narrow layout (782 px and below). Every other column is hidden
 * there, and the ID column always shows as a small badge.
 *
 * @since 4.21.0
 */
export type ListTableFieldRoles = {
    /** Shown first and large: the card's title. */
    primary: string;
    /** Shown right under the title. */
    description?: string;
    /** Shown beneath, each with its label, in this order. */
    secondary: string[];
};

/**
 * One config object per screen, kept next to the screen. The server column schema is the base; the
 * defaults here only override it.
 *
 * @since 4.21.0 Add `fieldRoles` and `titleField`.
 * @since 4.21.0
 */
export interface ListTableScreen {
    key: ListTableScreenKey;
    /**
     * The column that leads each row: first, in bold, and the one that cannot be hidden. Without it, the
     * donor, title or donor information column does.
     */
    titleField?: string;
    /** The card fields of the narrow layout. Without them the column kinds pick the fields. */
    fieldRoles?: ListTableFieldRoles;
    defaults?: {
        /** Default 30, snapped to the offered page sizes. */
        perPage?: number;
        /** Default `balanced`. */
        density?: ListTableDensity;
        /** Hidden by default, on top of the server schema. */
        hiddenFields?: string[];
        /** Shown by default, on top of the server schema. */
        visibleFields?: string[];
    };
}

/**
 * How it is shown: the part of the view kept in the stored layout.
 *
 * @since 4.21.0
 */
export type ViewLayoutPart = Required<Pick<ListTableView, 'fields' | 'perPage'>> & {density: ListTableDensity};

/**
 * The defaults of one screen, resolved once per page from its config and the server column schema.
 *
 * @since 4.21.0
 */
export interface ScreenDefaults {
    /** Visible field ids, in order. */
    fields: string[];
    /** Every field id that can be shown, in server order, with the pinned field last. */
    fieldOrder: string[];
    density: ListTableDensity;
    perPage: number;
    sort: Required<ListTableView>['sort'];
    titleField?: string;
    /** Set to false when the server schema hides the title column; absent otherwise. */
    showTitle?: false;
    /** Fields that can never be hidden. */
    lockedFields: string[];
    /** A field that always stays last. */
    pinnedLast?: string;
    /** Filters applied by default (test mode on a test site, a standalone hidden filter of the old settings). */
    filters: Filter[];
}

/**
 * The view parts read from or written to the URL.
 *
 * @since 4.21.0
 */
export interface ViewQuery {
    page?: ListTableView['page'];
    perPage?: ListTableView['perPage'];
    sort?: ListTableView['sort'];
    filters: Filter[];
    testMode?: boolean;
    search?: ListTableView['search'];
}

/**
 * What the URL parser and serializer need to know about a screen.
 *
 * @since 4.21.0 Read the filters only from the declarations; drop `filterSettings`.
 * @since 4.21.0 Add the filter declarations, the status vocabulary and the test-mode switch.
 * @since 4.21.0
 */
export interface ViewQueryContext {
    /** The screen's filter declarations: one URL parameter per bar filter. */
    filters: FilterDeclaration[];
    /** The server's status vocabulary, which checks `options: 'statuses'` values. Default none. */
    statuses?: StatusVocabularyEntry[];
    /** The screen has the test-mode switch. Default false. */
    testModeToggle?: boolean;
    /** Ids of the columns with `sortable: true`. */
    sortableFields: string[];
    defaults: ScreenDefaults;
    /** The site's payment mode (`paymentMode` prop): true when the site is in test mode. */
    siteTestMode: boolean;
}

/**
 * The parsed URL. `corrected` means the address must be replaced: an invalid part was dropped or a
 * legacy bare name was read. `legacyKeys` are the bare names to remove when the address is written.
 *
 * @since 4.21.0
 */
export type ParseResult = {query: ViewQuery; corrected: boolean; legacyKeys: string[]};

/**
 * The layout stored for a user and a screen. It holds only what differs from the screen defaults.
 *
 * @since 4.21.0
 */
export interface StoredLayout {
    version: 1;
    /** Only fields whose visibility differs from their default. */
    visibility?: Record<string, boolean>;
    /** The full visible order, only when it differs from the default order. */
    order?: string[];
    density?: ListTableDensity;
    perPage?: number;
}
