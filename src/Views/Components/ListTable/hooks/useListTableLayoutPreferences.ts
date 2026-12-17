import {useCallback, useEffect, useLayoutEffect, useRef, useState} from 'react';
import {useDispatch} from '@wordpress/data';
import '../../AdminDetailsPage/store';
import {clearLayout, readStoredLayout, saveLayout} from '../state/layoutApi';
import {enqueueLayoutWrite, notifyLayoutErrorOnce, sendLayoutNow} from '../state/layoutWriteQueue';
import {applyStoredLayout, isDefaultLayout as showsDefaultLayout, toStoredLayout} from '../state/storedLayout';
import type {ListTableScreen, ListTableView, ScreenDefaults, ViewLayoutPart} from '../state/types';
import type {ViewChangeOrigin} from './useListTableView';

const WRITE_DELAY = 1000;

/**
 * The stored layout of the screen applied to its defaults, or undefined without a screen config. Read
 * once, before the first render.
 *
 * @since 4.21.0
 */
export function readInitialLayout(
    screen: ListTableScreen | undefined,
    defaults: ScreenDefaults
): ViewLayoutPart | undefined {
    return screen ? applyStoredLayout(defaults, readStoredLayout(screen.key)) : undefined;
}

/**
 * @since 4.21.0
 */
export type LayoutPreferencesOptions = {
    /** Without a screen config nothing is stored. */
    screen?: ListTableScreen;
    defaults: ScreenDefaults;
    /** What `readInitialLayout` read on load. */
    initialLayout?: ViewLayoutPart;
    view: ListTableView;
    origin: ViewChangeOrigin;
    replaceView: (view: ListTableView, origin: 'reset') => void;
};

/**
 * @since 4.21.0
 */
export type LayoutPreferences = {
    /** Puts the columns, density and page size back to the screen defaults and clears the stored record. */
    resetLayout: () => void;
    isDefaultLayout: boolean;
    /** The page size of the user's layout, used when an address names no page size. */
    layoutPerPage: number;
};

/**
 * The page of the new page size that holds the row the current page starts with, so a reset does not
 * move the admin away from the rows they were looking at.
 */
const pageHoldingFirstRow = (page: number, perPage: number, nextPerPage: number) =>
    Math.floor(((page - 1) * perPage) / nextPerPage) + 1;

const layoutKeyOf = ({fields, layout, perPage}: ListTableView) => JSON.stringify([fields, layout?.density, perPage]);

/**
 * Stores the user's layout (visible columns, their order, density and page size) for the screen. Only a
 * user change to the layout is written, one second after the last change, or at once when the page is
 * left. A failed write keeps the change on screen and shows one notice per page view; the next write
 * sends the whole record again. A layout equal to the defaults removes the record.
 *
 * @since 4.21.0
 */
export default function useListTableLayoutPreferences({
    screen,
    defaults,
    initialLayout,
    view,
    origin,
    replaceView,
}: LayoutPreferencesOptions): LayoutPreferences {
    const {addNotice} = useDispatch('givewp/admin-details-page-notifications');
    const screenKey = screen?.key;
    const currentView = useRef(view);
    const previousLayout = useRef(layoutKeyOf(view));
    const previousPerPage = useRef(view.perPage);
    // The page size the user chose for this screen. A size that only came from the address is not part of the layout.
    const [layoutPerPage, setLayoutPerPage] = useState(initialLayout?.perPage ?? defaults.perPage);
    const layoutPerPageRef = useRef(layoutPerPage);
    const pending = useRef<ListTableView | null>(null);
    const timer = useRef<ReturnType<typeof setTimeout>>();

    const send = (target: ListTableView, keepalive: boolean) => {
        if (!screenKey) {
            return;
        }

        const write = () =>
            (showsDefaultLayout(target, defaults)
                ? clearLayout(screenKey, {keepalive})
                : saveLayout(screenKey, toStoredLayout(target, defaults), {keepalive})
            ).catch(() => notifyLayoutErrorOnce(addNotice));

        if (keepalive) {
            sendLayoutNow(write);
        } else {
            enqueueLayoutWrite(write);
        }
    };

    const cancel = () => {
        clearTimeout(timer.current);
        timer.current = undefined;
        pending.current = null;
    };

    const flush = (keepalive: boolean) => {
        const target = pending.current;
        cancel();

        if (target) {
            send(target, keepalive);
        }
    };

    const flushRef = useRef(flush);

    // Synced after each commit and before the effects below, so the timer, the pagehide handler and the
    // unmount cleanup never use a render React discarded.
    useLayoutEffect(() => {
        currentView.current = view;
        flushRef.current = flush;
        layoutPerPageRef.current = layoutPerPage;
    });

    // Staged in the commit phase, so a pagehide right after a change already flushes it.
    useLayoutEffect(() => {
        const layoutKey = layoutKeyOf(view);
        const changed = layoutKey !== previousLayout.current;
        const perPageChanged = view.perPage !== previousPerPage.current;
        previousLayout.current = layoutKey;
        previousPerPage.current = view.perPage;

        if (!screenKey || !changed || origin !== 'user') {
            return;
        }

        const nextPerPage = perPageChanged ? view.perPage ?? defaults.perPage : layoutPerPageRef.current;
        setLayoutPerPage(nextPerPage);
        pending.current = {...view, perPage: nextPerPage};
        clearTimeout(timer.current);
        timer.current = setTimeout(() => flushRef.current(false), WRITE_DELAY);
    }, [view]);

    useEffect(() => {
        if (!screenKey) {
            return undefined;
        }

        const onPageHide = () => flushRef.current(true);
        window.addEventListener('pagehide', onPageHide);

        return () => {
            window.removeEventListener('pagehide', onPageHide);
            flushRef.current(false);
        };
    }, [screenKey]);

    const resetLayout = useCallback(() => {
        const current = currentView.current;
        const next: ListTableView = {
            ...current,
            fields: defaults.fields,
            layout: {...current.layout, density: defaults.density},
            perPage: defaults.perPage,
            page: pageHoldingFirstRow(current.page ?? 1, current.perPage ?? defaults.perPage, defaults.perPage),
        };

        cancel();
        setLayoutPerPage(defaults.perPage);
        replaceView(next, 'reset');
        send(next, false);
    }, [defaults, replaceView, screenKey]);

    return {
        resetLayout,
        isDefaultLayout: showsDefaultLayout({...view, perPage: layoutPerPage}, defaults),
        layoutPerPage,
    };
}
