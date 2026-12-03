import {act} from 'react';
import {createRoot, type Root} from 'react-dom/client';
import type {View} from '@wordpress/dataviews';
import ListTablePagination, {ArrowsPagination} from './ListTablePagination';

(globalThis as {IS_REACT_ACT_ENVIRONMENT?: boolean}).IS_REACT_ACT_ENVIRONMENT = true;

let container: HTMLDivElement;
let root: Root;
const onChangeView = jest.fn();
const view = (page = 1): View => ({type: 'table', page, perPage: 30});

const input = () => container.querySelector<HTMLInputElement>('.givewp-list-table__page-input')!;
const buttons = () => [...container.querySelectorAll<HTMLButtonElement>('button')];

const type = (value: string) =>
    act(() => {
        const setValue = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!;
        setValue.call(input(), value);
        input().dispatchEvent(new Event('input', {bubbles: true}));
    });
const enter = () =>
    act(() => {
        input().dispatchEvent(new KeyboardEvent('keydown', {key: 'Enter', bubbles: true}));
    });

const blur = () =>
    act(() => {
        input().dispatchEvent(new FocusEvent('focusout', {bubbles: true}));
    });

const render = (totalPages: number, page = 1) =>
    act(() =>
        root.render(<ListTablePagination view={view(page)} onChangeView={onChangeView} totalPages={totalPages} />)
    );

beforeEach(() => {
    onChangeView.mockClear();
    container = document.createElement('div');
    document.body.appendChild(container);
    root = createRoot(container);
});

afterEach(async () => {
    await act(() => root.unmount());
    container.remove();
});

const button = (label: string) => container.querySelector<HTMLButtonElement>(`button[aria-label="${label}"]`)!;
const labels = () => buttons().map((element) => element.getAttribute('aria-label'));

describe('ListTablePagination above 100 pages', () => {
    it('builds no option per page, however many pages there are', async () => {
        await render(33334);

        expect(container.querySelectorAll('option, select')).toHaveLength(0);
        expect(input().max).toBe('33334');
        expect(input().value).toBe('1');
        expect(container.textContent).toContain('of 33,334');
    });

    it('writes the page count in the browser language, and keeps the input in plain digits', async () => {
        jest.spyOn(window.navigator, 'language', 'get').mockReturnValue('de-DE');
        await render(33334);

        expect(container.textContent).toContain('of 33.334');
        expect(input().max).toBe('33334');

        jest.restoreAllMocks();
    });

    it('goes to the typed page when Enter is pressed, and not on each key', async () => {
        await render(33334);
        await type('2');
        await type('250');

        expect(onChangeView).not.toHaveBeenCalled();

        await enter();

        expect(onChangeView).toHaveBeenCalledTimes(1);
        expect(onChangeView).toHaveBeenCalledWith({type: 'table', page: 250, perPage: 30});
    });

    it('keeps the typed page between the first and the last page', async () => {
        await render(500);
        await type('99999');
        await enter();

        expect(onChangeView).toHaveBeenLastCalledWith(expect.objectContaining({page: 500}));

        await render(500, 500);
        await type('0');
        await enter();

        expect(onChangeView).toHaveBeenLastCalledWith(expect.objectContaining({page: 1}));
    });

    it('puts the current page back when the box is empty or not a number', async () => {
        await render(500, 7);
        await type('');
        await enter();

        expect(onChangeView).not.toHaveBeenCalled();
        expect(input().value).toBe('7');
    });

    it('does not reload the page that is already shown', async () => {
        await render(500, 7);
        await type('7');
        await enter();

        expect(onChangeView).not.toHaveBeenCalled();
    });

    it('moves one page with the buttons and disables them at the ends', async () => {
        await render(500, 1);

        expect(button('Previous page').getAttribute('aria-disabled')).toBe('true');
        expect(button('Next page').getAttribute('aria-disabled')).toBe('false');

        await act(() => button('Previous page').click());

        expect(onChangeView).not.toHaveBeenCalled();

        await act(() => button('Next page').click());

        expect(onChangeView).toHaveBeenCalledWith(expect.objectContaining({page: 2}));

        await render(500, 500);

        expect(button('Next page').getAttribute('aria-disabled')).toBe('true');
    });

    it('goes to the typed page when the box loses focus', async () => {
        await render(500);
        await type('42');

        expect(onChangeView).not.toHaveBeenCalled();

        await blur();

        expect(onChangeView).toHaveBeenCalledTimes(1);
        expect(onChangeView).toHaveBeenCalledWith(expect.objectContaining({page: 42}));
    });

    it('follows a page change that comes from outside', async () => {
        await render(500, 1);
        await render(500, 40);

        expect(input().value).toBe('40');
    });
});

describe('first and last page', () => {
    it.each([5, 500])('offers all four buttons, in order, with %d pages', async (totalPages) => {
        await render(totalPages, 3);

        expect(labels()).toEqual(['First page', 'Previous page', 'Next page', 'Last page']);

        await act(() => button('First page').click());

        expect(onChangeView).toHaveBeenLastCalledWith(expect.objectContaining({page: 1}));

        await act(() => button('Last page').click());

        expect(onChangeView).toHaveBeenLastCalledWith(expect.objectContaining({page: totalPages}));
    });

    it('does nothing at the ends', async () => {
        await render(5, 1);
        await act(() => button('First page').click());
        expect(button('First page').getAttribute('aria-disabled')).toBe('true');

        await render(5, 5);
        await act(() => button('Last page').click());
        expect(button('Last page').getAttribute('aria-disabled')).toBe('true');

        expect(onChangeView).not.toHaveBeenCalled();
    });

    it('has only the first page button while the total is not known', async () => {
        await act(() =>
            root.render(<ArrowsPagination view={view(3)} onChangeView={onChangeView} hasNextPage={true} />)
        );

        expect(labels()).toEqual(['First page', 'Previous page', 'Next page']);
    });
});

describe('ListTablePagination up to 100 pages', () => {
    it('picks the page from a select', async () => {
        await render(5, 2);
        const select = container.querySelector('select')!;

        expect(select.options).toHaveLength(5);
        expect(select.value).toBe('2');

        await act(() => {
            select.value = '4';
            select.dispatchEvent(new Event('change', {bubbles: true}));
        });

        expect(onChangeView).toHaveBeenCalledWith(expect.objectContaining({page: 4}));
    });

    it('shows nothing for a single page', async () => {
        await render(1);

        expect(container.innerHTML).toBe('');
    });
});
