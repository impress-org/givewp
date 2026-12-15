import {useCallback} from 'react';
import useSWR from 'swr';
import apiFetch from '@wordpress/api-fetch';
import {addQueryArgs} from '@wordpress/url';
import type {ListTableParameters} from '../ListTablePage/types';
import {browserLocale} from '../formatNumber';

/**
 * Turns request parameters into query arguments the way the old client did: empty values are left
 * out and arrays are sent as comma-separated text. The browser's language goes along, as before, so the
 * server formats money and counts for it.
 */
function toQueryArgs(parameters: ListTableParameters): Record<string, string | number | boolean> {
    return Object.fromEntries(
        Object.entries({...parameters, locale: browserLocale()})
            .filter(([, value]) => value !== undefined && value !== null && value !== '')
            .map(([key, value]) => [key, Array.isArray(value) ? value.join(',') : value])
    );
}

const fetchUrl = <Response>(url: string) => apiFetch<Response>({url});

/**
 * Fetches one page of a list table, or its stats, from its endpoint. The request URL is the cache
 * key, so each view (page, sort, search, filters) has its own cache entry. Pass `null` as the
 * endpoint to fetch nothing.
 *
 * - `keepPreviousData` keeps the previous rows on screen while a new view loads.
 * - `isLoading` is true only while the rows on screen do not belong to the current view.
 * - `isValidating` is true while any request runs, also when cached rows of the view are on screen.
 * - No refetch on window focus and no automatic retry: the list changes when the view changes or
 *   when an action calls `refresh()`; a failed request shows its error and offers a retry.
 *
 * Pass `{keepPreviousData: false}` for data that must never show the answer of another request, such as a
 * count: while the request changes, `data` is then `undefined`.
 *
 * @since 4.21.0 Accept `keepPreviousData`.
 * @since 4.21.0 Return `isValidating`.
 * @since 4.21.0
 */
export default function useListTableQuery<Response>(
    endpoint: string | null,
    parameters: ListTableParameters,
    {keepPreviousData = true}: {keepPreviousData?: boolean} = {}
) {
    const url = endpoint ? addQueryArgs(endpoint, toQueryArgs(parameters)) : null;

    const {data, error, isLoading, isValidating, mutate} = useSWR<Response, Error>(url, fetchUrl, {
        keepPreviousData,
        revalidateOnFocus: false,
        shouldRetryOnError: false,
    });

    const refresh = useCallback(() => mutate(), [mutate]);

    return {data, error, isLoading, isValidating, refresh};
}
