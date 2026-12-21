import {useEffect} from 'react';
import {UseFormSetError} from 'react-hook-form';
import {__} from '@wordpress/i18n';
import getWindowData from '../utilities/getWindowData';

/**
 * When the donor comes back from a payment that did not go through, the form says so and invites
 * another try, with the same error spot the form uses for a failed submit.
 *
 * @since TBD
 */
export default function useReturnedPaymentFailure(setError: UseFormSetError<any>): void {
    const {paymentFailed} = getWindowData();

    useEffect(() => {
        if (!paymentFailed) {
            return;
        }

        setError('FORM_ERROR', {
            message: __('Your payment did not go through. Please try again or use a different payment method.', 'give'),
        });
    }, []);
}
