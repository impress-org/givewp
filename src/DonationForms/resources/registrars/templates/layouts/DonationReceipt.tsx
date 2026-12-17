import {__} from '@wordpress/i18n';
import {ReceiptDetail, ReceiptOutcome} from '@givewp/forms/types';
import {DonationReceiptProps} from '@givewp/forms/propTypes';
import {Interweave} from 'interweave';

/**
 * @since TBD Show a failed or cancelled badge when the donation did not go through.
 * @since 4.3.2 include aria-live and role attributes to the secure badge for screen readers.
 * @since 3.0.0
 */
const SecureBadge = ({outcome, label}: {outcome?: ReceiptOutcome; label?: string}) => {
    const status = outcome ?? 'success';
    const icon = outcome ? 'fa-circle-xmark' : 'fa-circle-check';

    return (
        <aside
            className={`givewp-form-secure-badge givewp-form-secure-badge--${status}`}
            role="status"
            aria-live="polite"
        >
            <i className={`fa-regular ${icon} givewp-form-secure-badge-icon`}></i>
            {label ?? __('Success!', 'give')}
        </aside>
    );
};

/**
 * @since 4.3.2 replace <dl> tag with <div>. The <dl> element is reserved for definition lists, the content here represents labeled key-value pairs.
 * @since 3.4.0 updated to render value using Interweave
 * @since 3.0.0
 */
const Details = ({id, heading, details}: {id: string; heading: string; details: ReceiptDetail[]}) =>
    details?.length > 0 && (
        <div className={`details details-${id}`}>
            <h3 className="headline">{heading}</h3>
            <div className="details-table" role="list">
                {details.map(({label, value}, index) => (
                    <div
                        key={index}
                        className={`details-row details-row--${label.toLowerCase().replace(' ', '-')}`}
                        role="listitem"
                    >
                        <span className="detail">{label}</span>
                        <span className="value" data-value={value}>
                            <Interweave content={value} />
                        </span>
                    </div>
                ))}
            </div>
        </div>
    );

/**
 * @since TBD Add the outcome prop.
 * @since 4.14.2 replace tagName props to use div tags instead
 * @since 3.0.0
 */
export default function DonationReceipt({
    outcome,
    badge,
    heading,
    description,
    donorDashboardUrl,
    pdfReceiptLink,
    donorDetails,
    donationDetails,
    subscriptionDetails,
    eventTicketsDetails,
    additionalDetails,
}: DonationReceiptProps) {
    return (
        <article>
            <div className="receipt-header">
                <div className="receipt-header-top-wrap">
                    <SecureBadge outcome={outcome} label={badge} />
                    <Interweave tagName="div" className="receipt-header-heading" content={heading} />
                    <Interweave tagName="div" className="receipt-header-description" content={description} />
                </div>
            </div>

            <div className="receipt-body">
                <Details id="donor-details" heading={__('Donor Details', 'give')} details={donorDetails} />
                <Details id="donation-details" heading={__('Donation Details', 'give')} details={donationDetails} />
                <Details
                    id="subscription-details"
                    heading={__('Subscription Details', 'give')}
                    details={subscriptionDetails}
                />
                <Details
                    id="event-tickets-details"
                    heading={__('Event Tickets Details', 'give')}
                    details={eventTicketsDetails}
                />
                <Details
                    id="additional-details"
                    heading={__('Additional Details', 'give')}
                    details={additionalDetails}
                />
            </div>

            <div className="receipt-footer">
                {pdfReceiptLink && <Interweave content={pdfReceiptLink} />}

                <a className="donor-dashboard-link" href={donorDashboardUrl} target="_parent">
                    {__('Go to my Donor Dashboard', 'give')}
                </a>
            </div>
        </article>
    );
}
