import {act} from 'react';
import {createRoot} from 'react-dom/client';
import StatusBadge from './index';

(globalThis as {IS_REACT_ACT_ENVIRONMENT?: boolean}).IS_REACT_ACT_ENVIRONMENT = true;

describe('campaign status badge', () => {
    const render = async (status: string) => {
        const container = document.createElement('div');
        const root = createRoot(container);
        await act(() => root.render(<StatusBadge status={status} />));

        return {container, root};
    };

    it.each([
        ['active', 'Active'],
        ['archived', 'Archived'],
    ])('names the %s status', async (status, label) => {
        const {container, root} = await render(status);

        expect(container.textContent).toBe(label);
        await act(() => root.unmount());
    });

    // The page header keeps its own pill: a change to the list table cell styles must not reach it.
    it('does not borrow the list table cell styles', async () => {
        const {container, root} = await render('active');

        expect(container.querySelector('.interweave, .statusBadge')).toBeNull();
        await act(() => root.unmount());
    });
});
