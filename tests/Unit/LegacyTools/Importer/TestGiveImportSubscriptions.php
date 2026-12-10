<?php

namespace Give\Tests\Unit\LegacyTools\Importer {

use Give\DonationForms\Models\DonationForm;
use Give\Donors\Models\Donor;
use Give\Subscriptions\Models\Subscription;
use Give\Tests\TestCase;
use Give_Import_Subscriptions;
use Give\Tests\TestTraits\RefreshDatabase;

class TestGiveImportSubscriptions extends TestCase
{
    use RefreshDatabase;

    /**
     * @inheritDoc
     */
    public function setUp(): void
    {
        require_once \GIVE_PLUGIN_DIR . 'includes/admin/setting-page-functions.php';
        require_once \GIVE_PLUGIN_DIR . 'includes/admin/tools/import/class-give-import-subscriptions.php';
        require_once \GIVE_PLUGIN_DIR . 'includes/admin/import-functions.php';

        parent::setUp();
    }

    /**
     * @inheritDoc
     */
    public function tearDown(): void
    {
        parent::tearDown();
        // Reset globals modified in tests
        unset($_REQUEST['mapto'], $_REQUEST['step']);
    }

    /**
     * @since 4.11.0
     */
    public function testRequiredFieldsValidationPassesAndFails(): void
    {
        $importer = \Give_Import_Subscriptions::get_instance();

        // Missing required field should fail
        $_REQUEST['mapto'] = [ 'form_id', 'period', 'frequency', 'amount', 'status' ];
        $this->assertFalse($importer->check_for_dropdown_or_import());

        // Include all required -> passes
        $_REQUEST['mapto'] = [ 'form_id', 'donor_id', 'period', 'frequency', 'amount', 'status' ];
        $this->assertTrue($importer->check_for_dropdown_or_import());
    }

    /**
     * @since 4.11.0
     * @return void
     */
    public function testDropdownAutoselectsSnakeCaseHeaders(): void
    {
        $importer = \Give_Import_Subscriptions::get_instance();
        $options = \Give_Import_Subscriptions::get_instance()->get_subscription_options();

        // form_id should auto-select form_id
        $selectedOptions = [];
        ob_start();
        $importer->get_dropdown_option_html($options, '', 'form_id', $selectedOptions);
        $html = ob_get_clean();
        $this->assertStringContainsString('value="form_id" selected', $html);

        // fee_amount_recovered should auto-select fee_amount_recovered
        $selectedOptions = [];
        ob_start();
        $importer->get_dropdown_option_html($options, '', 'fee_amount_recovered', $selectedOptions);
        $html = ob_get_clean();
        $this->assertStringContainsString('value="fee_amount_recovered" selected', $html);
    }

    /**
     * @since 4.11.0
     */
    public function testDropdownAutoselectsNormalizedHeaders(): void
    {
        $importer = \Give_Import_Subscriptions::get_instance();
        $options = \Give_Import_Subscriptions::get_instance()->get_subscription_options();

        // "Gateway Subscription ID" should match gateway_subscription_id via normalization
        $selectedOptions = [];
        ob_start();
        $importer->get_dropdown_option_html($options, '', 'Gateway Subscription ID', $selectedOptions);
        $html = ob_get_clean();
        $this->assertStringContainsString('value="gateway_subscription_id" selected', $html);
    }

    /**
     * @since 4.11.0
     */
        public function testGetStepLogicWithAndWithoutMapto(): void
    {
        $importer = \Give_Import_Subscriptions::get_instance();

        // With step=2 but missing required -> remains on step 2
        $_REQUEST['step'] = 2;
        $_REQUEST['mapto'] = [ 'form_id', 'period', 'frequency', 'amount', 'status' ];
        $this->assertSame(2, $importer->get_step());

        // With all required present -> goes to step 3
        $_REQUEST['step'] = 2;
        $_REQUEST['mapto'] = [ 'form_id', 'donor_id', 'period', 'frequency', 'amount', 'status' ];
        $this->assertSame(3, $importer->get_step());
    }

    /**
     * @since 4.11.0
     */
    public function testImportsFromCsvCreatesSubscriptions(): void
    {
        // Create a donation form using model factory
        /** @var \Give\DonationForms\Models\DonationForm $form */
        $form = \Give\DonationForms\Models\DonationForm::factory()->create();
        $formId = $form->id;

        // Build a temp CSV from fixture by injecting runtime form id
        $fixture = __DIR__ . '/fixtures/subscriptions.csv';
        $this->assertFileExists($fixture);
        $contents = file_get_contents($fixture);
        $contents = str_replace('FORM_ID', (string) $formId, $contents);
        $tmpCsv   = tempnam(sys_get_temp_dir(), 'give-sub-import-');
        file_put_contents($tmpCsv, $contents);

        // Parse CSV
        $rawData  = give_get_raw_data_from_file($tmpCsv, 1, 100, ',');
        $mainKeyArr  = give_get_raw_data_from_file($tmpCsv, 0, 1, ',');
        $mainKey  = $mainKeyArr[0];
        $rawKey   = $mainKey; // header keys for array_combine

        // Import settings
        $import_setting = [
            'delimiter'   => 'csv',
            'mode'        => 0,
            'create_user' => 0,
            'delete_csv'  => 0,
            'dry_run'     => 0,
            'raw_key'     => $rawKey,
        ];

            \Give_Import_Subscriptions::get_instance()->reset_report();

        $rowKey = 1;
        foreach ($rawData as $row) {
            $import_setting['row_key'] = $rowKey;
            \Give_Import_Subscriptions::get_instance()->import_row($rawKey, $row, $mainKey, $import_setting);
            $rowKey++;
        }

        $report = \Give_Import_Subscriptions::get_instance()->get_report();
        $this->assertNotEmpty($report);
        $this->assertArrayHasKey('create_subscription', $report);
        $this->assertGreaterThanOrEqual(1, (int) $report['create_subscription']);
        $this->assertTrue(empty($report['failed_subscription']));
    }

    /**
     * @since 4.21.0
     */
    public function testDryRunDoesNotCreateDonorsUsersOrSubscriptions(): void
    {
        /** @var DonationForm $form */
        $form = DonationForm::factory()->create();
        $email = 'dry-run-donor@example.com';
        $importer = Give_Import_Subscriptions::get_instance();
        $importer->reset_report();

        $rawKey = ['form_id', 'donor_id', 'first_name', 'last_name', 'email', 'period', 'frequency', 'amount', 'status'];
        $row = [(string) $form->id, '', 'Dry', 'Run', $email, 'month', '1', '25.00', 'active'];

        $donorCount = Donor::query()->count();
        $subscriptionCount = Subscription::query()->count();

        $result = $importer->import_row($rawKey, $row, $rawKey, [
            'dry_run' => 1,
            'create_user' => 1,
            'mode' => 0,
            'row_key' => 1,
        ]);

        $this->assertTrue($result);
        $this->assertNull(Donor::whereEmail($email));
        $this->assertFalse(get_user_by('email', $email));
        $this->assertSame($donorCount, Donor::query()->count());
        $this->assertSame($subscriptionCount, Subscription::query()->count());
        $this->assertSame(1, (int) $importer->get_report()['create_subscription']);
    }

    /**
     * @since 4.21.0
     */
    public function testDryRunWithExistingDonorEmailLeavesDonorUnchanged(): void
    {
        /** @var DonationForm $form */
        $form = DonationForm::factory()->create();
        $donor = Donor::factory()->create();
        $importer = Give_Import_Subscriptions::get_instance();
        $importer->reset_report();

        $rawKey = ['form_id', 'donor_id', 'email', 'period', 'frequency', 'amount', 'status'];
        $row = [(string) $form->id, '', $donor->email, 'month', '1', '25.00', 'active'];

        $donorCount = Donor::query()->count();

        $result = $importer->import_row($rawKey, $row, $rawKey, ['dry_run' => 1, 'mode' => 0, 'row_key' => 1]);

        $this->assertTrue($result);
        $this->assertSame($donorCount, Donor::query()->count());
    }
}

}
