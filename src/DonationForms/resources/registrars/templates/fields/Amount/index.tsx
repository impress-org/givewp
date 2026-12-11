import {useCallback} from '@wordpress/element';
import type {AmountProps} from '@givewp/forms/propTypes';
import CustomAmount from './CustomAmount';
import {useEffect, useState} from 'react';
import {getAmountLevelsWithCurrencySettings, getDefaultAmountWithCurrencySettings} from './withCurrencySettings';
import DonationAmountCurrency from './DonationAmountCurrency';
import DonationAmountLevels from './DonationAmountLevels';

/**
 * @since 4.21.0 Match the default level by its raw value so the selected level is not reset to custom.
 * @since 3.22.0 updated default custom amount value to respect level amounts
 * @since 3.12.0 Update default level when having distinct default currency
 * @since 3.0.0
 */
export default function Amount({
    name,
    defaultValue,
    Label,
    ErrorMessage,
    inputProps,
    fieldError,
    allowLevels,
    levels,
    fixedAmountValue,
    allowCustomAmount,
    messages,
}: AmountProps) {
    const isFixedAmount = !allowLevels;
    const defaultCustomAmountValue = isFixedAmount && fixedAmountValue > 0 ? fixedAmountValue.toString() : defaultValue.toString();
    const levelsHaveDefaultCustomAmountValue = levels.some((level) => level.value === Number(defaultCustomAmountValue));
    const [customAmountValue, setCustomAmountValue] = useState<string>(
        !levelsHaveDefaultCustomAmountValue ? defaultCustomAmountValue : ''
    );
    const {useWatch, useFormContext, useDonationFormSettings} = window.givewp.form.hooks;
    const {setValue} = useFormContext();
    const {currencySwitcherSettings} = useDonationFormSettings();

    const currency = useWatch({name: 'currency'});

    useEffect(() => {
        if (!isFixedAmount) {
            const defaultAmount = getDefaultAmountWithCurrencySettings(
                levels,
                defaultValue,
                currency,
                currencySwitcherSettings
            );
            setValue(name, defaultAmount);

            const defaultIndex = levels.findIndex((level) => Number(level.value) === Number(defaultValue));
            if (defaultIndex !== -1) {
                setValue('levelId', defaultIndex.toString());
            } else if (allowCustomAmount) {
                setValue('levelId', 'custom');
            }
        }
    }, []);

    const getAmountLevels = useCallback(() => {
        if (currencySwitcherSettings.length <= 1) {
            return levels;
        }

        return getAmountLevelsWithCurrencySettings(levels, currency, currencySwitcherSettings);
    }, [currency]);

    const resetCustomAmount = useCallback(() => {
        if (customAmountValue !== '') {
            setCustomAmountValue('');
        }
    }, [customAmountValue]);

    const updateCustomAmount = useCallback(
        (amount: number) => {
            if (customAmountValue !== '') {
                setCustomAmountValue(amount.toFixed(2));
            }
        },
        [customAmountValue]
    );

    return (
        <>
            <div className="givewp-fields-amount__input-label-container">
                <label className="givewp-fields-amount__input-label" htmlFor={name} aria-labelledby={name}>
                    <Label />
                </label>

                <DonationAmountCurrency
                    currencySettings={currencySwitcherSettings}
                    onCurrencyAmountChange={updateCustomAmount}
                />
            </div>

            {allowLevels && (
                <DonationAmountLevels
                    name={name}
                    currency={currency}
                    levels={getAmountLevels()}
                    onLevelClick={(levelAmount, index) => {
                        resetCustomAmount();
                        setValue(name, levelAmount);
                        setValue('levelId', index.toString());
                    }}
                />
            )}

            {allowCustomAmount && (
                <CustomAmount
                    fieldError={fieldError}
                    defaultValue={customAmountValue}
                    currency={currency}
                    value={customAmountValue}
                    onValueChange={(value) => {
                        setCustomAmountValue(value);
                        setValue(name, Number(value) ?? null);
                        setValue('levelId', 'custom');
                    }}
                />
            )}

            <input type="hidden" {...inputProps} />

            {messages}

            <ErrorMessage />
        </>
    );
}
