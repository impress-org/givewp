<?php

namespace Give\DonationForms\Repositories;

use Closure;
use Give\DonationForms\Actions\ConvertDonationFormBlocksToFieldsApi;
use Give\DonationForms\DonationQuery;
use Give\DonationForms\Models\DonationForm;
use Give\DonationForms\Rules\CurrencyRule;
use Give\DonationForms\Rules\LevelAmount;
use Give\DonationForms\ValueObjects\DonationFormMetaKeys;
use Give\Donations\ValueObjects\DonationMetaKeys;
use Give\Framework\Blocks\BlockCollection;
use Give\Framework\Database\DB;
use Give\Framework\Exceptions\Primitives\Exception;
use Give\Framework\Exceptions\Primitives\InvalidArgumentException;
use Give\Framework\FieldsAPI\Amount;
use Give\Framework\FieldsAPI\DonationForm as DonationFormNode;
use Give\Framework\FieldsAPI\Exceptions\NameCollisionException;
use Give\Framework\FieldsAPI\Hidden;
use Give\Framework\FieldsAPI\Section;
use Give\Framework\Models\ModelQueryBuilder;
use Give\Framework\PaymentGateways\PaymentGateway;
use Give\Framework\PaymentGateways\PaymentGatewayRegister;
use Give\Framework\Support\Facades\DateTime\Temporal;
use Give\Helpers\Form\Utils;
use Give\Helpers\Hooks;
use Give\Log\Log;

/**
 * @since 3.0.0
 */
class DonationFormRepository
{
    /**
     * @var PaymentGatewayRegister
     */
    private $paymentGatewayRegister;

    /**
     * @since 3.0.0
     *
     * @var string[]
     */
    private $requiredProperties = [
        'status',
        'title',
        'blocks',
    ];

    /**
     * @since 3.0.0
     *
     * @param  PaymentGatewayRegister  $paymentGatewayRegister
     */
    public function __construct(PaymentGatewayRegister $paymentGatewayRegister)
    {
        $this->paymentGatewayRegister = $paymentGatewayRegister;
    }

    /**
     * Get Donation Form By ID
     *
     * @since 3.0.0
     *
     * @return DonationForm|null
     */
    public function getById(int $id)
    {
        return $this->prepareQuery()
            ->where('ID', $id)
            ->get();
    }

    /**
     * @since 4.18.0 Keep the original error as the previous exception when the write fails.
     * @since 3.7.0 Add post_excerpt to the list of fields being inserted
     * @since 3.0.0
     *
     * @return void
     * @throws Exception|InvalidArgumentException
     */
    public function insert(DonationForm $donationForm)
    {
        $this->validateProperties($donationForm);

        Hooks::doAction('givewp_donation_form_creating', $donationForm);

        $dateCreated = Temporal::withoutMicroseconds($donationForm->createdAt ?: Temporal::getCurrentDateTime());
        $dateCreatedFormatted = Temporal::getFormattedDateTime($dateCreated);

        $donationForm->settings->pageSlug = wp_unique_post_slug(
            $donationForm->settings->pageSlug ?: sanitize_title($donationForm->title),
            $donationForm->id,
            $donationForm->status->getValue(),
            'give_forms',
            0
        );

        DB::query('START TRANSACTION');

        try {
            DB::table('posts')
                ->insert([
                    'post_date' => $dateCreatedFormatted,
                    'post_date_gmt' => get_gmt_from_date($dateCreatedFormatted),
                    'post_modified' => $dateCreatedFormatted,
                    'post_modified_gmt' => get_gmt_from_date($dateCreatedFormatted),
                    'post_status' => $donationForm->status->getValue(),
                    'post_type' => 'give_forms',
                    'post_excerpt' => $donationForm->settings->formExcerpt,
                    'post_parent' => 0,
                    'post_title' => $donationForm->title,
                    'post_content' => (new BlockCollection([]))->toJson(), // @todo Repurpose as form page.
                    'post_name' => $donationForm->settings->pageSlug,
                ]);

            $donationFormId = DB::last_insert_id();

            DB::table('give_formmeta')
                ->insert([
                    'form_id' => $donationFormId,
                    'meta_key' => DonationFormMetaKeys::SETTINGS()->getValue(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Column name in an insert or update of the form meta table, not a query filter.
                    'meta_value' => $donationForm->settings->toJson(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Column name in an insert or update of the form meta table, not a query filter.
                ]);

            DB::table('give_formmeta')
                ->insert([
                    'form_id' => $donationFormId,
                    'meta_key' => DonationFormMetaKeys::FIELDS()->getValue(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Column name in an insert or update of the form meta table, not a query filter.
                    'meta_value' => $donationForm->blocks->toJson(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Column name in an insert or update of the form meta table, not a query filter.
                ]);
        } catch (Exception $exception) {
            DB::query('ROLLBACK');

            Log::error('Failed creating a donation form', compact('donationForm'));

            throw new Exception('Failed creating a donation form', 0, $exception); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- $exception is the caught Exception object chained as the $previous constructor arg, not string output.
        }

        DB::query('COMMIT');

        $donationForm->id = $donationFormId;

        $donationForm->createdAt = $dateCreated;

        if (!isset($donation->updatedAt)) {
            $donationForm->updatedAt = $donationForm->createdAt;
        }

        Hooks::doAction('givewp_donation_form_created', $donationForm);
    }

    /**
     * @since 4.18.0 Keep the original error as the previous exception when the write fails.
     * @since 3.7.0 Add post_excerpt to the list of fields being updated
     * @since 3.0.0
     *
     * @param  DonationForm  $donationForm
     *
     * @return void
     * @throws Exception|InvalidArgumentException
     */
    public function update(DonationForm $donationForm)
    {
        $this->validateProperties($donationForm);

        Hooks::doAction('givewp_donation_form_updating', $donationForm);

        $date = Temporal::getCurrentFormattedDateForDatabase();

        $donationForm->settings->pageSlug = wp_unique_post_slug(
            $donationForm->settings->pageSlug ?: sanitize_title($donationForm->title),
            $donationForm->id,
            $donationForm->status->getValue(),
            'give_forms',
            0
        );

        DB::query('START TRANSACTION');

        try {
            DB::table('posts')
                ->where('ID', $donationForm->id)
                ->update([
                    'post_modified' => $date,
                    'post_modified_gmt' => get_gmt_from_date($date),
                    'post_status' => $donationForm->status->getValue(),
                    'post_title' => $donationForm->title,
                    'post_excerpt' => $donationForm->settings->formExcerpt,
                    'post_content' => (new BlockCollection([]))->toJson(), // @todo Repurpose as form page.
                    'post_name' => $donationForm->settings->pageSlug,
                ]);

            DB::table('give_formmeta')
                ->where('form_id', $donationForm->id)
                ->where('meta_key', DonationFormMetaKeys::SETTINGS()->getValue())
                ->update([
                    'meta_value' => $donationForm->settings->toJson(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Column name in an insert or update of the form meta table, not a query filter.
                ]);


            DB::table('give_formmeta')
                ->where('form_id', $donationForm->id)
                ->where('meta_key', DonationFormMetaKeys::FIELDS()->getValue())
                ->update([
                    'meta_value' => $donationForm->blocks->toJson(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Column name in an insert or update of the form meta table, not a query filter.
                ]);
        } catch (Exception $exception) {
            DB::query('ROLLBACK');

            Log::error('Failed updating a donation form', compact('donationForm'));

            throw new Exception('Failed updating a donation form', 0, $exception); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- $exception is the caught Exception object chained as the $previous constructor arg, not string output.
        }

        DB::query('COMMIT');

        Hooks::doAction('givewp_donation_form_updated', $donationForm);
    }

    /**
     * @since 4.18.0 Keep the original error as the previous exception when the write fails.
     * @since 3.0.0
     *
     * @throws Exception
     */
    public function delete(DonationForm $donationForm): bool
    {
        DB::query('START TRANSACTION');

        Hooks::doAction('givewp_donation_form_deleting', $donationForm);

        try {
            DB::table('posts')
                ->where('id', $donationForm->id)
                ->delete();

            DB::table('give_formmeta')
                ->where('form_id', $donationForm->id)
                ->delete();
        } catch (Exception $exception) {
            DB::query('ROLLBACK');

            Log::error('Failed deleting a donation form', compact('donationForm'));

            throw new Exception('Failed deleting a donation form', 0, $exception); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- $exception is the caught Exception object chained as the $previous constructor arg, not string output.
        }

        DB::query('COMMIT');

        Hooks::doAction('givewp_donation_form_deleted', $donationForm);

        return true;
    }

    /**
     * @since 4.19.1 Escape exception message.
     * @since 3.0.0
     *
     * @param  DonationForm  $donationForm
     *
     * @return void
     */
    private function validateProperties(DonationForm $donationForm)
    {
        foreach ($this->requiredProperties as $key) {
            if (!isset($donationForm->$key)) {
                throw new InvalidArgumentException(sprintf("'%s' is required.", esc_html($key)));
            }
        }
    }

    /**
     * @since 3.12.1 Prevent returning forms without the "formBuilderSettings" and "formBuilderFields" meta keys
     * @since 3.0.0
     *
     * @return ModelQueryBuilder<DonationForm>
     */
    public function prepareQuery(): ModelQueryBuilder
    {
        $builder = new ModelQueryBuilder(DonationForm::class);

        return $builder->from('posts', 'forms')
            ->select(
                ['ID', 'id'],
                ['post_date', 'createdAt'],
                ['post_modified', 'updatedAt'],
                ['post_status', 'status'],
                ['post_title', 'title'],
                ['post_content', 'page_content'] // @todo Repurpose as form page.
            )
            ->attachMeta(
                'give_formmeta',
                'ID',
                'form_id',
                ...DonationFormMetaKeys::getColumnsForAttachMetaQuery()
            )
            ->whereIsNotNull("give_formmeta_attach_meta_settings.meta_value")
            ->whereIsNotNull("give_formmeta_attach_meta_fields.meta_value")
            ->where('post_type', 'give_forms');
    }

    /**
     * @return PaymentGateway[]
     */
    public function getEnabledPaymentGateways($formId): array
    {
        $gateways = [];

        $enabledGateways = give_get_option('gateways_v3', []);

        if (!empty($enabledGateways)) {
            foreach ($enabledGateways as $gatewayId => $enabled) {
                if (!$enabled || !$this->paymentGatewayRegister->hasPaymentGateway($gatewayId)) {
                    continue;
                }

                $gateway = $this->paymentGatewayRegister->getPaymentGateway($gatewayId);

                if (!in_array(3, $gateway->supportsFormVersions(), true)) {
                    continue;
                }

                $gateways[$gatewayId] = $gateway;
            }

            $defaultGateway = give_get_default_gateway($formId, 3);

            if (array_key_exists($defaultGateway, $gateways)) {
                $gateways = array_merge([$defaultGateway => $gateways[$defaultGateway]], $gateways);
            }
        }

        return apply_filters('givewp_donation_form_enabled_gateways', $gateways, $formId);
    }

    /**
     * @since 3.0.0
     */
    public function getDefaultEnabledGatewayId(int $formId): string
    {
        $gateways = $this->getEnabledPaymentGateways($formId);

        return !empty($gateways) ? current($gateways)::id() : '';
    }

    /**
     * @since 3.0.0
     */
    public function getFormDataGateways(int $formId): array
    {
        $formDataGateways = [];

        foreach ($this->getEnabledPaymentGateways($formId) as $gateway) {
            $gatewayId = $gateway::id();
            $settings = $this->getGatewayFormSettings($formId, $gateway);
            $label = give_get_gateway_checkout_label($gatewayId, 3) ?? $gateway->getPaymentMethodLabel();

            /*
             * TODO: Make gateway arrayable
             */
            $formDataGateways[] = [
                'id' => $gatewayId,
                'label' => $label,
                'supportsSubscriptions' => $gateway->supportsSubscriptions(),
                'settings' => $settings,
            ];
        }

        return $formDataGateways;
    }

    /**
     *
     * @since 3.0.0
     */
    public function getTotalNumberOfDonors(int $formId): int
    {
        return DB::table('give_donationmeta')
            ->where('meta_key', DonationMetaKeys::DONOR_ID)
            ->whereIn('donation_id', function ($builder) use ($formId) {
                $builder
                    ->select('donation_id')
                    ->from('give_donationmeta')
                    ->where('meta_key', DonationMetaKeys::FORM_ID)
                    ->where('meta_value', $formId);
            })->count('DISTINCT meta_value');
    }

    /**
     *
     * @since 3.0.0
     */
    public function getTotalNumberOfDonorsFromSubscriptions(int $formId): int
    {
        return DB::table('give_subscriptions')
            ->where('product_id', $formId)
            ->count('DISTINCT customer_id');
    }

    /**
     * @since 3.0.0
     */
    public function getTotalNumberOfDonations(int $formId): int
    {
        return (new DonationQuery)
            ->form($formId)
            ->count();
    }

    /**
     * @since 3.0.0
     */
    public function getTotalNumberOfSubscriptions(int $formId): int
    {
        return DB::table('give_subscriptions')
            ->where('product_id', $formId)
            ->count();
    }

    /**
     * @since 3.12.0 Update query to use intended amounts (without recovered fees).
     * @since 3.0.0
     */
    public function getTotalRevenue(int $formId): int
    {
        return (int) (new DonationQuery)
            ->form($formId)
            ->sumIntendedAmount();
    }

    /**
     * @since 3.0.0
     * @return int|float
     */
    public function getTotalInitialAmountFromSubscriptions(int $formId)
    {
        return DB::table('give_subscriptions')
            ->where('product_id', $formId)
            ->sum('initial_amount');
    }

    /**
     * @since TBD Convert the level amount rule's prices with the form's Currency Switcher exchange rates.
     * @since 4.19.0.1 Build the currency rule from the form's supported currencies.
     * @since 3.0.0
     * @throws NameCollisionException
     */
    public function getFormSchemaFromBlocks(int $formId, BlockCollection $blocks): DonationFormNode
    {
        try {
            [$form, $blockNodeRelationships] = (new ConvertDonationFormBlocksToFieldsApi())($blocks, $formId);
            $formNodes = $form->all();

            /** @var Section $firstSection */
            $firstSection = $form->count() ? $formNodes[0] : null;

            if ($firstSection) {
                $firstSection->append(
                    Hidden::make('formId')
                        ->defaultValue($formId)
                        ->rules(
                            'required', 'integer',
                            function ($value, Closure $fail, string $key, array $values) use ($formId) {
                                if ($value !== $formId) {
                                    $fail('Invalid donation form ID');
                                }
                            }
                        )
                );
            }
        } catch (NameCollisionException $exception) {
            throw $exception;
        } catch (Exception $exception) {
            Log::error('Failed converting donation form blocks to fields', compact('formId', 'blocks'));

            $form = new DonationFormNode('donation-form');
            $blockNodeRelationships = [];
        }

        Hooks::doAction('givewp_donation_form_schema', $form, $formId, $blockNodeRelationships);

        /** @var Hidden|null $currencyNode */
        $currencyNode = $form->getNodeByName('currency');

        if ($currencyNode) {
            $allowedCurrencies = [
                give_get_currency($formId),
                (string)$currencyNode->getDefaultValue(),
            ];

            foreach ($form->getCurrencySwitcherSettings() as $setting) {
                $allowedCurrencies[] = $setting->getId();
            }

            $currencyNode->getValidationRules()->replaceOrAppendRule(
                CurrencyRule::id(),
                new CurrencyRule(array_values(array_unique(array_filter($allowedCurrencies))))
            );
        }

        $this->applyCurrencySwitcherToLevelAmountRule($form, $formId);

        return $form;
    }

    /**
     * The level amount rule is built before Currency Switcher adds its settings to the form, so it is replaced
     * here with a copy that knows the exchange rates. Nothing is added when the amount has no such rule, or when the form offers a single currency, whose
     * level prices the form shows unconverted.
     *
     * @since TBD
     */
    private function applyCurrencySwitcherToLevelAmountRule(DonationFormNode $form, int $formId): void
    {
        $settings = $form->getCurrencySwitcherSettings();

        /** @var Amount|null $amountNode */
        $amountNode = $form->getNodeByName('amount');

        // The form only converts the level prices when it offers more than one currency.
        if (count($settings) <= 1 || !$amountNode) {
            return;
        }

        $rule = $amountNode->getValidationRules()->getRule(LevelAmount::id());

        if (!$rule instanceof LevelAmount) {
            return;
        }

        $amountNode->getValidationRules()->replaceRule(
            LevelAmount::id(),
            $rule->withCurrencySwitcherSettings(give_get_currency($formId), ...$settings)
        );
    }

    /**
     * @since 3.0.3 Use isV3Form() method instead of 'post_content' to check if it's a legacy form
     * @since 3.0.0
     */
    public function isLegacyForm(int $formId): bool
    {
        return ! Utils::isV3Form($formId);
    }

    /**
     * @since 4.7.0
     */
    public function getColorSettings(DonationForm $donationForm): array
    {
        $primaryColor = $donationForm->settings->primaryColor;
        $secondaryColor = $donationForm->settings->secondaryColor;

        if ($donationForm->settings->inheritCampaignColors) {
            /** @var Campaign $campaign */
            $campaign = give()->campaigns->getByFormId($donationForm->id);

            if ($campaign) {
                $primaryColor = $campaign->primaryColor;
                $secondaryColor = $campaign->secondaryColor;
            }
        }

        return [
            'primaryColor' => $primaryColor,
            'secondaryColor' => $secondaryColor,
        ];
    }

    /**
     * Get gateway form settings and handle any exceptions.
     *
     * @since 3.0.0
     */
    private function getGatewayFormSettings(int $formId, PaymentGateway $gateway): array
    {
        if (!method_exists($gateway, 'formSettings')) {
            return [];
        }

        try {
            return $gateway->formSettings($formId);
        } catch (\Exception $exception) {
            $gatewayName = $gateway->getName();
            Log::error("Failed getting gateway ($gatewayName) form settings", [
                'formId' => $formId,
                'gateway' => $gatewayName,
                'error' => $exception->getMessage(),
            ]);

            return [];
        }
    }
}
