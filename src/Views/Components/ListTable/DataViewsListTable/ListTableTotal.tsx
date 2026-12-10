import {_n} from '@wordpress/i18n';
import {insertNumbers} from '../formatNumber';

/**
 * The total of the stock footer: "30 of 464 items" when more rows match than are on the page, else "30
 * items". The stock footer count is not exported, so this uses its class and its strings (core's text
 * domain). The numbers go in after the translation, in the browser's language.
 *
 * @since 4.21.0
 */
export default function ListTableTotal({rows, totalItems}: {rows: number; totalItems: number}) {
    const message =
        totalItems > rows
            ? insertNumbers(
                  /* translators: %1$s: formatted number of items. %2$s: formatted total number of items. */
                  _n('%1$s of %2$s item', '%1$s of %2$s items', totalItems),
                  {'%1$s': rows, '%2$s': totalItems}
              )
            : insertNumbers(
                  /* translators: %s: formatted number of items. */
                  _n('%s item', '%s items', rows),
                  {'%s': rows}
              );

    return <span className="dataviews-footer__item-count">{message}</span>;
}
