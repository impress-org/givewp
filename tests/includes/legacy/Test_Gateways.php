<?php

use Give\Framework\PaymentGateways\PaymentGatewayRegister;

/**
 * Class Test_Gateways
 */
class Test_Gateways extends Give_Unit_Test_Case {

	/**
	 * @var object $_simple_form
	 */
	private $_simple_form;

	/**
	 * Set it up.
	 */
	public function setUp(): void {
		parent::setUp();
		$this->_simple_form = Give_Helper_Form::create_simple_form();
	}

	/**
	 * Tear it down.
	 */


	/**
	 * Test payment gateways.
	 */
	public function test_payment_gateways() {
        $out = give_get_payment_gateways();
        $this->assertArrayHasKey('paypal', $out);
        $this->assertArrayHasKey('manual', $out);

        $this->assertEquals('PayPal Standard', $out['paypal']['admin_label']);
        $this->assertEquals('PayPal', $out['paypal']['checkout_label']);

        $this->assertEquals('Test Donation', $out['manual']['admin_label']);
        $this->assertEquals('Test Donation', $out['manual']['checkout_label']);
    }

	/**
	 * Test enabled gateways.
	 */
	public function test_enabled_gateways() {

		$give_options = give_get_settings();

		// Test that default gateways are enabled out-of-the-box.
		$default_gateways = give_get_enabled_payment_gateways();
		$this->assertArrayHasKey( 'manual', $default_gateways );
		$this->assertArrayHasKey( 'offline', $default_gateways );
		$this->assertArrayNotHasKey( 'paypal', $default_gateways ); // But, not PayPal (it's not enabled by default).

		// Enable PayPal Standard.
        $options['gateways']['paypal'] = 1;
        update_option('give_settings', array_merge($give_options, $options));
        $default_gateways = give_get_enabled_payment_gateways();
        $this->assertArrayHasKey('paypal', $default_gateways);

        // Change back to default.
        update_option('give_settings', $give_options);
    }

    /**
     * Test give_is_gateway_active
     */
    public function test_is_gateway_active()
    {
        $this->assertFalse(give_is_gateway_active('paypal'));
    }

    /**
     * Before init, give_is_gateway_active() answers from the saved settings without building the
     * gateway list, whose labels would load translations too early.
     *
     * @since 4.21.1
     */
    public function test_is_gateway_active_before_init_skips_gateway_list()
    {
        $listBuilt = false;
        $spy = static function ($gateways) use (&$listBuilt) {
            $listBuilt = true;

            return $gateways;
        };
        add_filter('give_payment_gateways', $spy);

        [$manualActive, $paypalActive] = $this->beforeInit(static function () {
            return [give_is_gateway_active('manual'), give_is_gateway_active('paypal')];
        });

        remove_filter('give_payment_gateways', $spy);

        $this->assertTrue($manualActive);
        $this->assertFalse($paypalActive);
        $this->assertFalse($listBuilt);
    }

    /**
     * Before and after init, give_is_gateway_active() gives the same answer for every registered
     * gateway and form version.
     *
     * @since 4.21.1
     */
    public function test_is_gateway_active_before_init_matches_after_init()
    {
        $settings = give_get_settings();
        $settings['gateways']['paypal'] = 1;
        $settings['gateways_v3']['offline'] = 1;
        update_option('give_settings', $settings);

        foreach ([2, 3, null] as $version) {
            foreach (array_keys(give_get_payment_gateways()) as $gatewayId) {
                $this->assertSame(
                    give_is_gateway_active($gatewayId, $version),
                    $this->beforeInit(static function () use ($gatewayId, $version) {
                        return give_is_gateway_active($gatewayId, $version);
                    }),
                    "Gateway {$gatewayId}, version " . var_export($version, true)
                );
            }
        }
    }

    /**
     * With no saved v2 gateways, the check before init falls back to the same default gateway as
     * after init, and the v3 settings get no default.
     *
     * @since 4.21.1
     */
    public function test_is_gateway_active_before_init_defaults_when_no_gateways_saved()
    {
        $settings = give_get_settings();
        unset($settings['gateways'], $settings['gateways_v3']);
        update_option('give_settings', $settings);

        $this->assertTrue(give_is_gateway_active('manual'));
        $this->assertTrue($this->beforeInit(static function () {
            return give_is_gateway_active('manual');
        }));
        $this->assertFalse($this->beforeInit(static function () {
            return give_is_gateway_active('manual', 3);
        }));
        $this->assertFalse($this->beforeInit(static function () {
            return give_is_gateway_active('offline');
        }));
    }

    /**
     * The give_is_gateway_active filter applies before init too.
     *
     * @since 4.21.1
     */
    public function test_is_gateway_active_before_init_applies_filter()
    {
        $forceActive = static function ($isActive, $gatewayId) {
            return $gatewayId === 'paypal' ? true : $isActive;
        };
        add_filter('give_is_gateway_active', $forceActive, 10, 2);

        $paypalActive = $this->beforeInit(static function () {
            return give_is_gateway_active('paypal');
        });

        remove_filter('give_is_gateway_active', $forceActive);

        $this->assertTrue($paypalActive);
    }

    /**
     * After init, give_enabled_payment_gateways filters still decide whether a gateway is active.
     *
     * @since 4.21.1
     */
    public function test_is_gateway_active_after_init_applies_enabled_gateways_filter()
    {
        $removeManual = static function ($gateways) {
            unset($gateways['manual']);

            return $gateways;
        };
        add_filter('give_enabled_payment_gateways', $removeManual);

        $manualActive = give_is_gateway_active('manual');

        remove_filter('give_enabled_payment_gateways', $removeManual);

        $this->assertFalse($manualActive);
        $this->assertTrue(give_is_gateway_active('manual'));
    }

    /**
     * Early on init, before the gateways are registered, give_is_gateway_active() answers from the
     * saved settings, where the gateway list would still be empty. The offline donation emails set
     * their default status then, on init -1.
     *
     * @since TBD
     */
    public function test_is_gateway_active_on_init_before_gateways_are_registered()
    {
        $settings = give_get_settings();
        $settings['gateways']['offline'] = 1;
        update_option('give_settings', $settings);

        $offlineActive = $this->beforeGatewaysAreRegistered(static function () {
            return give_is_gateway_active('offline');
        });

        $this->assertTrue($offlineActive);
        $this->assertTrue(give_is_gateway_active('offline'));
    }

    /**
     * The offline donation emails read their default status on init -1, before the gateways are
     * registered, and start enabled while the Offline Donations gateway is turned on.
     *
     * @since TBD
     */
    public function test_offline_emails_default_to_enabled_before_gateways_are_registered()
    {
        $settings = give_get_settings();
        $settings['gateways']['offline'] = 1;
        update_option('give_settings', $settings);

        $emails = [
            Give_New_Offline_Donation_Email::get_instance(),
            Give_Offline_Donation_Instruction_Email::get_instance(),
        ];

        $this->beforeGatewaysAreRegistered(static function () use ($emails) {
            foreach ($emails as $email) {
                $email->init();
            }
        });

        foreach ($emails as $email) {
            $this->assertSame('enabled', $email->config['notification_status'], $email->config['id']);
        }
    }

    /**
     * Runs the callback as if init had not fired yet.
     *
     * @since TBD Also run it before the gateways are registered.
     * @since 4.21.1
     *
     * @return mixed
     */
    private function beforeInit(callable $callback)
    {
        global $wp_actions;

        $initCount = $wp_actions['init'];
        unset($wp_actions['init']);

        try {
            return $this->beforeGatewaysAreRegistered($callback);
        } finally {
            $wp_actions['init'] = $initCount;
        }
    }

    /**
     * Runs the callback as if give_register_gateway had not run yet: the gateway registry is empty, so
     * the gateway list would be too.
     *
     * @since TBD
     *
     * @return mixed
     */
    private function beforeGatewaysAreRegistered(callable $callback)
    {
        global $wp_filters;

        $registerCount = $wp_filters['give_register_gateway'] ?? null;
        unset($wp_filters['give_register_gateway']);

        $registry = give(PaymentGatewayRegister::class);
        give()->instance(PaymentGatewayRegister::class, new PaymentGatewayRegister());

        try {
            return $callback();
        } finally {
            give()->instance(PaymentGatewayRegister::class, $registry);

            if ($registerCount !== null) {
                $wp_filters['give_register_gateway'] = $registerCount;
            }
        }
    }

    /**
     * A request-supplied gateways array must never enable a gateway the admin disabled.
     *
     * @since 4.16.3
     */
    public function test_enabled_gateways_ignore_post_request_override()
    {
        // paypal is available but disabled by default.
        $this->assertArrayNotHasKey('paypal', give_get_enabled_payment_gateways());

        $_POST['gateways']['paypal']    = 1;
        $_POST['gateways_v3']['paypal'] = 1;

        $enabled = give_get_enabled_payment_gateways();

        unset($_POST['gateways'], $_POST['gateways_v3']);

        $this->assertArrayNotHasKey('paypal', $enabled);
    }

    /**
     * The v3 gateway settings must ignore a request-supplied gateways_v3 array.
     *
     * @since 4.16.3
     */
    public function test_enabled_gateways_ignore_post_request_override_v3()
    {
        // paypal is available but disabled in the v3 gateway settings by default.
        $this->assertArrayNotHasKey('paypal', give_get_enabled_payment_gateways(null, 3));

        $_POST['gateways_v3']['paypal'] = 1;

        $enabled = give_get_enabled_payment_gateways(null, 3);

        unset($_POST['gateways_v3']);

        $this->assertArrayNotHasKey('paypal', $enabled);
    }

    /**
     * give_is_gateway_active() must not be fooled by a request-supplied gateways array.
     *
     * @since 4.16.3
     */
    public function test_is_gateway_active_ignores_post_request_override()
    {
        $_POST['gateways']['paypal'] = 1;

        $active = give_is_gateway_active('paypal');

        unset($_POST['gateways']);

        $this->assertFalse($active);
    }

    /**
     * give_is_gateway_active() must ignore a request-supplied gateways_v3 array for v3 forms.
     *
     * @since 4.16.3
     */
    public function test_is_gateway_active_ignores_post_request_override_v3()
    {
        $_POST['gateways_v3']['paypal'] = 1;

        $active = give_is_gateway_active('paypal', 3);

        unset($_POST['gateways_v3']);

        $this->assertFalse($active);
    }

    /**
     * Gateway display order must come from saved settings, not a request-supplied array.
     *
     * @since 4.16.3
     */
    public function test_ordered_gateways_ignore_post_request_override()
    {
        $give_options = give_get_settings();

        // Saved order: manual, then paypal.
        give_update_option('gateways', ['manual' => 1, 'paypal' => 1]);

        $gateways = [
            'paypal' => ['admin_label' => 'PayPal Standard'],
            'manual' => ['admin_label' => 'Test Donation'],
        ];

        // Attacker POST tries the opposite order.
        $_POST['gateways'] = ['paypal' => 1, 'manual' => 1];

        $orderedKeys = array_keys(give_get_ordered_payment_gateways($gateways, 2));

        unset($_POST['gateways']);
        update_option('give_settings', $give_options);

        /*
         * Order reflects the saved option (reversed internally, manual pulled to front),
         * and is unaffected by the POST payload.
         */
        $this->assertSame(['manual', 'paypal'], $orderedKeys);
    }

    /**
     * v3 gateway display order must come from saved settings, not a request-supplied array.
     *
     * @since 4.16.3
     */
    public function test_ordered_gateways_ignore_post_request_override_v3()
    {
        $give_options = give_get_settings();

        // Saved v3 order: manual, then paypal.
        give_update_option('gateways_v3', ['manual' => 1, 'paypal' => 1]);

        $gateways = [
            'paypal' => ['admin_label' => 'PayPal Standard'],
            'manual' => ['admin_label' => 'Test Donation'],
        ];

        // Attacker POST tries the opposite order.
        $_POST['gateways_v3'] = ['paypal' => 1, 'manual' => 1];

        $orderedKeys = array_keys(give_get_ordered_payment_gateways($gateways, 3));

        unset($_POST['gateways_v3']);
        update_option('give_settings', $give_options);

        /*
         * Order reflects the saved v3 option (reversed internally, manual pulled to front),
         * and is unaffected by the POST payload.
         */
        $this->assertSame(['manual', 'paypal'], $orderedKeys);
    }

    /**
     * Test give_get_default_gateway.
     */
    public function test_default_gateway()
    {
        // Manual aka "Test Payment" is default.
        $this->assertEquals('manual', give_get_default_gateway($this->_simple_form->ID));
    }

    /**
     * Test give_get_gateway_admin_label
     */
    public function test_get_gateway_admin_label()
    {
        $this->assertEquals('PayPal Standard', give_get_gateway_admin_label('paypal'));
        $this->assertEquals('Test Donation', give_get_gateway_admin_label('manual'));
    }

    /**
     * Test give_get_gateway_checkout_label
     */
    public function test_get_gateway_checkout_label()
    {
        $this->assertEquals('PayPal', give_get_gateway_checkout_label('paypal'));
        $this->assertEquals('Test Donation', give_get_gateway_checkout_label('manual'));
    }

    /**
     * Test give_get_chosen_gateway
     */
    public function test_chosen_gateway()
    {
        $this->assertEquals('manual', give_get_chosen_gateway($this->_simple_form->ID));
    }

    /**
     * @since 4.21.0
     */
    public function test_chosen_gateway_filter_receives_form_id()
    {
        $receivedFormId = null;

        $callback = static function ($gateway, $formId = null) use (&$receivedFormId) {
            $receivedFormId = $formId;

            return $gateway;
        };

        add_filter('give_chosen_gateway', $callback, 10, 2);

        give_get_chosen_gateway($this->_simple_form->ID);

        remove_filter('give_chosen_gateway', $callback, 10);

        $this->assertSame($this->_simple_form->ID, $receivedFormId);
    }

    /**
     * Test give_no_gateway_error.
     *
     * @since 2.0.7 gateway setting can be empty array but if fetch it via give function than default payment gateways will return,
     *              check this add_filter( 'give_get_option_gateways', '__give_validate_active_gateways', 10, 1 );
     */
    public function test_no_gateway_error()
    {
        $give_options = give_get_settings();

        give_update_option('gateways', array());

        give_no_gateway_error();

		$errors = (array) give_get_errors();

		$this->assertArrayNotHasKey( 'no_gateways', $errors );
		// $this->assertEquals( 'You must enable a payment gateway to use Give.', $errors['no_gateways'] );

		// Change back to default.
		update_option( 'give_settings', $give_options );

	}

}
