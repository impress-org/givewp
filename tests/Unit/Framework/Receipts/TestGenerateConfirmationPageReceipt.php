<?php

namespace Give\Framework\Receipts;

use Give\DonationForms\Models\DonationForm;
use Give\DonationForms\Properties\FormSettings;
use Give\Donations\Models\Donation;
use Give\Donations\ValueObjects\DonationStatus;
use Give\Framework\FieldsAPI\Text;
use Give\Framework\Receipts\Actions\GenerateConfirmationPageReceipt;
use Give\Framework\Receipts\Properties\ReceiptDetail;
use Give\Framework\Receipts\Properties\ReceiptDetailCollection;
use Give\Framework\TemplateTags\DonationTemplateTags;
use Give\Subscriptions\Models\Subscription;
use Give\Tests\TestCase;
use Give\Tests\TestTraits\RefreshDatabase;

class TestGenerateConfirmationPageReceipt extends TestCase
{
    use RefreshDatabase;

    /**
     * @since 3.0.0
     */
    public function testShouldGenerateReceiptForOneTimeDonation()
    {
        /** @var DonationForm $donationForm */
        $donationForm = DonationForm::factory()->create();

        /** @var Donation $donation */
        $donation = Donation::factory()->create([
            'formId' => $donationForm->id
        ]);

        $initialReceipt = new DonationReceipt($donation);

        $receipt = (new GenerateConfirmationPageReceipt())($initialReceipt);

        $donorDetails = new ReceiptDetailCollection([
            new ReceiptDetail(
                __('Donor Name', 'give'),
                trim("{$donation->firstName} {$donation->lastName}")
            ),
            new ReceiptDetail(
                __('Email Address', 'give'),
                $donation->email
            ),
        ]);

        $donationDetails = new ReceiptDetailCollection([
            new ReceiptDetail(
                __('Payment Status', 'give'),
                give_get_payment_statuses()[$donation->status->getValue()]
            ),
            new ReceiptDetail(
                __('Payment Method', 'give'),
                $donation->gateway()->getPaymentMethodLabel()
            ),
            new ReceiptDetail(
                __('Donation Amount', 'give'),
                ['amount' => $donation->amount->formatToDecimal()]
            ),
            new ReceiptDetail(
                __('Donation Total', 'give'),
                ['amount' => $donation->amount->formatToDecimal()]
            ),
        ]);

        $additionalDetails = new ReceiptDetailCollection();

        if ($donation->company) {
            $additionalDetails->addDetail(
                new ReceiptDetail(
                    __('Company Name', 'give'),
                    $receipt->donation->company
                )
            );
        }


        if ($donation->comment) {
            $additionalDetails->addDetail(
                new ReceiptDetail(
                    __('Comment', 'give'),
                    $receipt->donation->comment
                )
            );
        }

        if ($receipt->donation->anonymous) {
            $additionalDetails->addDetail(
                new ReceiptDetail(
                    __('Anonymous Donation', 'give'),
                    'Yes'
                )
            );
        }

        $heading = (new DonationTemplateTags($donation, $donationForm->settings->receiptHeading))->getContent();
        $description = (new DonationTemplateTags($donation, $donationForm->settings->receiptDescription))->getContent();

        $settings = [
            'heading' => $heading,
            'description' => $description,
            'currency' => $receipt->donation->amount->getCurrency()->getCode(),
            'donorDashboardUrl' => get_permalink(give_get_option('donor_dashboard_page')),
            'pdfReceiptLink' => '',
            'badge' => ['variant' => 'success', 'label' => 'Success!'],
        ];

        $this->assertSame(
            $receipt->toArray(),
            [
                'settings' => $settings,
                'donorDetails' => $donorDetails->toArray(),
                'donationDetails' => $donationDetails->toArray(),
                'eventTicketsDetails' => [],
                'subscriptionDetails' => [],
                'additionalDetails' => $additionalDetails->toArray(),
            ]
        );
    }

    /**
     * @since 3.0.0
     */
    public function testShouldGenerateReceiptForRecurringDonation()
    {
        /** @var DonationForm $donationForm */
        $donationForm = DonationForm::factory()->create();

        $subscription = Subscription::factory()->createWithDonation(['donationFormId' => $donationForm->id]);
        $donation = $subscription->initialDonation();

        $initialReceipt = new DonationReceipt($donation);

        $receipt = (new GenerateConfirmationPageReceipt())($initialReceipt);

        $donorDetails = new ReceiptDetailCollection([
            new ReceiptDetail(
                __('Donor Name', 'give'),
                trim("{$donation->firstName} {$donation->lastName}")
            ),
            new ReceiptDetail(
                __('Email Address', 'give'),
                $donation->email
            ),
        ]);

        $donationDetails = new ReceiptDetailCollection([
            new ReceiptDetail(
                __('Payment Status', 'give'),
                $donation->status->label()
            ),
            new ReceiptDetail(
                __('Payment Method', 'give'),
                $donation->gateway()->getPaymentMethodLabel()
            ),
            new ReceiptDetail(
                __('Donation Amount', 'give'),
                ['amount' => $donation->amount->formatToDecimal()]
            ),
            new ReceiptDetail(
                __('Donation Total', 'give'),
                ['amount' => $donation->amount->formatToDecimal()]
            ),
        ]);

        $subscriptionAmountLabel = sprintf(
            $subscription->period->label($subscription->frequency),
            $subscription->frequency
        );

        $subscriptionDetails = new ReceiptDetailCollection([
            new ReceiptDetail(
                __('Subscription', 'give'),
                [
                    'amount' =>
                        sprintf(
                            '%s / %s',
                            $subscription->amount->formatToDecimal(),
                            $subscriptionAmountLabel
                        )
                ]
            ),
            new ReceiptDetail(
                __('Subscription Status', 'give'),
                $subscription->status->label()
            ),
            new ReceiptDetail(
                __('Renewal Date', 'give'),
                $subscription->renewsAt->format('F j, Y')
            ),
            new ReceiptDetail(
                __('Progress', 'give'),
                sprintf(
                    '%s / %s',
                    count($subscription->donations),
                    $subscription->installments > 0 ? $subscription->installments : 'Ongoing'
                )
            ),
        ]);

        $additionalDetails = new ReceiptDetailCollection();

        if ($donation->company) {
            $additionalDetails->addDetail(
                new ReceiptDetail(
                    __('Company Name', 'give'),
                    $receipt->donation->company
                )
            );
        }

        if ($donation->comment) {
            $additionalDetails->addDetail(
                new ReceiptDetail(
                    __('Comment', 'give'),
                    $receipt->donation->comment
                )
            );
        }

        if ($donation->anonymous) {
            $additionalDetails->addDetail(
                new ReceiptDetail(
                    __('Anonymous Donation', 'give'),
                    'Yes'
                )
            );
        }

        $heading = (new DonationTemplateTags($donation, $donationForm->settings->receiptHeading))->getContent();
        $description = (new DonationTemplateTags($donation, $donationForm->settings->receiptDescription))->getContent();

        $settings = [
            'heading' => $heading,
            'description' => $description,
            'currency' => $receipt->donation->amount->getCurrency()->getCode(),
            'donorDashboardUrl' => get_permalink(give_get_option('donor_dashboard_page')),
            'pdfReceiptLink' => '',
            'badge' => ['variant' => 'success', 'label' => 'Success!'],
        ];

        $this->assertSame(
            $receipt->toArray(),
            [
                'settings' => $settings,
                'donorDetails' => $donorDetails->toArray(),
                'donationDetails' => $donationDetails->toArray(),
                'eventTicketsDetails' => [],
                'subscriptionDetails' => $subscriptionDetails->toArray(),
                'additionalDetails' => $additionalDetails->toArray(),
            ]
        );
    }

    /**
     * @since TBD
     *
     * @dataProvider receiptStatusProvider
     */
    public function testShouldMatchTheReceiptToTheDonationStatus(
        string $status,
        string $badgeVariant,
        string $heading,
        bool $hasPdfLink,
        bool $keepsFormDescription
    ) {
        $addPdfLink = static function () {
            return '<a href="#">PDF</a>';
        };
        add_filter('givewp_confirmation_page_receipt_settings_pdfReceiptLink', $addPdfLink);

        $donationForm = DonationForm::factory()->create([
            'settings' => FormSettings::fromArray([
                'receiptHeading' => 'Form heading',
                'receiptDescription' => 'Form description',
            ]),
        ]);
        $donation = Donation::factory()->create([
            'formId' => $donationForm->id,
            'status' => new DonationStatus($status),
        ]);

        $settings = (new GenerateConfirmationPageReceipt())(new DonationReceipt($donation))->settings->toArray();

        $this->assertSame($badgeVariant, $settings['badge']['variant']);
        $this->assertSame($heading, $settings['heading']);
        $this->assertSame($hasPdfLink, $settings['pdfReceiptLink'] !== '');
        $this->assertSame($keepsFormDescription, $settings['description'] === 'Form description');
    }

    /**
     * @since TBD
     */
    public function receiptStatusProvider(): array
    {
        return [
            'complete' => [DonationStatus::COMPLETE, 'success', 'Form heading', true, true],
            'pending, such as offline' => [DonationStatus::PENDING, 'success', 'Form heading', true, true],
            'processing' => [DonationStatus::PROCESSING, 'processing', 'Form heading', true, true],
            'failed' => [DonationStatus::FAILED, 'failed', 'Donation Failed', false, false],
            'cancelled' => [DonationStatus::CANCELLED, 'cancelled', 'Donation Cancelled', false, false],
            'abandoned' => [DonationStatus::ABANDONED, 'cancelled', 'Donation Cancelled', false, false],
        ];
    }

    /**
     * @since TBD
     */
    public function testDefaultDescriptionShouldNotSayTheReceiptWasAlreadySent()
    {
        $description = FormSettings::fromArray([])->receiptDescription;

        $this->assertStringContainsString('once your payment is complete', $description);
    }

    /**
     * @since 4.20.0
     */
    public function testShouldOmitSubscriptionDetailsWhenSubscriptionWasDeleted()
    {
        /** @var DonationForm $donationForm */
        $donationForm = DonationForm::factory()->create();

        $subscription = Subscription::factory()->createWithDonation(['donationFormId' => $donationForm->id]);
        $donation = $subscription->initialDonation();
        $subscription->delete();

        $receipt = (new GenerateConfirmationPageReceipt())(new DonationReceipt($donation));

        $this->assertEmpty($receipt->subscriptionDetails->toArray());
    }

    /**
     * Values inserted by V3 template tags must not be parsed as legacy tags.
     *
     * @since 4.16.8
     */
    public function testDoesNotParseLegacyTagsInsertedByDonationTemplateTags()
    {
        /** @var DonationForm $donationForm */
        $donationForm = DonationForm::factory()->create([
            'settings' => FormSettings::fromArray([
                'receiptHeading' => 'Hey {first_name}',
            ]),
        ]);

        /** @var Donation $donation */
        $donation = Donation::factory()->create([
            'formId' => $donationForm->id,
            'firstName' => '{meta_donor_verify_key}',
        ]);

        Give()->donors->update($donation->donorId, ['verify_key' => 'sensitive-token']);

        $receipt = (new GenerateConfirmationPageReceipt())(new DonationReceipt($donation));

        $this->assertSame('Hey {meta_donor_verify_key}', $receipt->settings->toArray()['heading']);
    }

    /**
     * Values inserted by legacy email tags must not be parsed as legacy meta tags.
     *
     * @since 4.18.0
     */
    public function testDoesNotParseMetaTagsInsertedByLegacyNameTag()
    {
        /** @var DonationForm $donationForm */
        $donationForm = DonationForm::factory()->create([
            'settings' => FormSettings::fromArray([
                'receiptHeading' => 'Hey {name}, thanks for your donation!',
            ]),
        ]);

        /** @var Donation $donation */
        $donation = Donation::factory()->create([
            'formId' => $donationForm->id,
            'firstName' => '{meta_donor_verify_key}',
        ]);

        Give()->donors->update($donation->donorId, ['verify_key' => 'sensitive-token']);

        $receipt = (new GenerateConfirmationPageReceipt())(new DonationReceipt($donation));

        $settings = $receipt->settings->toArray();

        $this->assertStringNotContainsString('sensitive-token', $settings['heading']);
        $this->assertStringNotContainsString('sensitive-token', $settings['description']);
    }

    /**
     * Access-link email tags do not generate a link on the confirmation page.
     *
     * @since 4.20.0
     */
    public function testAccessLinkTagDoesNotGenerateLinkOnConfirmationPage()
    {
        /** @var DonationForm $donationForm */
        $donationForm = DonationForm::factory()->create([
            'settings' => FormSettings::fromArray([
                'receiptDescription' => 'Thanks {first_name}! {donation_history_link}',
            ]),
        ]);

        /** @var Donation $donation */
        $donation = Donation::factory()->create([
            'formId' => $donationForm->id,
        ]);

        $receipt = (new GenerateConfirmationPageReceipt())(new DonationReceipt($donation));

        $settings = $receipt->settings->toArray();

        $this->assertStringNotContainsString('give_nl=', $settings['description']);
        $this->assertStringNotContainsString('give_nl=', $settings['heading']);
    }

    /**
     * Access-link email tags still generate a link while composing an email.
     *
     * @since 4.20.0
     */
    public function testAccessLinkTagGeneratesLinkDuringEmailComposition()
    {
        /** @var Donation $donation */
        $donation = Donation::factory()->create();

        $content = give_do_email_tags(
            'Thanks {first_name}! {donation_history_link}',
            [
                'payment_id' => $donation->id,
                'email_composition' => true,
            ]
        );

        $this->assertMatchesRegularExpression('/give_nl=[A-Za-z0-9]{20}/', $content);
    }

    /**
     * @since 3.3.0
     */
    public function testShouldAddCustomFieldsToAdditionalDetails(): void
    {
        $field = Text::make('favorite_color')
            ->showInAdmin()
            ->defaultValue('Blue')
            ->scope('custom_scope')
            ->showInReceipt()
            ->receiptLabel('Your favorite color:')
            ->receiptValue(static function (Text $field, $donation) {
                return $field->getDefaultValue();
            })
        ;

         add_action('givewp_donation_form_schema', static function (\Give\Framework\FieldsAPI\DonationForm $form) use ($field) {
            $form->insertAfter('email', $field);
        });

        /** @var DonationForm $donationForm */
        $donationForm = DonationForm::factory()->create();

        /** @var Donation $donation */
        $donation = Donation::factory()->create([
            'formId' => $donationForm->id
        ]);

        $initialReceipt = new DonationReceipt($donation);

        $receipt = (new GenerateConfirmationPageReceipt())($initialReceipt);

        $additionalDetails = new ReceiptDetailCollection();

        $additionalDetails->addDetail(
            new ReceiptDetail(
                __('Your favorite color:', 'give'),
                'Blue'
            )
        );

        $this->assertContains(
            $additionalDetails->toArray()[0],
            $receipt->additionalDetails->toArray()
        );
    }

    /**
     * @since 3.4.0
     */
    public function testShouldAddCustomFieldsUsingMetaKayToAdditionalDetails(): void
    {
        $field = Text::make('favoriteColor')
            ->label('Your favorite color:')
            ->defaultValue('Blue')
            ->metaKey('_favorite_color')
            ->showInReceipt()
        ;

         add_action('givewp_donation_form_schema', static function (\Give\Framework\FieldsAPI\DonationForm $form) use ($field) {
            $form->insertAfter('email', $field);
        });

        /** @var DonationForm $donationForm */
        $donationForm = DonationForm::factory()->create();

        /** @var Donation $donation */
        $donation = Donation::factory()->create([
            'formId' => $donationForm->id
        ]);

        give_update_payment_meta($donation->id, '_favorite_color', 'Blue');

        $initialReceipt = new DonationReceipt($donation);

        $receipt = (new GenerateConfirmationPageReceipt())($initialReceipt);

        $additionalDetails = new ReceiptDetailCollection();

        $additionalDetails->addDetail(
            new ReceiptDetail(
                __('Your favorite color:', 'give'),
                'Blue'
            )
        );

        $this->assertContains(
            $additionalDetails->toArray()[0],
            $receipt->additionalDetails->toArray()
        );
    }

    /**
     * @since 4.20.0
     */
    public function testFieldValueAndLabelCanBeFilteredByFieldName(): void
    {
        $field = Text::make('favoriteColor')
            ->label('Your favorite color:')
            ->defaultValue('Blue')
            ->metaKey('_favorite_color')
            ->showInReceipt();

        add_action('givewp_donation_form_schema', static function (\Give\Framework\FieldsAPI\DonationForm $form) use ($field) {
            $form->insertAfter('email', $field);
        });

        add_filter('givewp_donation_confirmation_page_field_value_for_favoriteColor', static function () {
            return 'Green';
        });

        add_filter('givewp_donation_confirmation_page_field_label_for_favoriteColor', static function () {
            return 'Color:';
        });

        /** @var DonationForm $donationForm */
        $donationForm = DonationForm::factory()->create();

        /** @var Donation $donation */
        $donation = Donation::factory()->create([
            'formId' => $donationForm->id,
        ]);

        give_update_payment_meta($donation->id, '_favorite_color', 'Blue');

        $receipt = (new GenerateConfirmationPageReceipt())(new DonationReceipt($donation));

        $expected = new ReceiptDetailCollection();
        $expected->addDetail(new ReceiptDetail('Color:', 'Green'));

        $this->assertContains($expected->toArray()[0], $receipt->additionalDetails->toArray());
    }
}
