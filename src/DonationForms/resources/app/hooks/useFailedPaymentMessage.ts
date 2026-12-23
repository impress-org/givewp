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

// The page needs a moment to grow an embedded form to its full height.
const FRAME_RESIZE_TIMEOUT_MS = 3000;

/**
 * A form far down the page keeps the message out of view otherwise. An embedded form is still short
 * when it renders, so it scrolls again when the page resizes its frame.
 *
 * @since TBD
 */
export function scrollToFormError(): void {
    requestAnimationFrame(scrollWhenInReach);
    window.addEventListener('resize', scrollWhenInReach);
    setTimeout(() => window.removeEventListener('resize', scrollWhenInReach), FRAME_RESIZE_TIMEOUT_MS);
}

/**
 * @since TBD
 */
function scrollWhenInReach(): void {
    const formError = document.querySelector('.givewp-donation-form__errors');

    // A frame that does not reach the message yet would scroll the form inside it, cutting off its top.
    const isBelowFrame = window.self !== window.top && formError?.getBoundingClientRect().bottom > window.innerHeight;

    if (!isBelowFrame) {
        formError?.scrollIntoView({behavior: 'smooth', block: 'center'});
    }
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
