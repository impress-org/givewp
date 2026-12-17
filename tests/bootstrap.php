<?php

use Give\Tests\Framework\TestHooks;
use Give\Tests\TestEnvironment;

const WP_CONTENT_DIR = __DIR__;

/*
 * Define ABSPATH before vendor/autoload.php so autoloaded functions files guarded by
 * ABSPATH checks can load during test bootstrap.
 */
if (!defined('ABSPATH')) {
    define('ABSPATH', __DIR__ . '/../vendor/wordpress/wordpress/src/');
}

require __DIR__ . '/../vendor/autoload.php';

$testEnvironment = new TestEnvironment();

// check if a required `wp-tests-config.php` is present
if (!$testEnvironment->hasConfig()) {
    die('wp-tests-config.php not found');
}

// get the current test environment (wp-env, Local or Workflow)
$currentTestEnvironment = $testEnvironment->current();

// define for use in WP bootstrap file
define('WP_TESTS_CONFIG_FILE_PATH', $currentTestEnvironment->config());

// temporary while event tickets is in beta
if (!defined('GIVE_FEATURE_ENABLE_EVENT_TICKETS')){
    define('GIVE_FEATURE_ENABLE_EVENT_TICKETS', true);
}

// Without this constant, _give_die_handler() calls die() instead of returning a die
// handler, which ends the PHPUnit process with exit code 0 and leaves every remaining
// test unreported. Legacy suites define it individually, so define it once up front.
if (!defined('GIVE_UNIT_TESTS')) {
    define('GIVE_UNIT_TESTS', true);
}

// load GiveWP
TestHooks::addFilter('muplugins_loaded', static function () {
    /*
     * Parallel test processes share one uploads folder. On older WordPress, wp_mkdir_p() returns
     * false when another process creates the month's folder first, and wp_upload_dir() then
     * caches that error for the rest of the process, so every later upload in it fails. Create
     * the folder here, before anything uploads, and accept one another process made.
     */
    $uploadPath = wp_upload_dir(null, false)['path'];
    if (!is_dir($uploadPath) && !@mkdir($uploadPath, 0777, true) && !is_dir($uploadPath)) {
        throw new RuntimeException("Could not create the uploads folder {$uploadPath}");
    }

    require_once __DIR__ . '/../give.php';
});

// install GiveWP
TestHooks::addFilter('setup_theme', static function () {
    echo 'Installing GiveWP.....' . PHP_EOL;

    // Installing runs the batch migrations, which query Action Scheduler. It does not register
    // its tables until `init`, which is later than this, so on a fresh database every one of
    // those queries fails and prints a database error.
    ActionScheduler::store()->init();

    give()->install();

    // Give_Roles::add_caps() writes capabilities to the roles array and the database but not to
    // the WP_Role objects WordPress already built, so this process would not see them until a
    // reload. On a table prefix that has never been installed, nothing else reloads them.
    wp_roles()->for_site();
});

// Eagerly declare Harbor global function stubs so they win Harbor's
// function_exists guard in vendor-prefixed/stellarwp/harbor/src/Harbor/global-functions.php.
require_once __DIR__ . '/Unit/VendorOverrides/Harbor/harbor-stub-functions.php';

// pull in WP bootstrap file which looks for WP_TESTS_CONFIG_FILE_PATH defined above
require_once $currentTestEnvironment->bootstrap();

// Include legacy test case
require_once __DIR__ . '/includes/legacy/framework/class-give-unit-test-case.php';

// Include legacy helpers
require_once __DIR__ . '/includes/legacy/framework/helpers/shims.php';
require_once __DIR__ . '/includes/legacy/framework/helpers/class-helper-form.php';
require_once __DIR__ . '/includes/legacy/framework/helpers/class-helper-payment.php';
