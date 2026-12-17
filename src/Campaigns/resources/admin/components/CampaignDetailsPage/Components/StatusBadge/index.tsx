import {__} from '@wordpress/i18n';
import cx from 'classnames';
import styles from './styles.module.scss';

/**
 * The status pill beside the campaign name on the campaign details page.
 *
 * @since 4.21.0 Moved out of the page, with its own styles instead of the list table ones.
 */
export default function StatusBadge({status}: {status: string}) {
    const statusMap = {
        active: __('Active', 'give'),
        archived: __('Archived', 'give'),
    };

    return <div className={cx(styles.statusBadge, styles[`statusBadge--${status}`])}>{statusMap[status]}</div>;
}
