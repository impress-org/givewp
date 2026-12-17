import {readFileSync} from 'fs';
import {act} from 'react';
import {createRoot, type Root} from 'react-dom/client';
import {speak} from '@wordpress/a11y';
import type {Field, View} from '@wordpress/dataviews';
import type {ListTableItem} from '../ListTablePage/types';
import DataViewsListTable from './index';

(globalThis as {IS_REACT_ACT_ENVIRONMENT?: boolean}).IS_REACT_ACT_ENVIRONMENT = true;

jest.mock('./styles.scss', () => ({}));
jest.mock('@wordpress/a11y', () => ({speak: jest.fn()}));
const fields: Field<ListTableItem>[] = [{id: 'name', label: 'Name', getValue: ({item}) => String(item.name ?? '')}];
const items = Array.from({length: 30}, (_, index) => ({id: index + 1, name: `Row ${index + 1}`}));
const view = (page: number): View => ({type: 'table', page, perPage: 30, fields: ['name']});

let container: HTMLDivElement;
let root: Root;

const render = (props: {page: number; rows: ListTableItem[]; totalItems: number | null; hasNextPage?: boolean; layout?: object; isLoading?: boolean; hasError?: boolean; viewExtras?: object; search?: string}) =>
    act(async () => {
        root.render(
            <DataViewsListTable
                view={{...view(props.page), search: props.search, ...props.viewExtras}}
                onChangeView={() => undefined}
                fields={fields}
                actions={[]}
                data={props.rows}
                paginationInfo={
                    props.totalItems === null
                        ? null
                        : {totalItems: props.totalItems, totalPages: Math.ceil(props.totalItems / 30)}
                }
                hasNextPage={props.hasNextPage}
                isLoading={props.isLoading ?? false}
                hasError={props.hasError}
                selection={[]}
                onChangeSelection={() => undefined}
                empty={null}
                perPageSizes={[30]}
                search={false}
                {...props.layout}
            />
        );
    });

beforeEach(() => {
    // jsdom has no ResizeObserver, which the View options popover uses.
    (globalThis as {ResizeObserver?: unknown}).ResizeObserver = class {
        observe() {}
        unobserve() {}
        disconnect() {}
    };
    container = document.createElement('div');
    document.body.appendChild(container);
    root = createRoot(container);
});

afterEach(() => {
    act(() => root.unmount());
    container.remove();
    delete (globalThis as {ResizeObserver?: unknown}).ResizeObserver;
});

describe('DataViewsListTable total', () => {
    it('shows the rows on the page out of every row that matches, in the stock words', async () => {
        await render({page: 1, rows: items, totalItems: 462});

        expect(container.querySelector('.givewp-list-table__footer .dataviews-footer__item-count')?.textContent).toBe('30 of 462 items');
    });

    it('counts only the rows on the last page', async () => {
        await render({page: 3, rows: items.slice(0, 12), totalItems: 72});

        expect(container.querySelector('.givewp-list-table__footer .dataviews-footer__item-count')?.textContent).toBe('12 of 72 items');
    });

    it('shows only the rows when they are all the rows that match', async () => {
        await render({page: 1, rows: items.slice(0, 12), totalItems: 12});

        expect(container.querySelector('.givewp-list-table__footer .dataviews-footer__item-count')?.textContent).toBe('12 items');
    });

    it('writes the numbers in the browser language', async () => {
        await render({page: 1, rows: items, totalItems: 1200});
        expect(container.querySelector('.givewp-list-table__footer .dataviews-footer__item-count')?.textContent).toBe('30 of 1,200 items');

        jest.spyOn(window.navigator, 'language', 'get').mockReturnValue('de-DE');
        await render({page: 1, rows: items, totalItems: 1200});
        expect(container.querySelector('.givewp-list-table__footer .dataviews-footer__item-count')?.textContent).toBe('30 of 1.200 items');

        await render({page: 1, rows: items.slice(0, 1), totalItems: 1});
        expect(container.querySelector('.givewp-list-table__footer .dataviews-footer__item-count')?.textContent).toBe('1 item');

        jest.restoreAllMocks();
    });

    it('keeps the strings of core, so the existing translations still match', () => {
        const source = readFileSync('src/Views/Components/ListTable/DataViewsListTable/ListTableTotal.tsx', 'utf8');
        const stock = readFileSync('node_modules/@wordpress/dataviews/src/utils/get-footer-message.ts', 'utf8');

        ["'%1$s of %2$s item', '%1$s of %2$s items'", "'%s item', '%s items'"].forEach((strings) => {
            expect(source).toContain(`_n(${strings}, `);
            expect(stock.replace(/\s+/g, ' ')).toContain(`_n( ${strings}, `);
        });
    });

    it('shows nothing when no row matches', async () => {
        await render({page: 1, rows: [], totalItems: 0});

        expect(container.querySelector('.givewp-list-table__footer .dataviews-footer__item-count')).toBeNull();
    });
});

describe('DataViewsListTable page loading', () => {
    beforeEach(() => jest.useFakeTimers());
    afterEach(() => jest.useRealTimers());

    const visibleLoading = () => container.querySelector('.givewp-list-table__footer .givewp-list-table__loading');
    const statusText = () => container.querySelector('.give-visually-hidden[role="status"]')?.textContent;

    it('shows nothing for a fast page', async () => {
        await render({page: 2, rows: items, totalItems: 462, isLoading: true});
        await act(() => jest.advanceTimersByTime(299));

        expect(visibleLoading()).toBeNull();
        expect(statusText()).toBe('');

        await render({page: 2, rows: items, totalItems: 462, isLoading: false});
        await act(() => jest.advanceTimersByTime(2000));

        expect(visibleLoading()).toBeNull();
        expect(statusText()).toBe('');
    });

    it('shows the footer text after 300 ms, hidden from screen readers', async () => {
        await render({page: 2, rows: items, totalItems: 462, isLoading: true});
        await act(() => jest.advanceTimersByTime(300));

        expect(visibleLoading()?.textContent).toBe('Loading…');
        expect(visibleLoading()?.getAttribute('aria-hidden')).toBe('true');
        expect(container.querySelector('.givewp-list-table__progress')).toBeNull();
        expect(statusText()).toBe('');
    });

    // A list opened on page 2 or later has no rows and no total yet, and DataViews shows its own spinner
    // where the rows will be.
    it('leaves the one visible spinner to DataViews while there are no rows, and still announces', async () => {
        await render({page: 2, rows: [], totalItems: null, isLoading: true});
        await act(() => jest.advanceTimersByTime(1000));

        expect(visibleLoading()).toBeNull();
        expect(statusText()).toBe('Loading…');
        expect(container.querySelector('.givewp-list-table__footer')).not.toBeNull();
    });

    it('gives screen readers the words after 1 s, and removes everything when the page arrives', async () => {
        await render({page: 2, rows: items, totalItems: 462, isLoading: true});
        await act(() => jest.advanceTimersByTime(1000));

        expect(statusText()).toBe('Loading…');

        await render({page: 2, rows: items, totalItems: 462, isLoading: false});

        expect(visibleLoading()).toBeNull();
        expect(statusText()).toBe('');
    });

    it('keeps the old rows on screen while the next page loads, marked busy', async () => {
        await render({page: 1, rows: items, totalItems: 462});
        await render({page: 2, rows: items, totalItems: 462, isLoading: true});

        expect(container.querySelector('.dataviews-view-table')?.getAttribute('aria-busy')).toBe('true');
        expect(container.querySelectorAll('tbody tr').length).toBe(30);
    });
});

describe('DataViewsListTable selection while a page loads', () => {
    const rowCheckbox = () => container.querySelector<HTMLInputElement>('tbody input[type="checkbox"]');
    const actions = [{id: 'x', label: 'X', supportsBulk: true, callback: () => undefined}];

    const renderWithSelection = (isLoading: boolean, onChangeSelection: (ids: string[]) => void) =>
        act(async () => {
            root.render(
                <DataViewsListTable
                    view={view(1)}
                    onChangeView={() => undefined}
                    fields={fields}
                    actions={actions}
                    data={items}
                    paginationInfo={{totalItems: 462, totalPages: 16}}
                    isLoading={isLoading}
                    selection={[]}
                    onChangeSelection={onChangeSelection}
                    empty={null}
                    perPageSizes={[30]}
                />
            );
        });

    it('passes a selection change on while the rows are not loading', async () => {
        const onChange = jest.fn();
        await renderWithSelection(false, onChange);
        await act(() => rowCheckbox()?.click());

        expect(onChange).toHaveBeenCalled();
    });

    it('ignores a selection change while the next page loads', async () => {
        const onChange = jest.fn();
        await renderWithSelection(false, onChange);
        await renderWithSelection(true, onChange);
        expect(rowCheckbox()).not.toBeNull();
        await act(() => rowCheckbox()?.click());

        expect(onChange).not.toHaveBeenCalled();
    });
});

describe('DataViewsListTable after a failed request', () => {
    it('keeps the page control, with the last known pages, so the user can go back', async () => {
        await render({page: 3, rows: items, totalItems: 462});
        await render({page: 3, rows: [], totalItems: 0, hasError: true});

        expect(container.querySelector('.dataviews-pagination')).not.toBeNull();
        expect(container.textContent).toContain('of 16');
        expect(container.querySelector('.givewp-list-table__footer .dataviews-footer__item-count')).toBeNull();
    });

    it('shows no page control when the first request fails', async () => {
        await render({page: 1, rows: [], totalItems: 0, hasError: true});

        expect(container.querySelector('.dataviews-pagination')).toBeNull();
    });
});

describe('DataViewsListTable after a failed request for other filters', () => {
    it('does not show the pages of the previous search', async () => {
        await render({page: 3, rows: items, totalItems: 462, search: 'smith'});
        await render({page: 1, rows: [], totalItems: null, hasError: true, search: 'jones'});

        expect(container.textContent).not.toContain('of 16');
    });
});

describe('DataViewsListTable page control switch', () => {
    const pageInput = () => container.querySelector('.givewp-list-table__page-input');

    it('uses the stock control at 100 pages and the number box at 101', async () => {
        await render({page: 1, rows: items, totalItems: 3000});

        expect(pageInput()).toBeNull();
        expect(container.querySelector('.dataviews-pagination')).not.toBeNull();

        await render({page: 1, rows: items, totalItems: 3030});

        expect(pageInput()).not.toBeNull();
    });

    it('shows no page control when infinite scroll is on, as the stock one', async () => {
        await render({page: 1, rows: items, totalItems: 3030, viewExtras: {infiniteScrollEnabled: true}});

        expect(pageInput()).toBeNull();
    });
});

describe('DataViewsListTable view controls', () => {
    const openViewOptions = async () => {
        await act(async () => container.querySelector<HTMLElement>('button[aria-label="View options"]')?.click());
        await act(async () => new Promise((resolve) => setTimeout(resolve, 50)));
    };
    const resetButton = () => document.querySelector<HTMLButtonElement>('.dataviews-view-config__reset-button');

    it('orders the view options, then the more options menu', async () => {
        await render({page: 1, rows: items, totalItems: 30, layout: {viewMenu: <button aria-label="More view options" />}});

        const labels = Array.from(container.querySelectorAll('.givewp-list-table__view-controls button')).map(
            (button) => button.getAttribute('aria-label') ?? button.textContent
        );

        expect(labels).toEqual(['View options', 'More view options']);
    });

    it('resets the layout with the stock "Reset view" when it is not the default', async () => {
        const onResetLayout = jest.fn();
        await render({page: 1, rows: items, totalItems: 30, layout: {isDefaultLayout: false, onResetLayout}});
        await openViewOptions();
        await act(async () => resetButton()?.click());

        expect(onResetLayout).toHaveBeenCalledTimes(1);
        expect(speak).toHaveBeenCalledWith('The table view is back to its defaults.', 'polite');
    });

    it('disables the stock "Reset view" while the layout is the default', async () => {
        const onResetLayout = jest.fn();
        await render({page: 1, rows: items, totalItems: 30, layout: {isDefaultLayout: true, onResetLayout}});
        await openViewOptions();
        await act(async () => resetButton()?.click());

        expect(resetButton()?.getAttribute('aria-disabled')).toBe('true');
        expect(onResetLayout).not.toHaveBeenCalled();
    });

    it('has no "Reset view" without a way to reset', async () => {
        await render({page: 1, rows: items, totalItems: 30});
        await openViewOptions();

        expect(resetButton()).toBeNull();
    });
});

describe('DataViewsListTable column widths', () => {
    // When this fails after a DataViews bump, the column classes changed. Rename the selectors of our width
    // rules in `dataviewsPolyfill/_polyfill.scss` and update this test. See "Column widths" in
    // docs/architecture/list-tables.md.
    it('keeps the column classes that our width rules use', async () => {
        await render({
            page: 1,
            rows: items,
            totalItems: 30,
            viewExtras: {titleField: 'name', fields: []},
            layout: {actions: [{id: 'delete', label: 'Delete', supportsBulk: true, callback: () => undefined}]},
        });

        expect(container.querySelector('colgroup col.dataviews-view-table__col-first-data')).not.toBeNull();
        expect(container.querySelector('colgroup col.dataviews-view-table__col-checkbox')).not.toBeNull();
    });
});

describe('DataViewsListTable while the total is not known', () => {
    const arrows = () => [...container.querySelectorAll<HTMLButtonElement>('.givewp-list-table__footer button')];
    const arrow = (label: string) => arrows().find((button) => button.getAttribute('aria-label') === label)!;

    it('shows only the previous and next arrows, with no page box, no "of N" and no total', async () => {
        await render({page: 1, rows: items, totalItems: null});

        expect(arrows().map((button) => button.getAttribute('aria-label'))).toEqual(['First page', 'Previous page', 'Next page']);
        expect(container.querySelector('.givewp-list-table__page-input, select')).toBeNull();
        expect(container.querySelector('.givewp-list-table__footer')?.textContent).not.toContain(' of ');
        expect(container.querySelector('.givewp-list-table__footer .dataviews-footer__item-count')?.textContent).toBe('');
    });

    it('turns Previous off on page 1 and on above it', async () => {
        await render({page: 1, rows: items, totalItems: null});

        expect(arrow('Previous page').getAttribute('aria-disabled')).toBe('true');

        await render({page: 4, rows: items, totalItems: null});

        expect(arrow('Previous page').getAttribute('aria-disabled')).toBe('false');
    });

    it('follows hasNextPage for Next, and treats it as on by default', async () => {
        await render({page: 1, rows: items, totalItems: null});

        expect(arrow('Next page').getAttribute('aria-disabled')).toBe('false');

        await render({page: 1, rows: items, totalItems: null, hasNextPage: false});

        expect(arrow('Next page').getAttribute('aria-disabled')).toBe('true');
    });

    it('goes to the next and previous page', async () => {
        const onChangeView = jest.fn();
        await act(async () => {
            root.render(
                <DataViewsListTable
                    view={view(2)}
                    onChangeView={onChangeView}
                    fields={fields}
                    actions={[]}
                    data={items}
                    paginationInfo={null}
                    isLoading={false}
                    selection={[]}
                    onChangeSelection={() => undefined}
                    empty={null}
                    perPageSizes={[30]}
                />
            );
        });

        await act(() => arrow('Next page').click());
        await act(() => arrow('Previous page').click());

        expect(onChangeView.mock.calls.map(([next]) => next.page)).toEqual([3, 1]);
    });

    it('shows no footer for an empty first page, and Previous for an empty page past it', async () => {
        await render({page: 1, rows: [], totalItems: null});

        expect(container.querySelector('.givewp-list-table__footer')).toBeNull();

        await render({page: 5, rows: [], totalItems: null});

        expect(arrow('Previous page').getAttribute('aria-disabled')).toBe('false');
    });

    it('shows the normal control and the total when the count arrives', async () => {
        await render({page: 1, rows: items, totalItems: null});
        await render({page: 1, rows: items, totalItems: 462});

        expect(container.querySelector('.givewp-list-table__footer .dataviews-footer__item-count')?.textContent).toBe('30 of 462 items');
        expect(container.querySelector('.dataviews-pagination')?.textContent).toContain('of 16');
    });

    it('keeps the loading text working', async () => {
        jest.useFakeTimers();
        await render({page: 2, rows: items, totalItems: null, isLoading: true});
        await act(() => jest.advanceTimersByTime(300));

        expect(container.querySelector('.givewp-list-table__footer .givewp-list-table__loading')).not.toBeNull();
        jest.useRealTimers();
    });

    it('leaves the page alone when it is past an older total: the rows on screen exist', async () => {
        const onChangeView = jest.fn();
        await render({page: 5, rows: items, totalItems: 60, layout: {onChangeView}});

        expect(onChangeView).not.toHaveBeenCalled();
    });

    it('keeps Previous after a failed request on a later page', async () => {
        await render({page: 3, rows: [], totalItems: null, hasError: true});

        expect(arrow('Previous page').getAttribute('aria-disabled')).toBe('false');
    });
});

// As on the old list: the copy a duplicate makes fades in and, when it is the only one, scrolls into view.
describe('DataViewsListTable new records', () => {
    const scrollIntoView = jest.fn();
    const onHighlightEnd = jest.fn();
    const marked = () => [...container.querySelectorAll('.givewp-list-table__new-record')].map((el) => el.textContent);
    const renderHighlighted = (highlighted: string[]) =>
        render({
            page: 1,
            rows: items,
            totalItems: 30,
            viewExtras: {titleField: 'name', fields: []},
            layout: {highlighted, onHighlightEnd},
        });

    beforeEach(() => {
        jest.useFakeTimers();
        scrollIntoView.mockClear();
        onHighlightEnd.mockClear();
        Element.prototype.scrollIntoView = scrollIntoView;
    });

    afterEach(() => {
        jest.useRealTimers();
        delete (Element.prototype as {scrollIntoView?: unknown}).scrollIntoView;
    });

    it('marks the new record, scrolls to it, then ends the highlight', async () => {
        await renderHighlighted(['3']);

        expect(marked()).toEqual(['Row 3']);

        act(() => {
            jest.advanceTimersByTime(100);
        });

        expect(scrollIntoView).toHaveBeenCalledWith({behavior: 'smooth', block: 'center'});

        act(() => {
            jest.advanceTimersByTime(500);
        });

        expect(onHighlightEnd).toHaveBeenCalledTimes(1);
    });

    it('marks nothing when there is no new record', async () => {
        await renderHighlighted([]);
        act(() => {
            jest.advanceTimersByTime(1000);
        });

        expect(marked()).toEqual([]);
        expect(scrollIntoView).not.toHaveBeenCalled();
        expect(onHighlightEnd).not.toHaveBeenCalled();
    });
});
