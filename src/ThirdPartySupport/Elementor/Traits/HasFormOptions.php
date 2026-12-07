<?php

namespace Give\ThirdPartySupport\Elementor\Traits;

use Exception;
use Give\Campaigns\ValueObjects\CampaignType;
use Give\Framework\Database\DB;
use Give\Framework\QueryBuilder\QueryBuilder;
use Give\Framework\QueryBuilder\WhereQueryBuilder;
use Give\Log\Log;

/**
 * Trait to get form options with campaigns
 *
 * @since 4.7.0
 */
trait HasFormOptions
{
    /**
     * Get form options with campaigns
     *
     * @since TBD List published forms without a campaign in a "No campaign" group.
     * @since 4.7.0
     */
    public function getFormOptionsWithCampaigns(): array
    {
        $campaignsWithForms = $this->getCampaignsWithForms();

		$campaignOptions = [];
		$formOptionsGroup = [];
		$campaignGroups = [];
        $formsWithoutCampaign = [];

        // Group forms by campaign
        foreach ($campaignsWithForms as $item) {
            if (empty($item->campaign_id)) {
                $formsWithoutCampaign[$item->id] = $item->title;
                continue;
            }

            if (empty($item->campaign_title)) {
                continue;
            }

			$campaignId = $item->campaign_id;
			$campaignTitle = $item->campaign_title;

			// Add to campaign options if not already added
			if (!isset($campaignOptions[$campaignId])) {
				$campaignOptions[$campaignId] = $campaignTitle;
				$campaignGroups[$campaignId] = [
					'label' => $campaignTitle,
					'options' => [],
					'campaign_id' => $campaignId,
					'defaultFormId' => $item->default_form_id ?? null,
				];
			}

			// Add form to the campaign group
			$campaignGroups[$campaignId]['options'][$item->id] = $item->title;
        }

		// Ensure default form shows first in each campaign group
		foreach ($campaignGroups as $id => $group) {
			$defaultFormId = isset($group['defaultFormId']) ? (int)$group['defaultFormId'] : null;
			$defaultKey = $defaultFormId ?: null;
			if ($defaultKey !== null && isset($group['options'][$defaultKey])) {
				$orderedOptions = [];
				$orderedOptions[$defaultKey] = $group['options'][$defaultKey];
				foreach ($group['options'] as $formKey => $label) {
					if ((string)$formKey === (string)$defaultKey) {
						continue;
					}
					$orderedOptions[$formKey] = $label;
				}
				$campaignGroups[$id]['options'] = $orderedOptions;
			}
			// Remove helper key before returning
			unset($campaignGroups[$id]['defaultFormId']);
		}

		$formOptionsGroup = array_values($campaignGroups);

        // Forms without a campaign go last, since the Donation Form widget defaults to the first group's first form
        if (!empty($formsWithoutCampaign)) {
            $formOptionsGroup[] = [
                'label' => __('No campaign', 'give'),
                'options' => $formsWithoutCampaign,
            ];
        }

        return $formOptionsGroup;
    }

    /**
     * Get flattened form options from campaigns
     *
     * @since 4.7.0
     */
    public function getFormOptions(): array
    {
        $forms = $this->getForms();

        if (empty($forms)) {
            return [];
        }

        foreach ($forms as $form) {
            $options[$form->id] = $form->title;
        }

        return $options;
    }

    /**
     * Query published forms with their campaign, if they have one
     *
     * @since TBD Include forms without a campaign, and forms whose campaign no longer exists.
     * @since 4.19.1 Send caught exceptions to the GiveWP log.
     * @since 4.7.0
     */
    public function getCampaignsWithForms(): array
    {
        try {
			$query = DB::table('posts', 'forms')
                ->select(
                    ['forms.ID', 'id'],
                    ['forms.post_title', 'title'],
					['campaigns.campaign_title', 'campaign_title'],
					['campaigns.id', 'campaign_id'],
					['campaigns.form_id', 'default_form_id']
                )
                ->leftJoin('give_campaign_forms', 'forms.ID', 'campaign_forms.form_id', 'campaign_forms')
				->leftJoin('give_campaigns', 'campaign_forms.campaign_id', 'campaigns.id', 'campaigns')
				->where('forms.post_status', 'publish')
				->where('forms.post_type', 'give_forms')
                /*
                 * Peer-to-Peer campaigns link their form through the campaign's own form_id, not give_campaign_forms,
                 * so a form with no campaign link is left out when a Peer-to-Peer campaign uses it.
                 */
                ->where(function (WhereQueryBuilder $builder) {
                    $builder
                        ->whereIsNotNull('campaign_forms.form_id')
                        ->orWhereNotIn('forms.ID', function (QueryBuilder $builder) {
                            $builder
                                ->from('give_campaigns')
                                ->select('form_id')
                                ->where('campaign_type', CampaignType::CORE, '!=');
                        });
                })
				->orderByRaw('CASE WHEN forms.ID = campaigns.form_id THEN 0 ELSE 1 END')
				->orderBy('forms.post_title', 'ASC');

            return $query->getAll();
        } catch (Exception $e) {
            Log::error('getCampaignsWithForms error: ' . $e->getMessage(), [
                'category' => 'Elementor',
                'source' => 'Elementor form options',
                'exception_class' => get_class($e),
            ]);
            return [];
        }
    }

    /**
     * Get forms
     *
     * @since 4.7.0
     */
    public function getForms(): array
    {
        $forms = DB::table('posts')
            ->select(
                ['ID', 'id'],
                ['post_title', 'title']
            )
            ->where('post_type', 'give_forms')
            ->where('post_status', 'publish')
            ->orderBy('post_title')
            ->getAll();

        return $forms;
    }
}
