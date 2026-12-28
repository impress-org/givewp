/**
 * @since 4.21.1.1
 */
type AsyncDataWindow = Window & {
    GiveDonationFormsAsyncData?: {
        ajaxUrl: string;
        ajaxNonce: string;
        scriptDebug: boolean;
        throttlingEnabled: boolean;
    };
};

const asyncDataWindow = window as unknown as AsyncDataWindow;

const flushPromises = () => new Promise((resolve) => setTimeout(resolve, 0));

const setPage = (markup: string) => {
    document.body.replaceChildren(document.createRange().createContextualFragment(markup));
};

const successResponse = {
    success: true,
    data: {
        amountRaised: '&#36;1,250.00',
        percentComplete: 50,
        donationsCount: 7,
        revenue: '$1,250.00',
    },
};

const placeholder = '<span class="give-skeleton js-give-async-data"></span>';

const formGridItem = (cardId: string) => `
    <div class="give-grid__item">
        <a id="${cardId}" class="give-card">
            <div class="give-progress-bar"><span></span></div>
            <div class="form-grid-raised">
                <div><span>${placeholder}</span></div>
                <div><span>${placeholder}</span></div>
            </div>
        </a>
    </div>
`;

const legacyListRow = (rowId: string) => `
    <table><tbody>
        <tr id="${rowId}" class="type-give_forms">
            <td class="column-goal">
                <div class="give-goal-text"><span>${placeholder}</span></div>
                <div class="give-admin-progress-bar"><span></span></div>
                <div class="give-admin-goal-achieved" aria-hidden="true"></div>
            </td>
            <td class="column-donations"><a>${placeholder}</a></td>
            <td class="column-earnings"><a>${placeholder}</a></td>
        </tr>
    </tbody></table>
`;

const listTableRow = (formId: string) => `
    <table><tbody>
        <tr>
            <td><input type="checkbox" class="giveListTableSelect" data-id="${formId}" /></td>
            <td><div id="giveDonationFormsProgressBar-${formId}"><span>${placeholder}</span></div></td>
            <td><div class="goalProgress"><span></span></div></td>
            <td><span class="column-donations-count-value">${placeholder}</span></td>
            <td><span class="column-earnings-value">${placeholder}</span></td>
        </tr>
    </tbody></table>
`;

const loadScript = () => {
    jest.isolateModules(() => {
        require('./loadAsyncData.js');
    });
    document.dispatchEvent(new Event('DOMContentLoaded'));
};

describe('loadAsyncData', () => {
    let fetchMock: jest.Mock;

    beforeEach(() => {
        asyncDataWindow.GiveDonationFormsAsyncData = {
            ajaxUrl: 'https://example.test/wp-admin/admin-ajax.php',
            ajaxNonce: 'abc123',
            scriptDebug: false,
            throttlingEnabled: false,
        };

        // jsdom has no layout, so every element is reported as visible.
        jest.spyOn(Element.prototype, 'getBoundingClientRect').mockReturnValue({top: 10, bottom: 20} as DOMRect);

        fetchMock = jest.fn(() => Promise.resolve({json: () => Promise.resolve(successResponse)}));
        window.fetch = fetchMock;
        global.fetch = fetchMock;
    });

    afterEach(() => {
        jest.restoreAllMocks();
        document.body.replaceChildren();
        delete asyncDataWindow.GiveDonationFormsAsyncData;
    });

    it('requests the data of a form grid card with the form ID, and writes the totals', async () => {
        setPage(formGridItem('give-card-12'));

        loadScript();
        await flushPromises();

        expect(fetchMock).toHaveBeenCalledTimes(1);

        const url = new URL(fetchMock.mock.calls[0][0]);
        expect(url.origin + url.pathname).toBe('https://example.test/wp-admin/admin-ajax.php');
        expect(Array.from(url.searchParams.keys())).toEqual(['action', 'formId', 'nonce']);
        expect(url.searchParams.get('action')).toBe('givewp_get_form_async_data_for_list_view');
        expect(url.searchParams.get('formId')).toBe('12');
        expect(url.searchParams.get('nonce')).toBe('abc123');

        const [raised, donations] = document.querySelectorAll('.form-grid-raised > div > span');
        expect(raised.textContent).toBe('$1,250.00');
        expect(donations.textContent).toBe('7');
        expect((document.querySelector('.give-progress-bar span') as HTMLElement).style.width).toBe('50%');
    });

    it('sends the form ID as one encoded value of the request', async () => {
        setPage(formGridItem('give-card-12&a#b'));

        loadScript();
        await flushPromises();

        expect(fetchMock).toHaveBeenCalledTimes(1);

        const url = new URL(fetchMock.mock.calls[0][0]);
        expect(Array.from(url.searchParams.keys())).toEqual(['action', 'formId', 'nonce']);
        expect(url.searchParams.get('action')).toBe('givewp_get_form_async_data_for_list_view');
        expect(url.searchParams.get('formId')).toBe('12&a#b');
        expect(url.searchParams.get('nonce')).toBe('abc123');
    });

    it('requests the data of a row of the legacy forms list with the form ID, and writes the totals', async () => {
        setPage(legacyListRow('post-34'));

        loadScript();
        await flushPromises();

        expect(fetchMock).toHaveBeenCalledTimes(1);
        expect(new URL(fetchMock.mock.calls[0][0]).searchParams.get('formId')).toBe('34');
        expect(document.querySelector('.give-goal-text > span').textContent).toBe('$1,250.00');
        expect(document.querySelector('.column-donations > a').textContent).toBe('7');
        expect(document.querySelector('.column-earnings > a').textContent).toBe('$1,250.00');
    });

    it('requests the data of a row of the forms list with the form ID, and writes the totals', async () => {
        setPage(listTableRow('56'));

        loadScript();
        await flushPromises();

        expect(fetchMock).toHaveBeenCalledTimes(1);
        expect(new URL(fetchMock.mock.calls[0][0]).searchParams.get('formId')).toBe('56');
        expect(document.querySelector('.column-donations-count-value').textContent).toBe('7');
        expect(document.querySelector('.column-earnings-value').textContent).toBe('$1,250.00');
    });
});
