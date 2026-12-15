import {useEffect, useState, type ChangeEvent, type KeyboardEvent} from 'react';
import {Button, Path, SelectControl, SVG, __experimentalHStack as HStack} from '@wordpress/components';
import type {View} from '@wordpress/dataviews';
import {createInterpolateElement} from '@wordpress/element';
import {__, _x, isRTL, sprintf} from '@wordpress/i18n';
import {next, previous} from '@wordpress/icons';
import {insertNumbers} from '../formatNumber';

/**
 * Up to this many pages the stock page select is fine. Above it the select has too many options: the
 * stock one builds an <option> per page, so 1,000,000 rows at 30 per page is 33,334 of them, and the
 * page freezes while the browser builds and lays them out.
 */
export const MANY_PAGES = 100;

// The stock page buttons are `compact`. The bundled `@wordpress/components` types are older than the
// WordPress runtime that provides the component, and do not list `size`, so it goes in as a spread.
const COMPACT = {size: 'compact'} as Record<string, unknown>;

// WordPress has no "first page" icon: the stock previous and next ones with a bar at the end they go to.
const toEndIcon = (path: string) => (
    <SVG viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
        <Path d={path} />
    </SVG>
);
const toStartPath =
    'M3 6h1.5v12H3zM11.6 7l-1.1-1L5 12l5.5 6 1.1-1L7 12l4.6-5zm6 0l-1.1-1-5.5 6 5.5 6 1.1-1-4.6-5 4.6-5z';
const toEndPath =
    'M19.5 6H21v12h-1.5zM6.6 6L5.4 7l4.5 5-4.5 5 1.1 1 5.5-6-5.4-6zm6 0l-1.1 1 4.5 5-4.5 5 1.1 1 5.5-6-5.5-6z';

interface PaginationProps {
    view: View;
    onChangeView: (view: View) => void;
    totalPages: number;
}

type PageControlProps = {currentPage: number; totalPages: number; goTo: (page: number) => void};

/** A page button. `aria-disabled` keeps the focus on it at the ends. */
function PageButton({label, icon, isDisabled, onClick}) {
    return (
        <Button
            onClick={() => !isDisabled && onClick()}
            aria-disabled={isDisabled}
            label={label}
            icon={icon}
            showTooltip
            {...COMPACT}
            tooltipPosition="top"
        />
    );
}

/** "First", "Previous", "Next" and, when the number of pages is known, "Last". */
function PageButtons({
    currentPage,
    hasNextPage,
    totalPages,
    goTo,
}: {
    currentPage: number;
    hasNextPage: boolean;
    totalPages?: number;
    goTo: (page: number) => void;
}) {
    const isFirst = currentPage === 1;

    return (
        <HStack expanded={false} spacing={1} className="dataviews-pagination__page-navigation">
            <PageButton
                label={__('First page', 'give')}
                icon={toEndIcon(isRTL() ? toEndPath : toStartPath)}
                isDisabled={isFirst}
                onClick={() => goTo(1)}
            />
            <PageButton
                label={__('Previous page')}
                icon={isRTL() ? next : previous}
                isDisabled={isFirst}
                onClick={() => goTo(currentPage - 1)}
            />
            <PageButton
                label={__('Next page')}
                icon={isRTL() ? previous : next}
                isDisabled={!hasNextPage}
                onClick={() => goTo(currentPage + 1)}
            />
            {totalPages !== undefined && (
                <PageButton
                    label={__('Last page', 'give')}
                    icon={toEndIcon(isRTL() ? toStartPath : toEndPath)}
                    isDisabled={!hasNextPage}
                    onClick={() => goTo(totalPages)}
                />
            )}
        </HStack>
    );
}

/** The stock page select, for a number of pages a select can hold. */
function PageSelect({currentPage, totalPages, goTo}: PageControlProps) {
    return (
        <SelectControl
            aria-label={__('Current page')}
            value={String(currentPage)}
            options={Array.from({length: totalPages}, (_, index) => ({
                value: String(index + 1),
                label: String(index + 1),
            }))}
            onChange={(page: string) => goTo(Number(page))}
            {...({size: 'small', variant: 'minimal', __nextHasNoMarginBottom: true} as Record<string, unknown>)}
        />
    );
}

/** The number box that replaces the select above `MANY_PAGES`, as the stock one. It commits on Enter or on leaving it. */
function PageInput({currentPage, totalPages, goTo}: PageControlProps) {
    const [draft, setDraft] = useState(String(currentPage));

    // The page can also change from outside (the buttons, a filter reset): follow it.
    useEffect(() => setDraft(String(currentPage)), [currentPage]);

    const commit = () => {
        const typed = Math.trunc(Number(draft));

        if (!Number.isFinite(typed) || draft.trim() === '') {
            setDraft(String(currentPage));
            return;
        }

        const page = Math.min(Math.max(typed, 1), totalPages);
        setDraft(String(page));

        if (page !== currentPage) {
            goTo(page);
        }
    };

    return (
        <input
            className="givewp-list-table__page-input"
            type="number"
            inputMode="numeric"
            min={1}
            max={totalPages}
            aria-label={__('Current page')}
            value={draft}
            style={{inlineSize: `calc(${String(totalPages).length}ch + 1.5rem)`}}
            onChange={(event: ChangeEvent<HTMLInputElement>) => setDraft(event.target.value)}
            onBlur={commit}
            onKeyDown={(event: KeyboardEvent<HTMLInputElement>) => {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    commit();
                }
            }}
        />
    );
}

/**
 * The page control while the total is not known yet: only the first, previous and next
 * arrows, in the stock control's markup. First and Previous work above page 1; Next is on while `hasNextPage`
 * is true. No page box, no "of N" and no last page, because there is no N.
 *
 * @since 4.21.0
 */
export function ArrowsPagination({
    view,
    onChangeView,
    hasNextPage,
}: {
    view: View;
    onChangeView: (view: View) => void;
    hasNextPage: boolean;
}) {
    const currentPage = view.page ?? 1;
    const goTo = (page: number) => onChangeView({...view, page});

    return (
        <HStack expanded={false} className="dataviews-pagination givewp-list-table__arrows" justify="end" spacing={6}>
            <PageButtons currentPage={currentPage} hasNextPage={hasNextPage} goTo={goTo} />
        </HStack>
    );
}

/**
 * The page control for the footer. The stock page select and buttons are not exported and take no extra
 * button, so this keeps their markup, classes and strings (core's text domain), and adds "First page" and
 * "Last page". Like the stock control, it uses a number box above `MANY_PAGES` and hides itself when there
 * is one page.
 *
 * @since 4.21.0
 */
export default function ListTablePagination({view, onChangeView, totalPages}: PaginationProps) {
    const currentPage = view.page ?? 1;
    const goTo = (page: number) => onChangeView({...view, page});

    if (totalPages <= 1 || view.infiniteScrollEnabled) {
        return null;
    }

    const CurrentPage = totalPages > MANY_PAGES ? PageInput : PageSelect;

    return (
        <HStack expanded={false} className="dataviews-pagination" justify="end" spacing={6}>
            <HStack justify="flex-start" expanded={false} spacing={1} className="dataviews-pagination__page-select">
                {createInterpolateElement(
                    sprintf(
                        insertNumbers(
                            // translators: 1: Current page number, 2: Total number of pages.
                            _x('<div>Page</div>%1$s<div>of %2$d</div>', 'paging'),
                            {'%2$d': totalPages}
                        ),
                        '<CurrentPage />'
                    ),
                    {
                        div: <div aria-hidden />,
                        CurrentPage: <CurrentPage currentPage={currentPage} totalPages={totalPages} goTo={goTo} />,
                    }
                )}
            </HStack>
            <PageButtons
                currentPage={currentPage}
                hasNextPage={currentPage < totalPages}
                totalPages={totalPages}
                goTo={goTo}
            />
        </HStack>
    );
}
