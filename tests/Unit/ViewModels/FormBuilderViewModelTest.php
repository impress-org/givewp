<?php

namespace Give\Tests\Unit\VieModels;

use Give\DonationForms\Actions\GenerateDonationFormPageUrl;
use Exception;
use Give\DonationForms\Actions\GenerateDonationFormPreviewRouteUrl;
use Give\DonationForms\Actions\GenerateExternalEmbedScriptUrl;
use Give\Campaigns\Models\Campaign;
use Give\Campaigns\Repositories\CampaignRepository;
use Give\DonationForms\Models\DonationForm;
use Give\Donations\Models\Donation;
use Give\Donations\ValueObjects\DonationMetaKeys;
use Give\Donors\Models\Donor;
use Give\Donors\ValueObjects\DonorMetaKeys;
use Give\FormBuilder\DataTransferObjects\EmailNotificationData;
use Give\FormBuilder\ValueObjects\FormBuilderRestRouteConfig;
use Give\FormBuilder\ViewModels\FormBuilderViewModel;
use Give\Framework\Database\DB;
use Give\Framework\FormDesigns\FormDesign;
use Give\Framework\FormDesigns\Registrars\FormDesignRegistrar;
use Give\Helpers\IntlTelInput;
use Give\Subscriptions\Models\Subscription;
use Give\Tests\TestCase;
use Give\Tests\TestTraits\RefreshDatabase;
use Give_License;

class FormBuilderViewModelTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @since 4.19.0
     */
    public function testGoalSourceOptionsOnlyIncludeCampaignWhenFormHasOne()
    {
        $viewModel = new FormBuilderViewModel();
        $standaloneForm = DonationForm::factory()->create();
        $campaignForm = DonationForm::factory()->create();
        $campaign = Campaign::factory()->create();
        give(CampaignRepository::class)->addCampaignForm($campaign, $campaignForm->id);

        $this->assertSame(['form'], array_column($viewModel->getGoalSourceOptions($standaloneForm->id), 'value'));
        $this->assertSame(['campaign', 'form'], array_column($viewModel->getGoalSourceOptions($campaignForm->id), 'value'));
    }

    /**
     * @since 4.19.0
     */
    public function testGoalSourceOptionsExcludeCampaignForFormLinkedOnlyByCampaignFormId()
    {
        $viewModel = new FormBuilderViewModel();
        $campaign = Campaign::factory()->create();
        $form = DonationForm::factory()->create();

        /* A Peer-to-Peer campaign links its form through give_campaigns.form_id with no give_campaign_forms row. */
        DB::table('give_campaigns')
            ->where('id', $campaign->id)
            ->update(['form_id' => $form->id]);

        $this->assertNull(Campaign::findByFormId($form->id));
        $this->assertSame(['form'], array_column($viewModel->getGoalSourceOptions($form->id), 'value'));
    }

    /**
     * @since 4.21.1.1
     */
    public function testTestEmailDefaultsDependOnWhoCanManageSettings()
    {
        $viewModel = new FormBuilderViewModel();
        $form = DonationForm::factory()->create();

        wp_set_current_user($this->factory()->user->create(['role' => 'give_manager']));
        $data = $viewModel->storageData($form->id);

        $this->assertTrue($data['canSendTestEmailToAnyAddress']);
        $this->assertSame(get_option('admin_email'), $data['emailDefaultAddress']);
        $this->assertSame(get_option('admin_email'), $data['testEmailDefaultAddress']);

        wp_set_current_user($this->factory()->user->create(['role' => 'give_worker']));
        $data = $viewModel->storageData($form->id);

        $this->assertFalse($data['canSendTestEmailToAnyAddress']);
        $this->assertSame(get_option('admin_email'), $data['emailDefaultAddress']);
        $this->assertSame(wp_get_current_user()->user_email, $data['testEmailDefaultAddress']);
    }

    /**
     * @since 4.21.1.1 Add canSendTestEmailToAnyAddress and testEmailDefaultAddress keys to the compared array
     * @since 4.17.0 Add externalEmbedScriptUrl key, naming the form, to the compared array
     * @since 3.9.0 Add support to intlTelInputSettings key in the compared array
     * @since 3.7.0 Add support to isExcerptEnabled key in the compared array
     * @since 3.2.0 Add support to nameTitlePrefixes key in the compared array
     * @since 3.0.0
     *
     * @return void
     * @throws Exception
     */
    public function testShouldReturnStorageData()
    {
        $viewModel = new FormBuilderViewModel();
        /** @var DonationForm $mockForm */
        $mockForm = DonationForm::factory()->create();
        $formId = $mockForm->id;

        $this->assertSame(
            [
                'formId' => $formId,
                'resourceURL' => rest_url(FormBuilderRestRouteConfig::NAMESPACE . '/form/' . $formId),
                'previewURL' => (new GenerateDonationFormPreviewRouteUrl())($formId),
                'externalEmbedScriptUrl' => (new GenerateExternalEmbedScriptUrl())($formId),
                'nonce' => wp_create_nonce('wp_rest'),
                'blockData' => $mockForm->blocks->toJson(),
                'settings' => $mockForm->settings->toJson(),
                'currency' => give_get_currency(),
                'formDesigns' => array_map(static function ($designClass) {
                    /** @var FormDesign $design */
                    $design = give($designClass);

                    return [
                        'id' => $design::id(),
                        'name' => $design::name(),
                        'isMultiStep' => $design->isMultiStep(),
                    ];
                }, give(FormDesignRegistrar::class)->getDesigns()),
                'formPage' => [
                    'isEnabled' => give_is_setting_enabled(give_get_option('forms_singular')),
                    // Note: Boolean values must be nested in an array to maintain boolean type, see \WP_Scripts::localize().
                    'permalink' => (new GenerateDonationFormPageUrl())($formId),
                    'rewriteSlug' => get_post_type_object('give_forms')->rewrite['slug'],
                    'baseUrl' => preg_replace('/^https?:\/\//', '', site_url()),
                ],
                'gateways' => $viewModel->getGateways(),
                'gatewaySettingsUrl' => admin_url('edit.php?post_type=give_forms&page=give-settings&tab=gateways'),
                'isRecurringEnabled' => defined('GIVE_RECURRING_VERSION') ? GIVE_RECURRING_VERSION : null,
                'recurringAddonData' => [
                    'isInstalled' => defined('GIVE_RECURRING_VERSION'),
                ],
                'formFieldManagerData' => [
                    'isInstalled' => defined('GIVE_FFM_VERSION'),
                    'isLicensed' => (Give_License::get_license_by_plugin_dirname('give-form-field-manager')['license'] ?? '') === 'valid',
                ],
                'emailTemplateTags' => $viewModel->getEmailTemplateTags(),
                'emailNotifications' => array_map(static function ($notification) {
                    return EmailNotificationData::fromLegacyNotification($notification);
                }, apply_filters('give_email_notification_options_metabox_fields', [], $formId)),
                'emailPreviewURL' => rest_url('givewp/form-builder/email-preview'),
                'emailDefaultAddress' => get_option('admin_email'),
                'testEmailDefaultAddress' => wp_get_current_user()->user_email,
                'canSendTestEmailToAnyAddress' => false,
                'disallowedFieldNames' => $this->getDisallowedFieldNames(),
                'donationConfirmationTemplateTags' => $viewModel->getDonationConfirmationPageTemplateTags(),
                'termsAndConditions' => [
                    'checkboxLabel' => give_get_option('agree_to_terms_label'),
                    'agreementText' => give_get_option('agreement_text'),
                ],
                'goalTypeOptions' => $viewModel->getGoalTypeOptions(),
                'goalSourceOptions' => $viewModel->getGoalSourceOptions($formId),
                'goalProgressOptions' => $viewModel->getGoalProgressOptions(),
                'nameTitlePrefixes' => give_get_option('title_prefixes', array_values(give_get_default_title_prefixes())),
                'isExcerptEnabled' => give_is_setting_enabled(give_get_option('forms_excerpt')),
                'intlTelInputSettings' => IntlTelInput::getSettings(),
                'campaignColors' => [
                    'primaryColor' => '',
                    'secondaryColor' => '',
                ],
                'showFormGoalNotice' => true,
                'countries' => give_get_country_list(),
            ],
            $viewModel->storageData($formId)
        );
    }

    /**
     * @since 4.3.2 Add country, state, city, zip, address1, and address2 to the disallowed field names.
     */
    private function getDisallowedFieldNames(): array
    {
        $disallowedFieldNames = array_merge(
            Donation::propertyKeys(),
            array_values(DonationMetaKeys::toArray()),
            Donor::propertyKeys(),
            array_values(DonorMetaKeys::toArray()),
            Subscription::propertyKeys(),
            [
                'fund_id',
                'login',
                'consent',
                'donation-summary',
                'country',
                'state',
                'city',
                'zip',
                'address1',
                'address2',
            ]
        );

        return array_values(array_unique($disallowedFieldNames));
    }
}
