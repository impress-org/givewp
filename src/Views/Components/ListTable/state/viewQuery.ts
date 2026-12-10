import type {Filter} from '@wordpress/dataviews';
import {filterFieldId, isApplied, snapPerPage, TEST_MODE_FILTER} from '../adapters/viewToParameters';
import {isBarFilter} from '../filters/filterKinds';
import {parseFilterValue, serializeFilterValue} from '../filters/filterValue';
import type {BarFilterDeclaration, FilterDeclaration, StatusVocabularyEntry} from '../filters/types';
import type {ListTableView, ParseResult, ViewQuery, ViewQueryContext} from './types';

/**
 * The longest address the writer produces. Filter values are dropped from the end to stay under it.
 *
 * @since 4.21.0
 */
export const MAX_ADDRESS_LENGTH = 2000;

/**
 * The only values the URL carries: ids and enumerated values.
 *
 * @since 4.21.0
 */
const VALUE_PATTERN = /^[A-Za-z0-9_-]{1,64}$/;

const PAGE = 'give-paged';
const PER_PAGE = 'give-per-page';
const ORDER_BY = 'give-orderby';
const ORDER = 'give-order';
const TEST_MODE = 'give-test-mode';
const SEARCH = 'give-search';
const BARE_SEARCH = 'search';
const COMMON_KEYS = [PAGE, PER_PAGE, ORDER_BY, ORDER, TEST_MODE, SEARCH];

/**
 * The longest search term the URL carries. A longer term is cut, so the address stays short.
 *
 * @since 4.21.0
 */
export const MAX_SEARCH_LENGTH = 100;

/**
 * The search term as the URL carries it: ends trimmed, cut to `MAX_SEARCH_LENGTH` characters, and trimmed again, since the cut can end on a space. The cut
 * counts whole characters, so an emoji (two UTF-16 units) is never split into a broken half.
 *
 * @since 4.21.0
 */
export function urlSearchTerm(term: string): string {
    return Array.from(term.trim()).slice(0, MAX_SEARCH_LENGTH).join('').trim();
}
const TOGGLE_ON = '1';
const TOGGLE_OFF = '0';

/**
 * A filter value read from the URL, and whether anything was dropped while reading it.
 */
type ReadResult = {filter?: Filter; corrected: boolean};

/**
 * How one filter maps to one URL parameter.
 *
 * @since 4.21.0
 */
export type FilterParameter = {
    key: string;
    /** The bare name links used before the `give-` prefix. */
    legacyKey?: string;
    field: string;
    read: (raw: string) => ReadResult;
    write: (value: unknown) => string | undefined;
};

const isToken = (value: string) => VALUE_PATTERN.test(value);

/**
 * The URL parameter of a filter or group id: `give-` plus the id in kebab case.
 *
 * @since 4.21.0
 */
export function parameterName(id: string): string {
    return `give-${id
        .replace(/([a-z0-9])([A-Z])/g, '$1-$2')
        .replace(/_/g, '-')
        .toLowerCase()}`;
}

/**
 * The URL parameter of a declared filter: `give-<id>`, read and written with the declaration's own
 * text rules. A list kind is `isAny` in the view, a single kind `is`.
 *
 * @since 4.21.0 Write only ids and enumerated values, as the old filter settings did.
 * @since 4.21.0
 */
export function declarationUrlParameter(
    declaration: BarFilterDeclaration,
    statuses: StatusVocabularyEntry[]
): FilterParameter {
    const field = filterFieldId(declaration.id);
    const operator = declaration.kind !== 'date' && declaration.multiple ? 'isAny' : 'is';

    return {
        key: parameterName(declaration.id),
        legacyKey: declaration.legacyUrlKey,
        field,
        read: (raw) => {
            const {value, corrected} = parseFilterValue(declaration, raw, {statuses});

            return value === undefined ? {corrected: true} : {filter: {field, operator, value}, corrected};
        },
        // Only ids and enumerated values reach the address; anything else is left out. The reader's own
        // rules decide what is valid, so a written link always keeps its filter when it is opened again.
        write: (value) => {
            const text =
                typeof value === 'string'
                    ? isToken(value)
                        ? serializeFilterValue(declaration, value)
                        : undefined
                    : serializeFilterValue(
                          declaration,
                          Array.isArray(value) ? value.map(String).filter(isToken) : []
                      );

            if (text === undefined) {
                return undefined;
            }

            const {value: valid} = parseFilterValue(declaration, text, {statuses});

            return valid === undefined ? undefined : serializeFilterValue(declaration, valid);
        },
    };
}

/**
 * The screen's filter parameters, one per bar filter declaration.
 */
const filterParameters = (context: ViewQueryContext): FilterParameter[] =>
    context.filters
        .filter(isBarFilter)
        .map((declaration) => declarationUrlParameter(declaration, context.statuses ?? []));

/**
 * Whether the screen has the test-mode switch.
 */
const hasTestMode = (context: ViewQueryContext): boolean => Boolean(context.testModeToggle);

/**
 * Every `give-` parameter the screen reads and writes, in the order they are written.
 *
 * @since 4.21.0 Only declared filters; the old filter settings are mapped onto declarations first.
 * @since 4.21.0 Name the declared filters when the screen has declarations.
 * @since 4.21.0
 */
export function viewQueryKeys(context: ViewQueryContext): string[] {
    return [
        ...filterParameters(context).map((parameter) => parameter.key),
        ...(hasTestMode(context) ? [TEST_MODE] : []),
        SEARCH,
        ORDER_BY,
        ORDER,
        PAGE,
        PER_PAGE,
    ];
}

const sameValue = (a: unknown, b: unknown) => JSON.stringify(a) === JSON.stringify(b);

/**
 * The URL parameters of the view's filters, leaving out empty values and values equal to the default.
 */
function writeFilters(view: ListTableView, context: ViewQueryContext): Array<[string, string]> {
    const valueOf = (filters: Filter[] | undefined, field: string) =>
        filters?.find((filter) => filter.field === field)?.value;

    return filterParameters(context)
        .map((parameter): [string, string | undefined] => {
            const value = valueOf(view.filters, parameter.field);
            const isDefault = sameValue(value, valueOf(context.defaults.filters, parameter.field));

            return [parameter.key, isApplied(value) && !isDefault ? parameter.write(value) : undefined];
        })
        .filter((entry): entry is [string, string] => entry[1] !== undefined);
}

/**
 * The test-mode parameter, written only when it differs from the site's payment mode.
 */
function writeTestMode(view: ListTableView, context: ViewQueryContext): Array<[string, string]> {
    // A view without filters has test mode off, the same as one whose filter list does not hold it.
    const isOn =
        view.filters?.some((filter) => filter.field === filterFieldId(TEST_MODE_FILTER) && filter.value === true) ??
        false;

    return hasTestMode(context) && isOn !== context.siteTestMode ? [[TEST_MODE, isOn ? TOGGLE_ON : TOGGLE_OFF]] : [];
}

/**
 * The sort parameters, both written whenever the sort differs from the default.
 */
function writeSort(view: ListTableView, context: ViewQueryContext): Array<[string, string]> {
    const sort = view.sort ?? context.defaults.sort;
    const isDefault = sort.field === context.defaults.sort.field && sort.direction === context.defaults.sort.direction;

    return isDefault || !isToken(sort.field)
        ? []
        : [
              [ORDER_BY, sort.field],
              [ORDER, sort.direction],
          ];
}

/**
 * The page and page size, written when they differ from page one and the screen's default size.
 */
function writePaging(view: ListTableView, context: ViewQueryContext): Array<[string, string]> {
    const page = view.page ?? 1;
    const perPage = view.perPage ?? context.defaults.perPage;

    return [
        ...(page > 1 ? [[PAGE, String(page)] as [string, string]] : []),
        ...(perPage !== context.defaults.perPage ? [[PER_PAGE, String(perPage)] as [string, string]] : []),
    ];
}

/**
 * The search parameter, written when the term is not empty. Spaces at the ends are dropped, and a long
 * term is cut to `MAX_SEARCH_LENGTH`.
 */
function writeSearch(view: ListTableView): Array<[string, string]> {
    const term = urlSearchTerm(view.search ?? '');

    return term === '' ? [] : [[SEARCH, term]];
}

/**
 * The view's `give-` URL parameters. A view equal to the defaults gives none. The columns and the
 * density are never written.
 *
 * @since 4.21.0 Only declared filters; the old filter settings are mapped onto declarations first.
 * @since 4.21.0 Write the declared filters when the screen has declarations.
 * @since 4.21.0
 */
export function serializeViewQuery(view: ListTableView, context: ViewQueryContext): Record<string, string> {
    return Object.fromEntries([
        ...writeFilters(view, context),
        ...writeTestMode(view, context),
        ...writeSearch(view),
        ...writeSort(view, context),
        ...writePaging(view, context),
    ]);
}

/**
 * Reads `give-paged`: an integer of 1 or more.
 */
function readPage(raw: string | null): {page?: number; corrected: boolean} {
    if (raw === null) {
        return {corrected: false};
    }

    return /^\d+$/.test(raw) && Number(raw) >= 1 ? {page: Number(raw), corrected: false} : {corrected: true};
}

/**
 * Reads `give-per-page`: an integer, snapped to the nearest offered size.
 */
function readPerPage(raw: string | null): {perPage?: number; corrected: boolean} {
    if (raw === null) {
        return {corrected: false};
    }

    if (!/^\d+$/.test(raw)) {
        return {corrected: true};
    }

    const perPage = snapPerPage(Number(raw));

    return {perPage, corrected: perPage !== Number(raw)};
}

/**
 * Reads `give-search`: any text, with the ends trimmed and cut to `MAX_SEARCH_LENGTH`. An empty value
 * is dropped.
 */
function readSearch(raw: string | null): {search?: string; corrected: boolean} {
    if (raw === null) {
        return {corrected: false};
    }

    const search = urlSearchTerm(raw);

    return {...(search !== '' && {search}), corrected: search === '' || search !== raw};
}

/**
 * Reads `give-orderby` (a sortable column, else no sort) and `give-order` (`asc` or `desc`, else `desc`).
 */
function readSort(params: URLSearchParams, sortableFields: string[]): {sort?: ViewQuery['sort']; corrected: boolean} {
    const field = params.get(ORDER_BY);
    const direction = params.get(ORDER);

    if (field === null) {
        return {corrected: direction !== null};
    }

    if (!isToken(field) || !sortableFields.includes(field)) {
        return {corrected: true};
    }

    const isDirection = direction === 'asc' || direction === 'desc';

    return {
        sort: {field, direction: isDirection ? direction : 'desc'},
        corrected: direction !== null && !isDirection,
    };
}

/**
 * Reads `give-test-mode`: `1` or `0`, only on a screen with the test-mode toggle.
 */
function readTestMode(raw: string | null, context: ViewQueryContext): {testMode?: boolean; corrected: boolean} {
    if (raw === null || !hasTestMode(context)) {
        return {corrected: false};
    }

    return raw === TOGGLE_ON || raw === TOGGLE_OFF
        ? {testMode: raw === TOGGLE_ON, corrected: false}
        : {corrected: true};
}

/**
 * Reads the filter parameters. A legacy bare name is read with the same rules when its `give-` form is
 * missing, and is always listed so the writer removes it.
 */
function readFilters(
    params: URLSearchParams,
    context: ViewQueryContext
): {filters: Filter[]; corrected: boolean; legacyKeys: string[]} {
    const filters: Filter[] = [];
    const legacyKeys: string[] = [];
    let corrected = false;

    filterParameters(context).forEach(({key, legacyKey, read}) => {
        const legacy = legacyKey !== undefined && params.has(legacyKey) ? legacyKey : undefined;
        const raw = params.has(key) ? params.get(key) : legacy !== undefined ? params.get(legacy) : null;
        const result: ReadResult = raw === null ? {corrected: false} : read(raw);

        if (result.filter) {
            filters.push(result.filter);
        }

        if (legacy !== undefined) {
            legacyKeys.push(legacy);
        }

        corrected = corrected || result.corrected || legacy !== undefined;
    });

    return {filters, corrected, legacyKeys};
}

/**
 * Reads the screen's view from the address. Every value is checked against what the screen offers;
 * invalid parts are dropped and the result is marked `corrected`. Parameters that are not this
 * screen's are never read. A bare `search` is not read either, but it is listed in `legacyKeys` for
 * removal.
 *
 * @since 4.21.0 Only declared filters; the old filter settings are mapped onto declarations first.
 * @since 4.21.0 Read the declared filters when the screen has declarations.
 * @since 4.21.0
 */
export function parseViewQuery(params: URLSearchParams, context: ViewQueryContext): ParseResult {
    const page = readPage(params.get(PAGE));
    const perPage = readPerPage(params.get(PER_PAGE));
    const sort = readSort(params, context.sortableFields);
    const testMode = readTestMode(params.get(TEST_MODE), context);
    const filters = readFilters(params, context);
    const search = readSearch(params.get(SEARCH));
    const hasBareSearch = params.has(BARE_SEARCH);

    return {
        query: {
            ...(page.page !== undefined && {page: page.page}),
            ...(perPage.perPage !== undefined && {perPage: perPage.perPage}),
            ...(sort.sort !== undefined && {sort: sort.sort}),
            filters: filters.filters,
            ...(testMode.testMode !== undefined && {testMode: testMode.testMode}),
            ...(search.search !== undefined && {search: search.search}),
        },
        corrected:
            page.corrected ||
            perPage.corrected ||
            sort.corrected ||
            testMode.corrected ||
            filters.corrected ||
            search.corrected ||
            hasBareSearch,
        legacyKeys: [...filters.legacyKeys, ...(hasBareSearch ? [BARE_SEARCH] : [])],
    };
}

/**
 * The decoded name of one `name=value` pair of a query string.
 */
function pairName(pair: string): string {
    const name = pair.split('=')[0].replace(/\+/g, ' ');

    try {
        return decodeURIComponent(name);
    } catch {
        return name;
    }
}

/**
 * A parameter value for the address. A comma stays plain, because a filter list uses it as a separator.
 */
function encodeValue(value: string): string {
    return encodeURIComponent(value).replace(/%2C/gi, ',');
}

/**
 * Drops the last value of the last filter parameter. Returns false when no filter value is left.
 */
function dropLastFilterValue(entries: Array<[string, string]>): boolean {
    const index = entries.map(([key]) => COMMON_KEYS.includes(key)).lastIndexOf(false);

    if (index === -1) {
        return false;
    }

    const values = entries[index][1].split(',').slice(0, -1);

    if (values.length > 0) {
        entries[index] = [entries[index][0], values.join(',')];
    } else {
        entries.splice(index, 1);
    }

    return true;
}

/**
 * What the writer needs besides the parameters: the screen's own keys (`viewQueryKeys`), the legacy
 * names to remove, and the length of the rest of the address (origin, path and hash).
 *
 * @since 4.21.0
 */
export type WriteViewQueryOptions = {owned: string[]; legacyKeys?: string[]; addressLength?: number};

/**
 * The new query string (`?…`, or empty) for the view's parameters. The screen's own parameters and the
 * legacy names are replaced; every other parameter stays exactly as it was, in its order. Filter values
 * are dropped from the end until the whole address is under the length limit.
 *
 * @since 4.21.0
 */
export function writeViewQuery(
    search: string,
    parameters: Record<string, string>,
    {owned, legacyKeys = [], addressLength = 0}: WriteViewQueryOptions
): string {
    const removed = [...owned, ...legacyKeys];
    const kept = search
        .replace(/^\?/, '')
        .split('&')
        .filter((pair) => pair !== '' && !removed.includes(pairName(pair)));
    const entries = Object.entries(parameters);
    const build = () => {
        const pairs = [...kept, ...entries.map(([key, value]) => `${key}=${encodeValue(value)}`)];

        return pairs.length > 0 ? `?${pairs.join('&')}` : '';
    };

    let query = build();

    while (addressLength + query.length >= MAX_ADDRESS_LENGTH && dropLastFilterValue(entries)) {
        query = build();
    }

    return query;
}
