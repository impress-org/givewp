import {RefObject, useEffect} from 'react';

/**
 * The timing of the old list: the new row is scrolled to once it is on screen, and the mark comes off
 * when its fade is over. Several new rows are marked but not scrolled to. A new record that is not on
 * this page (another sort or page) just ends the highlight.
 *
 * @since 4.21.0
 */
export default function useNewRecordHighlight(
    rootRef: RefObject<HTMLElement>,
    highlighted: string[],
    isLoading: boolean,
    onEnd?: () => void
) {
    useEffect(() => {
        if (!highlighted.length || isLoading) {
            return;
        }

        const scroll = setTimeout(() => {
            const marked = rootRef.current?.querySelectorAll('.givewp-list-table__new-record');

            if (marked?.length === 1) {
                marked[0].scrollIntoView?.({behavior: 'smooth', block: 'center'});
            }
        }, 100);
        const end = setTimeout(() => onEnd?.(), 600);

        return () => {
            clearTimeout(scroll);
            clearTimeout(end);
        };
    }, [highlighted, isLoading, onEnd]);
}
