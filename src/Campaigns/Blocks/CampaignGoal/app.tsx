import {createRoot} from '@wordpress/element';
import useCampaign from '../shared/hooks/useCampaign';
import App from './app/index';

export const CampaignGoalBlockApp = ({campaignId}: { campaignId: number }) => {
    const {campaign, hasResolved} = useCampaign(campaignId);

    if (!hasResolved || !campaignId) {
        return null;
    }

    return <App campaign={campaign} />;
}

/**
 * Mounts the app in each goal container that does not have one yet. A page can load this script
 * twice, once as the block's view script and once from the shortcode, and the second copy must
 * leave the first copy's roots alone.
 *
 * @since TBD Mount each container once.
 * @since 4.0.0
 */
function mountCampaignGoalBlocks() {
    document.querySelectorAll<HTMLElement>('[data-givewp-campaign-goal]').forEach((container) => {
        if (container.dataset.givewpMounted) {
            return;
        }

        container.dataset.givewpMounted = 'true';
        createRoot(container).render(<CampaignGoalBlockApp campaignId={Number(container.dataset.id)} />);
    });
}

/*
 * A copy printed in the footer without defer runs before the deferred script that registers the
 * campaign entity, and core data resolves an unregistered entity to nothing. Waiting for the DOM
 * runs it after every deferred script.
 */
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', mountCampaignGoalBlocks);
} else {
    mountCampaignGoalBlocks();
}
