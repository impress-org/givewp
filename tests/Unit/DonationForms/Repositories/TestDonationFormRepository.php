<?php

namespace Give\Tests\Unit\DonationForms\Repositories;

use Closure;
use Exception;
use Give\DonationForms\Factories\DonationFormFactory;
use Give\DonationForms\Models\DonationForm;
use Give\DonationForms\Repositories\DonationFormRepository;
use Give\DonationForms\Rules\CurrencyRule;
use Give\DonationForms\Rules\LevelAmount;
use Give\Donations\Models\Donation;
use Give\Donations\ValueObjects\DonationStatus;
use Give\Donors\Models\Donor;
use Give\Framework\Blocks\BlockCollection;
use Give\Framework\Blocks\BlockModel;
use Give\Framework\Database\DB;
use Give\Framework\Exceptions\Primitives\InvalidArgumentException;
use Give\Framework\FieldsAPI\DonationForm as Form;
use Give\Framework\FieldsAPI\Hidden;
use Give\Framework\FieldsAPI\Properties\DonationForm\CurrencySwitcherSetting;
use Give\Framework\FieldsAPI\Section;
use Give\Framework\FieldsAPI\Text;
use Give\Framework\Support\ValueObjects\Money;
use Give\Subscriptions\Models\Subscription;
use Give\Tests\TestCase;
use Give\Tests\Unit\DonationForms\TestTraits\HasValidationRules;
use Give\Tests\TestTraits\RefreshDatabase;

final class TestDonationFormRepository extends TestCase
{
    use RefreshDatabase;
    use HasValidationRules;

    /**
     * @var DonationFormFactory
     */
    public $modelFactory;

    /**
     * @var DonationFormRepository
     */
    public $repository;

    public function setUp(): void
    {
        parent::setUp();

        $this->modelFactory = DonationForm::factory();
        $this->repository = give(DonationFormRepository::class);
    }

    /**
     * @since 3.0.0
     *
     * @return void
     *
     * @throws Exception
     */
    public function testGetByIdShouldReturnDonationForm()
    {
        $donationForm = $this->modelFactory->create();

        $donationFormFromDatabase = $this->repository->getById($donationForm->id);

        $this->assertInstanceOf(DonationForm::class, $donationFormFromDatabase);
        $this->assertEquals($donationForm->id, $donationFormFromDatabase->id);
    }

    /**
     * @since 3.0.0
     *
     * @return void
     *
     * @throws Exception
     */
    public function testInsertShouldAddDonationFormToDatabase()
    {
        $donationForm = $this->modelFactory->make();

        $this->repository->insert($donationForm);

        /** @var DonationForm $donationFormFromDatabase */
        $donationFormFromDatabase = $this->repository->getById($donationForm->id);

        $this->assertEquals($donationForm->getAttributes(), $donationFormFromDatabase->getAttributes());
    }

    /**
     * @since 3.0.0
     *
     * @return void
     *
     * @throws Exception
     */
    public function testInsertShouldFailValidationWhenMissingKeyAndThrowException()
    {
        $this->expectException(InvalidArgumentException::class);

        $donationForm = $this->modelFactory->make([
            'title' => null,
        ]);

        $this->repository->insert($donationForm);
    }

    /**
     * @since 3.0.0
     *
     * @return void
     *
     * @throws Exception
     */
    public function testUpdateShouldFailValidationAndThrowException()
    {
        $this->expectException(InvalidArgumentException::class);

        $donationForm = $this->modelFactory->make([
            'title' => null,
        ]);

        $this->repository->update($donationForm);
    }

    /**
     * @since 3.0.0
     *
     * @return void
     *
     * @throws Exception
     */
    public function testUpdateShouldUpdateDonationFormValuesInTheDatabase()
    {
        $donationForm = $this->modelFactory->create();
        $donationForm->title = 'Updated Form Title';

        $this->repository->update($donationForm);

        /** @var DonationForm $donationFormFromDatabase */
        $donationFormFromDatabase = $this->repository->getById($donationForm->id);

        $this->assertEquals('Updated Form Title', $donationFormFromDatabase->title);
    }

    /**
     * @since 3.0.0
     *
     * @return void
     *
     * @throws Exception
     */
    public function testDeleteShouldRemoveDonationFormFromTheDatabase()
    {
        $donationForm = $this->modelFactory->create();

        $this->repository->delete($donationForm);

        $form = $this->repository->getById($donationForm->id);
        $formMeta = DB::table('give_formmeta')
            ->where('form_id', $donationForm->id)
            ->getAll();

        $this->assertNull($form);
        $this->assertEmpty($formMeta);
    }

    /**
     *
     * @since 3.0.0
     */
    public function testShouldGetTotalNumberOfDonors()
    {
        $donationForm = DonationForm::factory()->create();
        Donation::factory()->count(3)->create(['formId' => $donationForm->id]);

        $total = $this->repository->getTotalNumberOfDonors($donationForm->id);

        $this->assertSame(3, $total);
    }

    /**
     *
     * @since 3.0.0
     */
    public function testShouldGetTotalNumberOfDonations()
    {
        $donationForm = DonationForm::factory()->create();
        Donation::factory()->count(3)->create(['formId' => $donationForm->id]);

        $total = $this->repository->getTotalNumberOfDonations($donationForm->id);

        $this->assertSame(3, $total);
    }

    /**
     * TODO: Notice in this test how we need to simulate a status update on the donation to trigger the legacy listener that update '_give_form_earnings' meta.  This should be resolved up the chain in our donation repository and/or factory so we don't have to do this.
     *
     * @since 3.0.0
     */
    public function testShouldGetTotalRevenue()
    {
        $donationForm = DonationForm::factory()->create();

        /** @var Donation[] $donations */
        $donations = Donation::factory()->count(3)->create([
                'formId' => $donationForm->id,
                'amount' => Money::fromDecimal('50.00', 'USD'),
                'status' => DonationStatus::PENDING()
            ]
        );

        // simulating a donation status change from pending to complete will trigger the form to update it's '_give_form_earnings' meta
        foreach ($donations as $donation) {
            $donation->status = DonationStatus::COMPLETE();
            $donation->save();
        }

        $total = $this->repository->getTotalRevenue($donationForm->id);

        $this->assertSame(150, $total);
    }

    /**
     * @since 3.0.0
     */
    public function testShouldGetFormDataGateways()
    {
        return $this->markTestIncomplete();
    }

    /**
     * @since 3.0.0
     */
    public function testIsLegacyFormShouldReturnTrueWhenFormIsLegacy()
    {
        $legacyForm = DB::table('posts')->insert([
            'post_title' => 'Legacy Form',
            'post_type' => 'give_forms',
            'post_status' => 'publish',
        ]);

        $legacyFormId = DB::last_insert_id();

        $this->assertTrue($this->repository->isLegacyForm($legacyFormId));
    }

    /**
     * @since 3.0.0
     */
    public function testIsLegacyFormShouldReturnFalseIfNotLegacy()
    {
        // create a new form
        $form = DonationForm::factory()->create();

        $this->assertFalse($this->repository->isLegacyForm($form->id));
    }


    /**
     * @since 3.17.0 updated to disable honeypot
     * @since 3.0.0
     *
     * @return void
     * @throws Exception
     */
    public function testGetFormSchemaFromBlocksShouldReturnFormSchema()
    {
        $block = BlockModel::make([
            'clientId' => '8371d4c7-0e8d-4aff-a1a1-b4520f008132',
            'name' => 'givewp/section',
            'isValid' => true,
            'attributes' => [
                'title' => 'custom section title',
                'description' => 'custom section description',
            ],
            'innerBlocks' => [
                [
                    'clientId' => 'bddaa0ea-29bf-4143-b62d-aae3396e9b0f',
                    'name' => 'givewp/text',
                    'isValid' => true,
                    'attributes' => [
                        'fieldName' => 'givewp-custom-field-name',
                        'label' => 'GiveWP Custom Block',
                        'description' => 'GiveWP Custom Block description',
                    ],
                ],
            ],
        ]);

        $blockIndex = 1;
        $formId = 1;

        $blocks = BlockCollection::make([$block]);

        add_filter("givewp_donation_forms_honeypot_enabled", "__return_false");

        /** @var Form $formSchema */
        $formSchema = $this->repository->getFormSchemaFromBlocks($formId, $blocks);

        $form = new Form('donation-form');
        $form->defaultCurrency('USD');
        $form->append(
            Section::make('section-' . $blockIndex)
                ->label('custom section title')
                ->description('custom section description')
                ->append(
                    Text::make('givewp-custom-field-name')
                        ->label('GiveWP Custom Block')
                        ->description('GiveWP Custom Block description')
                        ->storeAsDonorMeta(false),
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
                )
        );

        $this->assertEquals($formSchema, $form);
    }

    /**
     * @since 3.0.0
     */
    public function testShouldGetTotalNumberOfSubscriptions(): void
    {
        $form = DonationForm::factory()->create();

        Subscription::factory()->count(2)->createWithDonation([
            'donationFormId' => $form->id,
        ]);

        $this->assertSame(2, $this->repository->getTotalNumberOfSubscriptions($form->id));
    }

    /**
     * @since 3.0.0
     */
    public function testShouldGetTotalNumberOfDonorsFromSubscriptions(): void
    {
        $donor1 = Donor::factory()->create();
        $donor2 = Donor::factory()->create();
        $form = DonationForm::factory()->create();

        $subscription1 = Subscription::factory()->createWithDonation([
            'donationFormId' => $form->id,
            'donorId' => $donor1->id,
        ]);

        $subscription2 = Subscription::factory()->createWithDonation([
            'donationFormId' => $form->id,
            'donorId' => $donor2->id,
        ]);

        $subscription3WithDonor2 = Subscription::factory()->createWithDonation([
            'donationFormId' => $form->id,
            'donorId' => $donor2->id,
        ]);

        $this->assertSame(2, $this->repository->getTotalNumberOfDonorsFromSubscriptions($form->id));
    }

    /**
     * @since 3.0.0
     */
    public function testShouldGetTotalRevenueFromSubscriptions(): void
    {
        $form = DonationForm::factory()->create();

        $subscription1 = Subscription::factory()->createWithDonation([
            'donationFormId' => $form->id,
        ]);

        $subscription2 = Subscription::factory()->createWithDonation([
            'donationFormId' => $form->id,
        ]);

        $amount = $subscription1->amount->add($subscription2->amount);

        $this->assertEquals($amount->formatToDecimal(), $this->repository->getTotalInitialAmountFromSubscriptions($form->id));
    }

    /**
     * @since 3.12.1
     *
     * @throws Exception
     */
    public function testShouldNotReturnDonationFormWithoutSettingsMetaKey()
    {
        $donationForm = $this->modelFactory->create();

        give()->form_meta->delete_meta($donationForm->id, 'formBuilderSettings');
        $donationFormFromDatabase = $this->repository->getById($donationForm->id);

        $this->assertNull($donationFormFromDatabase);
    }

    /**
     * @since 3.12.1
     *
     * @throws Exception
     */
    public function testShouldNotReturnDonationFormWithoutFieldsMetaKey()
    {
        $donationForm = $this->modelFactory->create();

        give()->form_meta->delete_meta($donationForm->id, 'formBuilderFields');
        $donationFormFromDatabase = $this->repository->getById($donationForm->id);

        $this->assertNull($donationFormFromDatabase);
    }

    /**
     * @since 4.19.0.1
     */
    public function testGetFormSchemaFromBlocksAllowsCurrencySwitcherCurrencies(): void
    {
        $form = DonationForm::factory()->create();

        add_filter('givewp_donation_forms_honeypot_enabled', '__return_false');

        add_action('givewp_donation_form_schema', static function (Form $schema) {
            $schema->currencySwitcherSettings(
                new CurrencySwitcherSetting('USD', 1, [], 2),
                new CurrencySwitcherSetting('EUR', 2, [], 2)
            );

            $schema->getNodeByName('currency')->defaultValue('EUR');
        });

        $schema = $form->schema();
        $rule = $schema->getNodeByName('currency')->getValidationRules()->getRule(CurrencyRule::id());

        self::assertValidationRulePassed($rule, 'EUR');
        self::assertValidationRuleFailed($rule, 'GBP');
    }

    /**
     * @since 4.19.0.1
     */
    public function testGetFormSchemaFromBlocksRejectsCurrencyNotOfferedByTheForm(): void
    {
        $form = DonationForm::factory()->create();

        add_filter('givewp_donation_forms_honeypot_enabled', '__return_false');

        $schema = $form->schema();
        $rule = $schema->getNodeByName('currency')->getValidationRules()->getRule(CurrencyRule::id());

        self::assertValidationRulePassed($rule, 'USD');
        self::assertValidationRuleFailed($rule, 'EUR');
    }

    /**
     * @since TBD
     */
    public function testGetFormSchemaFromBlocksConvertsLevelPricesWithCurrencySwitcherRates(): void
    {
        $form = $this->createMultiLevelForm();

        add_filter('givewp_donation_forms_honeypot_enabled', '__return_false');

        add_action('givewp_donation_form_schema', static function (Form $schema) {
            $schema->currencySwitcherSettings(
                new CurrencySwitcherSetting('USD', 0, [], 2),
                new CurrencySwitcherSetting('EUR', 0.92, [], 2)
            );
        });

        $rule = $form->schema()->getNodeByName('amount')->getValidationRules()->getRule(LevelAmount::id());

        self::assertValidationRulePassed($rule, '92', 'amount', ['currency' => 'EUR', 'levelId' => '3']);
        self::assertValidationRuleFailed($rule, '9.2', 'amount', ['currency' => 'EUR', 'levelId' => '3']);
        self::assertValidationRulePassed($rule, '100', 'amount', ['currency' => 'USD', 'levelId' => '3']);
    }

    /**
     * @since TBD
     */
    public function testGetFormSchemaFromBlocksKeepsBaseLevelPricesWhenOnlyOneCurrencyIsOffered(): void
    {
        $form = $this->createMultiLevelForm();

        add_filter('givewp_donation_forms_honeypot_enabled', '__return_false');

        add_action('givewp_donation_form_schema', static function (Form $schema) {
            $schema->currencySwitcherSettings(new CurrencySwitcherSetting('EUR', 0.92, [], 2));
            $schema->getNodeByName('currency')->defaultValue('EUR');
        });

        $rule = $form->schema()->getNodeByName('amount')->getValidationRules()->getRule(LevelAmount::id());

        self::assertValidationRulePassed($rule, '100', 'amount', ['currency' => 'EUR', 'levelId' => '3']);
        self::assertValidationRuleFailed($rule, '92', 'amount', ['currency' => 'EUR', 'levelId' => '3']);
    }

    /**
     * @since TBD
     */
    public function testGetFormSchemaFromBlocksKeepsBaseLevelPricesWithoutCurrencySwitcher(): void
    {
        $form = $this->createMultiLevelForm();

        add_filter('givewp_donation_forms_honeypot_enabled', '__return_false');

        $rule = $form->schema()->getNodeByName('amount')->getValidationRules()->getRule(LevelAmount::id());

        self::assertValidationRulePassed($rule, '100', 'amount', ['currency' => 'USD', 'levelId' => '3']);
        self::assertValidationRuleFailed($rule, '92', 'amount', ['currency' => 'USD', 'levelId' => '3']);
    }

    /**
     * @since TBD
     */
    private function createMultiLevelForm(): DonationForm
    {
        $form = DonationForm::factory()->create();

        $form->blocks->findByName('givewp/donation-amount')
            ->setAttribute('priceOption', 'multi')
            ->setAttribute('customAmount', false)
            ->setAttribute('levels', [['value' => 10], ['value' => 25], ['value' => 50], ['value' => 100]]);

        $form->save();

        return $form;
    }
}
