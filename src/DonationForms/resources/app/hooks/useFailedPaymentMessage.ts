import {useEffect} from 'react';
import {__} from '@wordpress/i18n';
import type {UseFormSetError} from 'react-hook-form';
import getCurrentFormUrlData from '@givewp/forms/app/utilities/getCurrentFormUrlData';
import {clearFailedPaymentReturn, isFailedPaymentReturn} from '@givewp/forms/app/utilities/failedPaymentReturn';

const {originUrl, embedId} = getCurrentFormUrlData();

/**
 * @since TBD
 */
export const failedPaymentMessage = isFailedPaymentReturn(originUrl, embedId)
    ? __('Your payment did not go through. Please try again or use a different payment method.', 'give')
    : null;

if (failedPaymentMessage) {
    clearFailedPaymentReturn(originUrl);
}

// A multi-step form mounts one form per step, and only the first one shows the message.
let isWaitingForForm = failedPaymentMessage !== null;

/**
 * A form far down the page keeps the message out of view otherwise.
 *
 * @since TBD
 */
export function scrollToFormError(): void {
    requestAnimationFrame(() =>
        document.querySelector('.givewp-donation-form__errors')?.scrollIntoView({behavior: 'smooth', block: 'center'})
    );
}

/**
 * Shows the failed payment where the form shows its other errors.
 *
 * @since TBD
 */
export default function useFailedPaymentMessage(setError: UseFormSetError<any>): void {
    useEffect(() => {
        if (!isWaitingForForm) {
            return;
        }

        isWaitingForForm = false;
        setError('FORM_ERROR', {message: failedPaymentMessage});
        scrollToFormError();
    }, []);
}
