<?php
/**
 * Test Case to check Donation Importer functionality
 *
 * @since 2.1
 *
 * @package Give\Tests\Importer
 */


/**
 * Class Tests_Give_Import_Donations to test the donation importer functionality
 *
 * @since 2.1
 */
class Tests_Give_Import_Donations extends Give_Unit_Test_Case {

	/**
	 * Test CSV file path.
	 *
	 * @since 2.1
	 *
	 * @var string
	 */
	protected $csv_file = '';

	/**
	 * Instance of Give_Import_Donations to help test the importer
	 *
	 * @since 2.1
	 *
	 * @var array
	 */
	protected $importer_class = '';

	/**
	 * Contain raw data from files that will be imported.
	 *
	 * @since 2.1
	 *
	 * @var string
	 */
	protected $raw_data = '';

	/**
	 * Contain raw data from files that will be imported.
	 *
	 * @since 2.1
	 *
	 * @var string
	 */
	protected $raw_key = '';


	/**
	 * Importer setting.
	 *
	 * @since 2.1
	 *
	 * @var string
	 */
	protected $import_setting = '';


	/**
	 * Contain total number of row in CSV.
	 *
	 * @since 2.1
	 *
	 * @var string
	 */
	protected $total = '';

    /**
     * @since 2.23.2
     * @var string
     */
    protected $main_key = '';

	/**
	 * Set it up.
	 *
	 * @since 2.1
	 */
	public function setUp(): void
    {
		// Load import functions.
		require_once GIVE_PLUGIN_DIR . 'includes/admin/setting-page-functions.php';
		require_once GIVE_PLUGIN_DIR . 'includes/admin/import-functions.php';

		// check if import-donation file is include or not to check we are checking for a functions that is being declared in that file.
		$this->assertTrue( function_exists( 'give_save_import_donation_to_db' ) );

		require_once GIVE_PLUGIN_DIR . 'includes/admin/tools/import/class-give-import-donations.php';
		$this->assertTrue( class_exists( 'Give_Import_Donations' ) );

		$this->importer_class = Give_Import_Donations::get_instance();

		// sample CSV file
		$this->csv_file = dirname( __FILE__ ) . '/sample.csv';

		$this->raw_data = give_get_raw_data_from_file( $this->csv_file, 1, 25, ',' );

		$this->raw_key = give_get_raw_data_from_file( $this->csv_file, 0, 0, ',' );

		$this->import_setting = $this->get_import_setting();

		$this->total = $this->importer_class->get_csv_data_from_file_dir( $this->csv_file );

		parent::setUp();
	}

    /**
	 * Get CSV mapped items.
	 *
	 * @since 2.1
	 *
	 * @return array
	 */
	private function get_csv_mapped_items() {
		return array(
			'form_title',
			'amount',
			'currency',
			'form_level',
			'post_date',
			'first_name',
			'last_name',
			'company_name',
			'email',
			'mode',
			'post_status',
			'gateway',
			'notes',
			'line1',
			'line2',
			'city',
			'zip',
			'state',
			'country',
			'post_meta',
		);
	}

	/**
	 * Get import setting
	 *
	 * @since 2.1
	 *
	 * @return array
	 */
	private function get_import_setting() {

		return $import_setting = array(
			'delimiter'   => 'csv',
			'mode'        => 0,
			'create_user' => 1,
			'delete_csv'  => 0,
			'per_page'    => 25,
			'raw_key'     => $this->get_csv_mapped_items(),
		);
	}

	/**
	 * Run importer in Dry run stage
	 *
	 * @since 2.1
     * @test
	 */
	public function import_donation_in_dry_run() {
		$import_setting = $this->import_setting;

		$raw_key = $import_setting['raw_key'];

		// data from CSV
		$raw_data = $this->raw_data;

		// first add donation in dry run mode
		$import_setting['dry_run'] = 1;

		if ( ! empty( $import_setting['dry_run'] ) ) {
			$import_setting['csv_raw_data'] = $raw_data;

			$import_setting['donors_list'] = Give()->donors->get_donors(
				array(
					'number' => - 1,
					'fields' => array( 'id', 'user_id', 'email' ),
				)
			);
		}

		$current_key = 1;
		foreach ( $raw_data as $row_data ) {
			$import_setting['donation_key'] = $current_key;
			$payment_id                     = give_save_import_donation_to_db( $raw_key, $row_data, [], $import_setting );
			$current_key ++;
		}
	}

	/**
	 * Test by uploading live donation from CSV
	 *
	 * @since 2.1
	 */
	public function import_donation_in_live( $import_setting = array() ) {
		give_import_donation_report_reset();

		if ( empty( $import_setting ) ) {
			$import_setting = $this->get_import_setting();
		}

		$raw_key = $import_setting['raw_key'];

		$file_dir = $this->csv_file;

		// get the total number of rom from CSV
		$total = $this->importer_class->get_csv_data_from_file_dir( $file_dir );

		// get data from CSV
		$raw_data = give_get_raw_data_from_file( $file_dir, 1, $total, ',' );
		$main_key = give_get_raw_data_from_file( $file_dir, 0, 1, ',' );
		$main_key = $main_key[0];

		$current_key = 1;
		foreach ( $raw_data as $row_data ) {
			$import_setting['donation_key'] = $current_key;
			$payment_id                     = give_save_import_donation_to_db( $raw_key, $row_data, $main_key, $import_setting );
			$current_key ++;
		}
	}

	/**
	 * Get the total number of row from the CSV and count
	 * there are total 11 row 10 donation and 1st one is Donation key name
	 *
	 * @since 2.1
	 */
	public function test_get_csv_data_from_file_dir() {
		$this->assertEquals( 11, $this->total );
	}

	/**
	 * Test by uploading live donation from CSV
	 *
	 * @since 2.1
	 */
	public function test_for_live() {

		give_import_donation_report_reset();
		$import_setting = $this->get_import_setting();
		$raw_key        = $import_setting['raw_key'];

		$file_dir = $this->csv_file;

		// get the total number of rom from CSV
		$total = $this->importer_class->get_csv_data_from_file_dir( $file_dir );

		// get data from CSV
		$raw_data = give_get_raw_data_from_file( $file_dir, 1, $total, ',' );
		$main_key = give_get_raw_data_from_file( $file_dir, 0, 1, ',' );

		$current_key = 1;
		foreach ( $raw_data as $row_data ) {
			$import_setting['donation_key'] = $current_key;
			$payment_id                     = give_save_import_donation_to_db( $raw_key, $row_data, $main_key, $import_setting );
			$current_key ++;
		}

		$report = give_import_donation_report();

		$this->assertEquals( 10, $report['create_donor'] );
		$this->assertEquals( 5, $report['create_form'] );
		$this->assertEquals( 10, $report['create_donation'] );
		$this->assertEquals( 5, $report['duplicate_form'] );
	}

	/**
	 * To test if dry run is working or not perfectly
	 *
	 * @since 2.1
	 */
	public function test_for_dry_run() {

		parent::tearDown();

		give_import_donation_report_reset();

		$this->import_donation_in_dry_run();
		$dry_run_report = give_import_donation_report();

		$this->import_donation_in_live();
		$live_run_report = give_import_donation_report();

		// compared dry run and live run summery
		$this->assertEquals( true, serialize( $dry_run_report ) === serialize( $live_run_report ) );
	}


	/**
	 * To test to check is WP user is created
	 *
	 * @since 2.1
	 */
	public function test_to_check_wp_user_is_created() {

		give_import_donation_report_reset();

		$this->import_donation_in_live();

		$donor_data = get_user_by( 'email', 'vbranwhite0@desdev.cn' );

		$this->assertTrue( ! empty( $donor_data->ID ) );

		$donor_data = get_user_by( 'email', 'enormansell6@youtu.be' );
		$this->assertTrue( ! empty( $donor_data->ID ) );

		$donor_data = get_user_by( 'email', 'nodonorexists@youtu.be' );
		$this->assertTrue( empty( $donor_data->ID ) );
	}

	/**
	 * To test to check is donor is created
	 *
	 * @since 2.1
	 */
	public function test_to_check_donor_is_created() {

		give_import_donation_report_reset();

		$this->import_donation_in_live();

		$donor_data = new Give_Donor( 'lgraalman4@mapquest.com' );

		$this->assertTrue( ! empty( $donor_data->id ) );

		$donor_data = new Give_Donor( 'echicchelli8@thetimes.co.uk' );
		$this->assertTrue( ! empty( $donor_data->id ) );

		$donor_data = new Give_Donor( 'nodonorexists@thetimes.co.uk' );
		$this->assertTrue( empty( $donor_data->id ) );
	}

	/**
     * To test to check is donation form is created or not
     *
     * @since      2.1
     * @since 2.26.0 Replace deprecated get_page_by_title() with give_get_page_by_title().
     */
	public function test_to_check_donation_form_is_created() {

		give_import_donation_report_reset();

		$this->import_donation_in_live();

		$form = give_get_page_by_title('Make a wish Foundation', OBJECT, 'give_forms');
        $this->assertTrue(! empty($form->ID));
		$form = new Give_Donate_Form( $form->ID );
		$id   = $form->get_ID();
		$this->assertTrue( ! empty( $id ) );

        $form = give_get_page_by_title('Save the Trees', OBJECT, 'give_forms');
        $this->assertTrue(! empty($form->ID));
		$form = new Give_Donate_Form( $form->ID );
		$id   = $form->get_ID();
		$this->assertTrue( ! empty( $id ) );

        $form = give_get_page_by_title('Help a Child', OBJECT, 'give_forms');
        $this->assertTrue(! empty($form->ID));
		$form = new Give_Donate_Form( $form->ID );
		$id   = $form->get_ID();
		$this->assertTrue( ! empty( $id ) );

        $form = give_get_page_by_title('No Donation Form', OBJECT, 'give_forms');
        $this->assertTrue(empty($form->ID));
	}


	/**
	 * Test to check if donation form is created
	 *
	 * @since 2.1
	 */
	public function test_to_check_donation_is_created() {

		give_import_donation_report_reset();
		$this->import_donation_in_live();

		/* Give get all donation */
		$payments = new Give_Payments_Query(
			array(
				'number'     => - 1,
				'meta_key'   => 'donation_imported',
				'meta_value' => 'yes',
			)
		);
		$payments = $payments->get_payments();
		$this->assertEquals( 10, count( $payments ) );

		$donor_data = new Give_Donor( 'mvarga3@google.es' );
		/* Give get all donation */
		$payments = new Give_Payments_Query(
			array(
				'number' => - 1,
				'donor'  => $donor_data->id,
			)
		);
		$payments = $payments->get_payments();
		foreach ( $payments as $payment ) {
			$this->assertEquals( 105, absint( $payment->total ) );
			$this->assertEquals( 'Help a Child', $payment->form_title );
			$this->assertEquals( 'EUR', $payment->currency );
			$this->assertEquals( 'Maxim', $payment->first_name );
			$this->assertEquals( 'Varga', $payment->last_name );
			$this->assertEquals( 'GiveWP', $payment->get_meta( '_give_donation_company' ) );
			$this->assertEquals( 'mvarga3@google.es', $payment->email );
			$this->assertEquals( 'test', $payment->mode );
			$this->assertEquals( 'publish', $payment->status );
			$this->assertEquals( 'paypal', $payment->gateway );
			$this->assertEquals( '137 Killdeer Point', $payment->address['line1'] );
			$this->assertEquals( 'Oklahoma City', $payment->address['city'] );
			$this->assertEquals( '99504', $payment->address['zip'] );
			$this->assertEquals( 'OK', $payment->address['state'] );
			$this->assertEquals( 'US', $payment->address['country'] );
			$this->assertEquals( 'yes', give_get_meta( $payment->ID, 'donation_imported', true ) );
		}

		$donor_data = new Give_Donor( 'kselwin7@bandcamp.com' );
		/* Give get all donation */
		$payments = new Give_Payments_Query(
			array(
				'number' => - 1,
				'donor'  => $donor_data->id,
			)
		);
		$payments = $payments->get_payments();
		foreach ( $payments as $payment ) {
			$this->assertEquals( 226, absint( $payment->total ) );
			$this->assertEquals( 'Salvation Army', $payment->form_title );
			$this->assertEquals( 'EUR', $payment->currency );
			$this->assertEquals( 'Karine', $payment->first_name );
			$this->assertEquals( 'Selwin', $payment->last_name );
			$this->assertEquals( '', $payment->get_meta( '_give_donation_company' ) );
			$this->assertEquals( 'kselwin7@bandcamp.com', $payment->email );
			$this->assertEquals( 'live', $payment->mode );
			$this->assertEquals( 'pending', $payment->status );
			$this->assertEquals( 'paypal', $payment->gateway );
			$this->assertEquals( '3050 Fisk Crossing', $payment->address['line1'] );
			$this->assertEquals( 'Kansas City', $payment->address['city'] );
			$this->assertEquals( '99508', $payment->address['zip'] );
			$this->assertEquals( 'MO', $payment->address['state'] );
			$this->assertEquals( 'US', $payment->address['country'] );
			$this->assertEquals( 'yes', give_get_meta( $payment->ID, 'donation_imported', true ) );
		}
	}

	/**
	 * To test to check is WP user is not getting created
	 *
	 * @since 2.1
	 */
	public function test_to_check_wp_user_not_created() {

		parent::tearDown();

		give_import_donation_report_reset();

		$import_setting                = $this->get_import_setting();
		$import_setting['create_user'] = 0;

		$this->import_donation_in_live( $import_setting );

		$donor_data = get_user_by( 'email', 'vbranwhite0@desdev.cn' );

		$this->assertTrue( empty( $donor_data->ID ) );

		$donor_data = get_user_by( 'email', 'enormansell6@youtu.be' );
		$this->assertTrue( empty( $donor_data->ID ) );
	}

	/**
	 * Test that the purchase key of an imported donation is not derivable from the import time.
	 *
	 * @since 4.17.0
	 */
	public function test_imported_donation_purchase_key_is_not_derived_from_import_time() {
		give_import_donation_report_reset();

		$import_setting = $this->get_import_setting();
		$raw_key        = $import_setting['raw_key'];

		$raw_data = give_get_raw_data_from_file( $this->csv_file, 1, $this->total, ',' );
		$main_key = give_get_raw_data_from_file( $this->csv_file, 0, 1, ',' );
		$main_key = $main_key[0];

		$import_setting['donation_key'] = 1;

		$time_before = time();
		$payment_id  = give_save_import_donation_to_db( $raw_key, $raw_data[0], $main_key, $import_setting );
		$time_after  = time();

		$this->assertNotEmpty( $payment_id );

		$purchase_key = give_get_meta( $payment_id, '_give_payment_purchase_key', true );
		$this->assertNotEmpty( $purchase_key );

		// The receipt link resolves the purchase key back to the imported donation.
		$this->assertEquals( $payment_id, give_get_donation_id_by_key( $purchase_key ) );

		$this->assertFalse(
			$this->is_purchase_key_within_time_window( $purchase_key, $time_before, $time_after ),
			'The imported donation purchase key must not be derivable from the import time.'
		);

		// Control: a key generated from a wall-clock timestamp alone is found by the same window sweep.
		$control_time_before = time();
		$control_key         = strtolower( md5( uniqid() ) );
		$control_time_after  = time();

		$this->assertTrue(
			$this->is_purchase_key_within_time_window( $control_key, $control_time_before, $control_time_after ),
			'The control key generated from a timestamp must be found by the window sweep.'
		);
	}

	/**
	 * Test that donation dates written in a day/month/year site format keep their day and month,
	 * while dates in other formats still import as before.
	 *
	 * @since 4.21.0
	 */
	public function test_imported_donation_date_is_read_in_the_site_date_format() {
		update_option( 'date_format', 'd/m/Y' );
		give_import_donation_report_reset();

		$import_setting = $this->get_import_setting();
		$raw_key        = array_merge( $import_setting['raw_key'], [ 'post_time' ] );
		$main_key       = give_get_raw_data_from_file( $this->csv_file, 0, 1, ',' );
		$row            = $this->raw_data[0];

		$cases = [
			// Site format, day past the 12th.
			[ '27/10/2022', '09:15', '2022-10-27 09:15:00' ],
			// Site format, day and month both 12 or under.
			[ '10/11/2022', '14:30', '2022-11-10 14:30:00' ],
			// Not the site format: Y-m-d.
			[ '2022-03-05', '08:00', '2022-03-05 08:00:00' ],
			// Not the site format: month/day/year with a day past the 12th.
			[ '10/27/2021', '08:00', '2021-10-27 08:00:00' ],
			// Not the site format: date and time in one column, no time column.
			[ 'May 11, 2017 11:21 AM', '', '2017-05-11 11:21:00' ],
		];

		foreach ( $cases as $key => $case ) {
			list( $date, $time, $expected ) = $case;

			$row_data    = $row;
			$row_data[1] = 100 + $key;
			$row_data[4] = $date;
			$row_data[]  = $time;

			$import_setting['donation_key'] = $key + 1;

			$payment_id = give_save_import_donation_to_db( $raw_key, $row_data, $main_key[0], $import_setting );

			$this->assertNotEmpty( $payment_id, "Donation dated {$date} was not imported." );
			$this->assertEquals( $expected, get_post_field( 'post_date', $payment_id ), "Donation dated {$date}." );
		}
	}

	/**
	 * @since 4.21.0
	 */
	public function test_imported_donation_keeps_the_time_from_a_site_format_that_includes_one() {
		update_option( 'date_format', 'Y-m-d H:i:s' );
		give_import_donation_report_reset();

		$import_setting = $this->get_import_setting();
		$raw_key        = array_merge( $import_setting['raw_key'], [ 'post_time' ] );
		$main_key       = give_get_raw_data_from_file( $this->csv_file, 0, 1, ',' );

		$row_data    = $this->raw_data[0];
		$row_data[1] = 200;
		$row_data[4] = '2022-10-27 09:15:00';
		$row_data[]  = '';

		$import_setting['donation_key'] = 1;

		$payment_id = give_save_import_donation_to_db( $raw_key, $row_data, $main_key[0], $import_setting );

		$this->assertEquals( '2022-10-27 09:15:00', get_post_field( 'post_date', $payment_id ) );
	}

	/**
	 * Site formats without a year or with a time zone keep the parsing used before the site format was read.
	 *
	 * @since 4.21.0
	 */
	public function test_imported_donation_date_falls_back_for_formats_without_a_year_or_with_a_time_zone() {
		$cases = [
			[ 'F j', 'October 27' ],
			[ 'Y-m-d H:i:s P', '2022-10-27 09:15:00 +00:00' ],
		];

		foreach ( $cases as $key => $case ) {
			list( $format, $date ) = $case;

			update_option( 'date_format', $format );
			give_import_donation_report_reset();

			$import_setting = $this->get_import_setting();
			$raw_key        = array_merge( $import_setting['raw_key'], [ 'post_time' ] );
			$main_key       = give_get_raw_data_from_file( $this->csv_file, 0, 1, ',' );

			$row_data    = $this->raw_data[0];
			$row_data[1] = 300 + $key;
			$row_data[4] = $date;
			$row_data[]  = '';

			$import_setting['donation_key'] = $key + 1;

			$payment_id = give_save_import_donation_to_db( $raw_key, $row_data, $main_key[0], $import_setting );

			$this->assertEquals( mysql2date( 'Y-m-d H:i:s', $date ), get_post_field( 'post_date', $payment_id ), "Donation dated {$date} with format {$format}." );
		}
	}

	/**
	 * Check if a purchase key can be found among the keys derivable from the given wall-clock seconds.
	 *
	 * @since 4.17.0
	 *
	 * @param string $purchase_key Purchase key to look for.
	 * @param int    $second_from  First second of the window, inclusive.
	 * @param int    $second_to    Last second of the window, inclusive.
	 *
	 * @return bool
	 */
	private function is_purchase_key_within_time_window( $purchase_key, $second_from, $second_to ) {
		for ( $second = $second_from; $second <= $second_to; $second++ ) {
			// uniqid() encodes the microsecond (0–999999) in its last 5 hex characters.
			for ( $microsecond = 0; $microsecond < 1000000; $microsecond++ ) {
				if ( strtolower( md5( sprintf( '%08x%05x', $second, $microsecond ) ) ) === $purchase_key ) {
					return true;
				}
			}
		}

		return false;
	}
}
