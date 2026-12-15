import {act} from 'react';
import {createRoot} from 'react-dom/client';
import type {ListTableRowAction} from '@givewp/components/ListTable/ListTablePage/types';

(globalThis as {IS_REACT_ACT_ENVIRONMENT?: boolean}).IS_REACT_ACT_ENVIRONMENT = true;

(window as unknown as {GiveDonationForms: object}).GiveDonationForms = {authors: []};

jest.mock('@givewp/components', () => ({ListTableApi: class {}}));

// eslint-disable-next-line @typescript-eslint/no-var-requires
const source = require('./DonationFormsRowActions');

const trashView = {status: 'trash'};
const data = {trash: true} as never;
let actions: ListTableRowAction[];

beforeAll(async () => {
    const Probe = () => {
        actions = source.useDonationFormsRowActions();

        return null;
    };
    const root = createRoot(document.createElement('div'));
    await act(() => root.render(<Probe />));
    act(() => root.unmount());
});

const action = (id: string) => actions.find((candidate) => candidate.id === id)!;

// What the old list could do with several forms, or with a trashed one, still works.
describe('Donation Forms actions', () => {
    it('restores a selection of trashed forms', () => {
        expect(action('restore').supportsBulk).toBe(true);
    });

    it('edits the author or status of trashed forms too', () => {
        const {isVisible} = action('edit-author-status');

        expect(isVisible?.(data, trashView as never) ?? true).toBe(true);
    });

    it('deletes a trashed default form permanently, and protects a live one', () => {
        const {isEligible} = action('delete');

        expect(isEligible!({id: 1, isDefaultCampaignForm: true, status_raw: 'trash'})).toBe(true);
        expect(isEligible!({id: 1, isDefaultCampaignForm: true, status_raw: 'publish'})).toBe(false);
        expect(isEligible!({id: 2, isDefaultCampaignForm: false, status_raw: 'publish'})).toBe(true);
    });

    it('points out the copy after duplicating', () => {
        expect(action('duplicate').highlightsResult).toBe(true);
    });
});
