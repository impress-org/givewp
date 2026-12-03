import {createRoot} from 'react-dom/client';
import DonationFormBlockApp from '.';
import {isFormFrameUrl, isHttpUrl, isSiteUrl} from '@givewp/forms/shared/EmbedFrame/embedUrl';

/**
 * @since TBD Validate every URL read from the root exactly once, in its final normalized form.
 * @since 4.17.0 hand the server-rendered skeleton inside the root to the app before React clears it.
 * @since 4.7.0
 */
export default function renderDonationForm(root) {
    const srcUrl = isHttpUrl(root.getAttribute('data-src'));

    if (!isFormFrameUrl(srcUrl)) {
        return;
    }

    const locale = root.getAttribute('data-form-locale');
    if (locale) {
        srcUrl.searchParams.set('locale', locale);
    }

    const dataSrc = srcUrl.href;
    const embedId = root.getAttribute('data-givewp-embed-id');
    const formFormat = root.getAttribute('data-form-format');
    const openFormButton = root.getAttribute('data-open-form-button');
    const formUrlParsed = isHttpUrl(root.getAttribute('data-form-url'));
    const formUrl = isSiteUrl(formUrlParsed) ? formUrlParsed.href : '';
    const formViewUrlParsed = isHttpUrl(root.getAttribute('data-form-view-url'));
    const formViewUrl = isFormFrameUrl(formViewUrlParsed) ? formViewUrlParsed.href : dataSrc;
    // The server prints the skeleton and its styles inside the root; createRoot() will empty it. A
    // root that already holds the app (Elementor re-renders) has no skeleton to hand over.
    const skeletonHtml = root.querySelector(':scope > .givewp-embed-skeleton') ? root.innerHTML : '';

    createRoot(root).render(
        <DonationFormBlockApp
            openFormButton={openFormButton}
            formFormat={formFormat}
            dataSrc={dataSrc}
            embedId={embedId}
            formUrl={formUrl}
            formViewUrl={formViewUrl}
            skeletonHtml={skeletonHtml}
        />
    );
}
