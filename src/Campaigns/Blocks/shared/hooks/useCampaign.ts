import {useEntityRecord} from '@wordpress/core-data';
import {Campaign} from '@givewp/campaigns/admin/components/types';
import {toCampaignId} from '@givewp/src/Campaigns/Blocks/shared/utils/toCampaignId';

/**
 * @since 4.21.1.1 Request the campaign only for a positive integer ID.
 * @since 4.0.0
 */
export default function useCampaign(campaignId: number) {
    const id = toCampaignId(campaignId);
    const campaignData = useEntityRecord('givewp', 'campaign', id ?? undefined, {enabled: id !== null});

    return {
        campaign: {
            ...campaignData?.record as Campaign
        },
        hasResolved: campaignData?.hasResolved,
        isResolving: campaignData?.isResolving,
    };
}
