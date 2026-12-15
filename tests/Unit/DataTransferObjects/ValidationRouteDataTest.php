<?php

namespace TestsNextGen\Unit\DataTransferObjects;

use Give\DonationForms\DataTransferObjects\ValidationRouteData;
use Give\DonationForms\Exceptions\DonationFormFieldErrorsException;
use Give\DonationForms\Models\DonationForm;
use Give\Donations\ValueObjects\DonationType;
use Give\Framework\Blocks\BlockCollection;
use Give\Framework\Blocks\BlockModel;
use Give\Framework\Exceptions\Primitives\Exception;
use Give\Framework\Http\Response\Types\JsonResponse;
use Give\PaymentGateways\Gateways\TestGateway\TestGateway;
use Give\Subscriptions\ValueObjects\SubscriptionPeriod;
use Give\Tests\TestCase;
use Give\Tests\TestTraits\RefreshDatabase;

/**
 * @since 3.0.0
 */
class ValidationRouteDataTest extends TestCase
{
    use RefreshDatabase;

    public function testLoggedInDonorCannotValidateAnotherEmail(): void
    {
        $userId = self::factory()->user->create(['role' => 'subscriber']);
        $donor = \Give\Donors\Models\Donor::factory()->create([
            'userId' => $userId,
            'email' => 'primary@example.org',
            'additionalEmails' => ['additional@example.org'],
        ]);
        $form = DonationForm::factory()->create();
        wp_set_current_user($userId);

        try {
            foreach (['unused@example.org', 'additional@example.org'] as $email) {
                try {
                    ValidationRouteData::fromRequest(['formId' => $form->id, 'email' => $email])->validate();
                    $this->fail('Expected an email validation error.');
                } catch (DonationFormFieldErrorsException $exception) {
                    $this->assertNotEmpty($exception->getError()->get_error_messages('email'));
                }
            }
            $this->assertEquals($donor->additionalEmails, \Give\Donors\Models\Donor::find($donor->id)->additionalEmails);
        } finally {
            wp_set_current_user(0);
        }
    }

    public function testLoggedInDonorCanValidatePrimaryEmail(): void
    {
        $userId = self::factory()->user->create(['role' => 'subscriber', 'user_email' => 'wp@example.org']);
        \Give\Donors\Models\Donor::factory()->create(['userId' => $userId, 'email' => 'primary@example.org']);
        $form = DonationForm::factory()->create();
        wp_set_current_user($userId);

        try {
            $response = ValidationRouteData::fromRequest([
                'formId' => $form->id,
                'email' => 'PRIMARY@example.org',
            ])->validate();
            $this->assertValidResponse($response);
            $emailField = $form->schema()->getNodeByName('email');
            $this->assertSame('primary@example.org', $emailField->getDefaultValue());
            $this->assertTrue($emailField->isReadOnly());
            $this->assertSame('primary@example.org', \Give\DonationForms\DataTransferObjects\UserData::fromUser(get_userdata($userId))->email);
        } finally {
            wp_set_current_user(0);
        }
    }

    public function testLoggedInUserWithoutDonorUsesWordPressEmail(): void
    {
        $uniqueLogin = 'nodonor_' . wp_generate_password(8, false);
        $uniqueEmail = $uniqueLogin . '@example.com';
        $userId = wp_create_user($uniqueLogin, 'password123', $uniqueEmail);
        $this->assertIsInt($userId);
        $this->assertGreaterThan(0, $userId);

        $form = DonationForm::factory()->create();
        wp_set_current_user($userId);

        try {
            $response = ValidationRouteData::fromRequest(['formId' => $form->id, 'email' => $uniqueEmail])->validate();
            $this->assertValidResponse($response);
            $this->assertSame($uniqueEmail, $form->schema()->getNodeByName('email')->getDefaultValue());
        } finally {
            wp_set_current_user(0);
        }
    }

    /**
     * @since 3.0.0
     * @throws DonationFormFieldErrorsException
     */
    public function testValidateShouldReturnValidJsonResponse()
    {
        /** @var DonationForm $form */
        $form = DonationForm::factory()->create();

        add_filter('give_get_option_gateways', static function ($gateways) {
            return array_merge($gateways, [TestGateway::id() => true]);
        });

        add_filter('give_default_gateway', static function () {
            return TestGateway::id();
        });

        $request = [
            'formId' => $form->id,
            'gatewayId' => TestGateway::id(),
            'amount' => 100,
            'currency' => "USD",
            'firstName' => "Bill",
            'lastName' => "Murray",
            'email' => "billmurray@givewp.com",
            'formTitle' => $form->title,
            'company' => null,
            'donationType' => DonationType::SINGLE()->getValue(),
            'subscriptionFrequency' => null,
            'subscriptionPeriod' => null,
            'subscriptionInstallments' => null,
        ];

        $formData = ValidationRouteData::fromRequest($request);

        $this->assertValidResponse($formData->validate());
    }

    /**
     * The per-step validation route fires givewp_donation_form_fields_validated as an in-progress
     * (non-final) validation, so spam-protection listeners can skip it and only check the donation
     * once on final submission.
     *
     * @since 4.16.0
     *
     * @throws DonationFormFieldErrorsException
     */
    public function testValidateFiresFieldsValidatedActionAsNonFinalSubmission()
    {
        /** @var DonationForm $form */
        $form = DonationForm::factory()->create();

        add_filter('give_get_option_gateways', static function ($gateways) {
            return array_merge($gateways, [TestGateway::id() => true]);
        });

        add_filter('give_default_gateway', static function () {
            return TestGateway::id();
        });

        $isFinalSubmission = null;
        add_action(
            'givewp_donation_form_fields_validated',
            static function ($values, $isFinal = true) use (&$isFinalSubmission) {
                $isFinalSubmission = $isFinal;
            },
            10,
            2
        );

        $request = [
            'formId' => $form->id,
            'gatewayId' => TestGateway::id(),
            'amount' => 100,
            'currency' => "USD",
            'firstName' => "Bill",
            'lastName' => "Murray",
            'email' => "billmurray@givewp.com",
            'formTitle' => $form->title,
            'company' => null,
            'donationType' => DonationType::SINGLE()->getValue(),
            'subscriptionFrequency' => null,
            'subscriptionPeriod' => null,
            'subscriptionInstallments' => null,
        ];

        ValidationRouteData::fromRequest($request)->validate();

        $this->assertFalse($isFinalSubmission);
    }

    /**
     * @since 3.0.0
     * @throws DonationFormFieldErrorsException|Exception
     */
    public function testValidateShouldThrowDonationFormFieldErrorsException()
    {
        $this->expectException(DonationFormFieldErrorsException::class);

        /** @var DonationForm $form */
        $form = DonationForm::factory()->create();

        $customFieldBlockModel = BlockModel::make([
            'name' => 'givewp/section',
            'attributes' => ['title' => '', 'description' => ''],
            'innerBlocks' => [
                [
                    'name' => 'givewp/text',
                    'attributes' => [
                        'fieldName' => 'text_block_meta',
                        'title' => 'Custom Text Field',
                        'description' => '',
                        'isRequired' => true
                    ],
                ]
            ]
        ]);

        $form->blocks = BlockCollection::make(
            array_merge([$customFieldBlockModel], $form->blocks->getBlocks())
        );

        $form->save();

        $request = [
            'formId' => $form->id,
            'text_block_meta' => null
        ];

        $formData = ValidationRouteData::fromRequest($request);

        $this->assertValidResponse($formData->validate());
    }

    /**
     * @since 3.0.0
     *
     * @throws DonationFormFieldErrorsException|Exception
     */
    public function testValidateShouldReturnTrueWithRecurringOptions()
    {
        /** @var DonationForm $form */
        $form = DonationForm::factory()->create();

        add_filter('give_get_option_gateways', static function ($gateways) {
            return array_merge($gateways, [TestGateway::id() => true]);
        });

        add_filter('give_default_gateway', static function () {
            return TestGateway::id();
        });

        $customFieldBlockModel = BlockModel::make([
            'name' => 'givewp/section',
            'attributes' => ['title' => '', 'description' => ''],
            'innerBlocks' => [
                [
                    'name' => 'givewp/text',
                    'attributes' => [
                        'fieldName' => 'text_block_meta',
                        'title' => 'Custom Text Field',
                        'description' => '',
                        'isRequired' => true
                    ],
                ]
            ]
        ]);

        $amountBlockDataWithRecurringEnabled = json_decode(
            '{
                  "clientId": "8371d4c7-0e8d-4aff-a1a1-b4520f008132",
                  "name": "givewp/section",
                  "isValid": true,
                  "attributes": {
                    "title": "How much would you like to donate today?",
                    "description": "All donations directly impact our organization and help us further our mission."
                  },
                  "innerBlocks": [
                    {
                      "clientId": "bddaa0ea-29bf-4143-b62d-aae3396e9b0f",
                      "name": "givewp/donation-amount",
                      "isValid": true,
                      "attributes": {
                        "label": "Donation Amount",
                        "levels": [
                          {"value": "10"},
                          {"value": "25"},
                          {"value": "50"},
                          {"value": "100"},
                          {"value": "250"},
                          {"value": "500"}
                        ],
                        "priceOption": "multi",
                        "setPrice": "100",
                        "customAmount": "true",
                        "customAmountMin": 1,
                        "recurringBillingPeriodOptions": [
                          "month"
                        ],
                        "recurringBillingPeriod": "month",
                        "recurringBillingInterval": 1,
                        "recurringDonationChoice": "admin",
                        "recurringEnabled": true,
                        "recurringLengthOfTime": "0",
                        "recurringOptInDefaultBillingPeriod": "month",
                        "lock": {
                          "remove": true
                        }
                      },
                      "innerBlocks": []
                    }
                  ]
                }',
            true
        );

        $amountBlock = BlockModel::make($amountBlockDataWithRecurringEnabled);

        $modifiedFormBlocks = $form->blocks->getBlocks();
        unset($modifiedFormBlocks[0]);

        $blocks = array_merge(
            [
                $amountBlock,
                $customFieldBlockModel,
            ],
            $modifiedFormBlocks
        );

        $form->blocks = BlockCollection::make($blocks);

        $form->save();

        $request = [
            'formId' => $form->id,
            'gatewayId' => TestGateway::id(),
            'amount' => 100,
            'currency' => "USD",
            'firstName' => "Bill",
            'lastName' => "Murray",
            'email' => "billmurray@givewp.com",
            'formTitle' => $form->title,
            'company' => null,
            'text_block_meta' => 'text block meta value',
            'donationType' => DonationType::SUBSCRIPTION()->getValue(),
            'subscriptionFrequency' => 1,
            'subscriptionPeriod' => SubscriptionPeriod::MONTH()->getValue(),
            'subscriptionInstallments' => 0,
        ];

        $formData = ValidationRouteData::fromRequest($request);

        $this->assertValidResponse($formData->validate());
    }

    /**
     * Compares the status and body only. A whole-response comparison also compares the Date header, which
     * fails when the two responses are built in different seconds.
     *
     * @since 4.21.0
     */
    private function assertValidResponse($response): void
    {
        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(['valid' => true], $response->getData(true));
    }
}
