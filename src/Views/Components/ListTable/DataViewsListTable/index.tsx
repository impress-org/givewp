import {
    type ComponentProps,
    createContext,
    createElement,
    type ReactNode,
    useCallback,
    useContext,
    useEffect,
    useMemo,
    useRef,
    useState,
} from 'react';
import cx from 'classnames';
import {__experimentalHStack as HStack, Spinner} from '@wordpress/components';
import {speak} from '@wordpress/a11y';
import {DataViews} from '@wordpress/dataviews/wp';
import {__} from '@wordpress/i18n';
import type {Action, Field, View} from '@wordpress/dataviews';
import type {ListTableItem} from '../ListTablePage/types';
import useDelayedFlag from '../hooks/useDelayedFlag';
import useNewRecordHighlight from '../hooks/useNewRecordHighlight';
import ListTablePagination, {ArrowsPagination} from './ListTablePagination';
import ListTableTotal from './ListTableTotal';
import './styles.scss';

/**
 * How the list is laid out: a table, or one card per record at 782 px and below.
 *
 * @since 4.21.0
 */
export type ListTableLayoutMode = 'wide' | 'narrow';

/**
 * @since 4.21.0 Add the `viewMenu` slot.
 * @since 4.21.0 Add `layoutMode`.
 * @since 4.21.0 Add `highlighted` and `onHighlightEnd`.
 * @since 4.21.0 Drop `search` and `searchLabel`: the search box and the filter bar are always Give's.
 * @since 4.21.0 Add the `searchBox`, `searchHint` and `filterBar` slots.
 * @since 4.21.0
 */
export interface DataViewsListTableProps {
    view: View;
    onChangeView: (view: View) => void;
    fields: Field<ListTableItem>[];
    actions: Action<ListTableItem>[];
    data: ListTableItem[];
    /** The total, or `null` while it is not known: the footer then shows only the previous and next arrows. */
    paginationInfo: {totalItems: number; totalPages: number} | null;
    /** Whether a page after this one has rows. Used while the total is not known; `true` until the first answer. */
    hasNextPage?: boolean;
    isLoading: boolean;
    /** True when the request failed. The page control stays, with the last known pages, so the user can go back. */
    hasError?: boolean;
    selection: string[];
    onChangeSelection: (ids: string[]) => void;
    /** New records to point out: their rows fade in, and a single one is scrolled to. */
    highlighted?: string[];
    /** Called once the highlight is over. */
    onHighlightEnd?: () => void;
    empty: ReactNode;
    perPageSizes: number[];
    /** True while the layout is the screen default. "Reset view" in the view options is disabled then. */
    isDefaultLayout?: boolean;
    /** Puts the layout back to the screen defaults. Without it there is no "Reset view" in the view options. */
    onResetLayout?: () => void;
    /** Give's labeled search box, in place of the DataViews one. None when the list has no search. */
    searchBox?: ReactNode;
    /** The search box's hint line, under the search and the filters. Hidden with the search box. */
    searchHint?: ReactNode;
    /** Give's filter bar, in place of the DataViews filter toggle and filter row. */
    filterBar?: ReactNode;
    /** `narrow` shows the cards (the view must be a grid view). Default `wide`. */
    layoutMode?: ListTableLayoutMode;
    /** Give's "More view options" menu, right after the view options, in both layouts. */
    viewMenu?: ReactNode;
}

const getItemId = (item: ListTableItem) => String(item.id);

const NO_RECORDS: string[] = [];

type TitleProps = {
    field: Field<ListTableItem>;
    renderProps: ComponentProps<NonNullable<Field<ListTableItem>['render']>>;
};

/**
 * The ids of the new records, read by their title cells. They come through context, not through the field's
 * `render` function: DataViews draws the title field as a component, so a new function would remount it.
 */
const HighlightContext = createContext<string[]>([]);

/** The title of a record, marked while it is new: DataViews takes no class for a row or a card. */
function HighlightTitle({field, renderProps}: TitleProps) {
    const isNew = useContext(HighlightContext).includes(getItemId(renderProps.item));
    const title = field.render
        ? createElement(field.render, renderProps)
        : String(field.getValue?.({item: renderProps.item}) ?? '');

    return isNew ? <span className="givewp-list-table__new-record">{title}</span> : <>{title}</>;
}

function withHighlight(fields: Field<ListTableItem>[], titleField: string | undefined): Field<ListTableItem>[] {
    return fields.map((field) =>
        field.id !== titleField
            ? field
            : {...field, render: (renderProps) => <HighlightTitle field={field} renderProps={renderProps} />}
    );
}

/**
 * Says, next to the page control, that a page is loading. The old rows stay on screen, dimmed by DataViews,
 * until the new ones arrive.
 *
 * It shows only after a short wait (`isSlow`), so a fast page shows nothing. The words for screen readers
 * come later still (`announce`), so a fast page only announces its result count and the two do not talk over
 * each other. The visible text is hidden from them, so nothing is read twice.
 */
function ListTableLoading({isSlow, announce}: {isSlow: boolean; announce: boolean}) {
    return (
        <>
            {isSlow && (
                <span className="givewp-list-table__loading" aria-hidden="true">
                    <Spinner />
                    {__('Loading…', 'give')}
                </span>
            )}
            <span className="give-visually-hidden" role="status">
                {announce ? __('Loading…', 'give') : ''}
            </span>
        </>
    );
}

/** The stock footer markup, so the stock footer styles apply. */
function FooterBar({children}: {children: ReactNode}) {
    return (
        <div className="dataviews-footer givewp-list-table__footer">
            <HStack justify="end" spacing={2} className="dataviews-footer__content">
                {children}
            </HStack>
        </div>
    );
}

/**
 * Give's footer in place of the stock one, which cannot show an unknown total, the loading text, the page
 * control after a failed request, or "First page" and "Last page".
 *
 * @since 4.21.0 Use the stock footer markup, with the total always on show: the selection is counted in the stock bulk actions.
 */
function ListTableFooter({
    data,
    totalItems,
    totalPages,
    hasNextPage,
    isSlow,
    announce,
    hasError,
    view,
    onChangeView,
}: {
    data: ListTableItem[];
    /** `null` while the total is not known. */
    totalItems: number | null;
    totalPages: number | null;
    hasNextPage: boolean;
    isSlow: boolean;
    announce: boolean;
    hasError: boolean;
    view: View;
    onChangeView: (view: View) => void;
}) {
    // The total is not known yet: only the arrows, and no total. A page past the first with no rows
    // (after an error, or past the end) still offers Previous.
    if (totalItems === null || totalPages === null) {
        if (data.length === 0 && (view.page ?? 1) <= 1) {
            return null;
        }

        return (
            <FooterBar>
                {/* Takes the place of the total, so the page control stays at the end. */}
                <span className="dataviews-footer__item-count" />
                {/* With no rows, DataViews shows its own spinner in their place: a second one would repeat it. */}
                {!hasError && <ListTableLoading isSlow={isSlow && data.length > 0} announce={announce} />}
                <ArrowsPagination view={view} onChangeView={onChangeView} hasNextPage={hasNextPage} />
            </FooterBar>
        );
    }

    // After a failed request there are no rows, but the user can still go to another page.
    if (hasError) {
        return totalPages > 1 ? (
            <FooterBar>
                <ListTablePagination view={view} onChangeView={onChangeView} totalPages={totalPages} />
            </FooterBar>
        ) : null;
    }

    if (totalItems <= 0 || totalPages <= 0 || data.length === 0) {
        return null;
    }

    return (
        <FooterBar>
            <ListTableTotal rows={data.length} totalItems={totalItems} />
            <ListTableLoading isSlow={isSlow} announce={announce} />
            <ListTablePagination view={view} onChangeView={onChangeView} totalPages={totalPages} />
        </FooterBar>
    );
}

/**
 * The stock DataViews parts, with Give's search box and filter bar in place of the stock ones. They share one
 * toolbar row with the view options, with the search hint under it, and Give's footer closes the list.
 *
 * @since 4.21.0 Render the `viewMenu` slot after the view options, in both layouts.
 * @since 4.21.0 In the narrow layout, put the view options on their own row under the filters, with no layout switcher.
 * @since 4.21.0 Always render the `searchBox` and `filterBar` slots; no stock search or filter row.
 * @since 4.21.0 Put the search box, the filter bar and the view options in one row, with the search hint under it. The bulk actions and "Reset view" are the stock ones.
 * @since 4.21.0 Render the `searchBox` and `filterBar` slots in place of the stock search and filters.
 * @since 4.21.0
 */
function ListTableLayout({
    data,
    totalItems,
    totalPages,
    hasNextPage,
    isSlow,
    announce,
    hasError,
    searchBox,
    searchHint,
    filterBar,
    layoutMode,
    viewMenu,
    view,
    onChangeView,
}: {
    data: ListTableItem[];
    totalItems: number | null;
    totalPages: number | null;
    hasNextPage: boolean;
    isSlow: boolean;
    announce: boolean;
    hasError: boolean;
    view: View;
    onChangeView: (view: View) => void;
    searchBox?: ReactNode;
    searchHint?: ReactNode;
    filterBar?: ReactNode;
    layoutMode: ListTableLayoutMode;
    viewMenu?: ReactNode;
}) {
    const viewControls = (
        <HStack spacing={1} expanded={false} className="givewp-list-table__view-controls">
            <DataViews.ViewConfig />
            {viewMenu}
        </HStack>
    );
    const isNarrow = layoutMode === 'narrow';

    return (
        <>
            <div className="givewp-list-table__toolbar">
                <div
                    className={cx('givewp-list-table__toolbar-row', {
                        'givewp-list-table__toolbar-row--labeled': searchBox,
                    })}
                >
                    {searchBox && <div className="givewp-list-table__search">{searchBox}</div>}
                    {filterBar}
                    {!isNarrow && viewControls}
                </div>
                {searchHint}
            </div>
            {isNarrow && <div className="givewp-list-table__view-controls-row">{viewControls}</div>}
            <DataViews.Layout />
            <ListTableFooter
                data={data}
                totalItems={totalItems}
                totalPages={totalPages}
                hasNextPage={hasNextPage}
                isSlow={isSlow}
                announce={announce}
                hasError={hasError}
                view={view}
                onChangeView={onChangeView}
            />
        </>
    );
}

/**
 * Renders the stock DataViews table for an admin list screen. No data fetching and no
 * Give-specific behavior inside the DataViews area.
 *
 * @since 4.21.0 Accept a `null` total and `hasNextPage`: the footer then shows only the arrows. DataViews 22 draws the bulk actions, the card checkboxes, "Reset view" and the loading dim.
 * @since 4.21.0 Add the `viewMenu` slot.
 * @since 4.21.0 Add `layoutMode`: the cards at 782 px and below, the table above.
 * @since 4.21.0 Drop `search` and `searchLabel`; DataViews' own search is always off.
 * @since 4.21.0 Accept the `searchBox`, `searchHint` and `filterBar` slots.
 * @since 4.21.0
 */
export default function DataViewsListTable({
    view,
    onChangeView,
    fields,
    actions,
    data,
    paginationInfo: loadedPagination,
    hasNextPage = true,
    isLoading,
    hasError = false,
    selection,
    onChangeSelection: changeSelection,
    highlighted = NO_RECORDS,
    onHighlightEnd,
    empty,
    perPageSizes,
    isDefaultLayout = true,
    onResetLayout,
    searchBox,
    searchHint,
    filterBar,
    layoutMode = 'wide',
    viewMenu,
}: DataViewsListTableProps) {
    const rootRef = useRef<HTMLDivElement>(null);
    const isNarrow = layoutMode === 'narrow';
    const shownFields = useMemo(() => withHighlight(fields, view.titleField), [fields, view.titleField]);
    useNewRecordHighlight(rootRef, highlighted, isLoading, onHighlightEnd);

    // A failed request has no pages of its own. The page control keeps the last known ones, for the same
    // search and filters only: another list's pages must not show. Kept in state, adjusted while rendering,
    // so nothing is written during a render that React may discard.
    const filterKey = JSON.stringify([view.search, view.filters]);
    const [lastPagination, setLastPagination] = useState<{key: string; pagination: NonNullable<typeof loadedPagination>} | null>(null);
    if (
        !hasError &&
        loadedPagination &&
        loadedPagination.totalPages > 0 &&
        (lastPagination?.key !== filterKey ||
            lastPagination.pagination.totalPages !== loadedPagination.totalPages ||
            lastPagination.pagination.totalItems !== loadedPagination.totalItems)
    ) {
        setLastPagination({key: filterKey, pagination: loadedPagination});
    }
    const lastKnownPagination = lastPagination?.key === filterKey ? lastPagination.pagination : null;
    const knownPagination = hasError && lastKnownPagination ? lastKnownPagination : loadedPagination;
    // DataViews moves a page past its page count back by itself. It gets no page count: ours can be unknown or
    // an older one, and a page that has rows exists. `ListTablePage` corrects an empty page past the end.
    const paginationInfo = {totalItems: knownPagination?.totalItems ?? 0, totalPages: undefined as unknown as number};

    // While the next page loads, the rows on screen are about to be replaced: a selection made now would be
    // thrown away, and DataViews counts it against the new rows. So selection waits for the new rows.
    const onChangeSelection = useCallback(
        (ids: string[]) => {
            if (!isLoading) {
                changeSelection(ids);
            }
        },
        [isLoading, changeSelection]
    );

    // The stock "Reset view" only calls `onReset`, and a reset that changes only the density keeps the same
    // request, so nothing else would tell screen reader users it happened.
    const resetAndAnnounce = useCallback(() => {
        onResetLayout?.();
        speak(__('The table view is back to its defaults.', 'give'), 'polite');
    }, [onResetLayout]);

    // A fast page shows nothing; a slow one gets the visible text after 300 ms, and the words for
    // screen readers after 1 s.
    const isSlow = useDelayedFlag(isLoading, 300);
    const announce = useDelayedFlag(isLoading, 1000);

    // After a new page arrives, bring the top of the table into view if the user had scrolled past it (for
    // example after "Next" at the bottom of a long page). If the rows the user was on are gone and nothing
    // has the focus, the list takes it, so the keyboard does not start over from the top of the page.
    const page = view.page ?? 1;
    const pageChanged = useRef(false);
    const lastPage = useRef(page);
    useEffect(() => {
        if (lastPage.current !== page) {
            lastPage.current = page;
            pageChanged.current = true;
        }
    }, [page]);
    useEffect(() => {
        const root = rootRef.current;
        if (isLoading || !pageChanged.current || !root) {
            return;
        }

        pageChanged.current = false;

        if (root.getBoundingClientRect().top < 0) {
            root.scrollIntoView({block: 'start'});
        }

        if (document.activeElement === document.body) {
            root.focus({preventScroll: true});
        }
    }, [isLoading, data]);

    return (
        <div
            ref={rootRef}
            tabIndex={-1}
            className={cx('givewp-list-table', {'givewp-list-table--narrow': isNarrow})}
        >
            <HighlightContext.Provider value={highlighted}>
                <DataViews<ListTableItem>
                    view={view}
                    onChangeView={onChangeView}
                    fields={shownFields}
                    actions={actions}
                    data={data}
                    getItemId={getItemId}
                    paginationInfo={paginationInfo}
                    isLoading={isLoading}
                    selection={selection}
                    onChangeSelection={onChangeSelection}
                    empty={empty}
                    config={{perPageSizes}}
                    search={false}
                    // `false` shows "Reset view" disabled, a function enables it.
                    onReset={onResetLayout && (isDefaultLayout ? false : resetAndAnnounce)}
                    // One layout at a time, so DataViews offers no layout switcher: the window width picks it.
                    defaultLayouts={isNarrow ? {grid: {}} : {table: {}}}
                >
                    <ListTableLayout
                        data={data}
                        totalItems={knownPagination ? knownPagination.totalItems : null}
                        totalPages={knownPagination ? knownPagination.totalPages : null}
                        hasNextPage={hasNextPage}
                        isSlow={isSlow}
                        announce={announce}
                        hasError={hasError}
                        view={view}
                        onChangeView={onChangeView}
                        searchBox={searchBox}
                        searchHint={searchHint}
                        filterBar={filterBar}
                        layoutMode={layoutMode}
                        viewMenu={viewMenu}
                    />
                </DataViews>
            </HighlightContext.Provider>
        </div>
    );
}
