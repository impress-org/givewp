import {CurrencySwitcherSetting} from '@givewp/forms/types';
import {isBaseCurrency} from './CurrencySwitcher';

/**
 * Convert level amounts to the selected currency and fallback to original values if no currency setting is found or exchange rate is 0.
 *
 * @since 3.0.0
 */
export function getAmountLevelsWithCurrencySettings(
    levels: {label: string; value: number; checked?: boolean}[],
    currency: string,
    currencySettings: CurrencySwitcherSetting[]
) {
    const currencySetting = currencySettings.find(({id}) => id === currency);

    if (currencySetting === undefined || isBaseCurrency(currencySetting)) {
        return levels;
    }

    return levels.map((level) => {
        return {
            ...level,
            value: level.value * currencySetting.exchangeRate,
        };
    });
}

/**
 * Convert the default amount to the selected currency, matching how the amount levels are displayed.
 *
 * @since TBD Do not convert the default amount when only one currency is offered, matching the level display.
 * @since 3.0.0
 */
export function getDefaultAmountWithCurrencySettings(
    levels: {label: string; value: number; checked?: boolean}[],
    amount: number,
    currency: string,
    currencySettings: CurrencySwitcherSetting[]
) {
    const currencySetting = currencySettings.find(({id}) => id === currency);
    const defaultLevel = levels.find((level) => level.value === amount);

    if (
        currencySettings.length <= 1 ||
        currencySetting === undefined ||
        isBaseCurrency(currencySetting) ||
        defaultLevel === undefined
    ) {
        return amount;
    }

    return defaultLevel.value * currencySetting.exchangeRate;
}

/**
 * The price of the preset level the levelId points to, converted to the currency. Returns undefined when the
 * levelId is not a preset level (for example "custom").
 *
 * @since TBD
 */
export function getLevelAmountWithCurrencySettings(
    levels: {label: string; value: number; checked?: boolean}[],
    levelId: unknown,
    currency: string,
    currencySettings: CurrencySwitcherSetting[]
): number | undefined {
    if (typeof levelId !== 'string' || !/^\d+$/.test(levelId)) {
        return undefined;
    }

    return getAmountLevelsWithCurrencySettings(levels, currency, currencySettings)[Number(levelId)]?.value;
}
