<?php

declare(strict_types=1);

namespace Give\Tests\Unit\VendorOverrides\Harbor;

use Give\Tests\TestCase;
use Give\Tests\TestTraits\RefreshDatabase;

/**
 * Covers how legacy license requests are sent and how stored add-on update data is turned into
 * WordPress plugin update entries.
 *
 * @since 4.21.0.2
 */
class TestLegacyAddonUpdateData extends TestCase
{
    use RefreshDatabase;

    private const PLUGIN_PATH = 'give-example-addon/give-example-addon.php';

    /**
     * @since 4.21.0.2
     */
    public function setUp(): void
    {
        parent::setUp();

        HarborStubs::reset();

        wp_cache_set('plugins', ['' => [
            self::PLUGIN_PATH => [
                'Name' => 'Give - Example Add-on',
                'PluginURI' => 'https://givewp.com/addons/example-addon/',
                'Version' => '1.0.0',
                'Author' => 'GiveWP',
            ],
        ]], 'plugins');
    }

    /**
     * @since 4.21.0.2
     */
    public function tearDown(): void
    {
        wp_cache_delete('plugins', 'plugins');
        remove_all_filters('pre_http_request');
        HarborStubs::reset();

        parent::tearDown();
    }

    /**
     * @since 4.21.0.2
     */
    public function testDisplayFieldsAreDecodedAndOtherFieldsKept(): void
    {
        $plugin = $this->getUpdateEntry();

        $result = $this->checkUpdates($plugin);

        $this->assertSame($this->getDisplayFields(), [
            'sections' => $result['sections'],
            'banners' => $result['banners'],
            'icons' => $result['icons'],
        ]);

        foreach (array_diff_key($plugin, $this->getDisplayFields()) as $field => $value) {
            $this->assertSame($value, $result[$field], "Field {$field} should be unchanged");
        }

        $this->assertSame(self::PLUGIN_PATH, $result['plugin']);
    }

    /**
     * @since 4.21.0.2
     */
    public function testDisplayFieldsSentAsArraysAreKept(): void
    {
        $result = $this->checkUpdates(array_merge($this->getUpdateEntry(), $this->getDisplayFields()));

        $this->assertSame($this->getDisplayFields()['sections'], $result['sections']);
        $this->assertSame($this->getDisplayFields()['banners'], $result['banners']);
        $this->assertSame($this->getDisplayFields()['icons'], $result['icons']);
    }

    /**
     * @since 4.21.0.2
     */
    public function testSerializedObjectsAreNotInstantiated(): void
    {
        $object = new \stdClass();
        $object->changelog = 'value';

        $result = $this->checkUpdates(array_merge($this->getUpdateEntry(), [
            'sections' => serialize($object),
            'banners' => serialize(['high' => $object]),
            'icons' => 'a:1:{s:2:"1x";s:99:"broken";}',
        ]));

        $this->assertSame([], $result['sections']);
        $this->assertSame([], $result['banners']);
        $this->assertSame([], $result['icons']);
    }

    /**
     * @since 4.21.0.2
     */
    public function testFieldsOutsideTheDisplayFieldsAreNotDecoded(): void
    {
        $serialized = serialize(new \stdClass());

        $result = $this->checkUpdates(array_merge($this->getUpdateEntry(), [
            'name' => $serialized,
            'upgrade_notice' => serialize(['value']),
        ]));

        $this->assertSame($serialized, $result['name']);
        $this->assertSame(serialize(['value']), $result['upgrade_notice']);
    }

    /**
     * @since 4.21.0.2
     */
    public function testEntryWithoutDownloadIsStillListed(): void
    {
        $result = $this->checkUpdates(array_merge($this->getUpdateEntry(), [
            'package' => '',
            'download_link' => '',
        ]));

        $this->assertSame('', $result['package']);
    }

    /**
     * @since 4.21.0.2
     *
     * @dataProvider foreignDownloadUrlProvider
     */
    public function testEntryWithForeignDownloadUrlIsSkipped(string $field, $url): void
    {
        $transient = $this->runUpdateCheck(array_merge($this->getUpdateEntry(), [$field => $url]));

        $this->assertArrayNotHasKey(self::PLUGIN_PATH, (array)($transient->response ?? []));
        $this->assertArrayNotHasKey(self::PLUGIN_PATH, (array)($transient->no_update ?? []));
    }

    /**
     * @since 4.21.0.2
     */
    public function foreignDownloadUrlProvider(): array
    {
        return [
            'other host' => ['package', 'https://example.com/edd-sl/package_download/abc'],
            'subdomain' => ['package', 'https://downloads.givewp.com/edd-sl/package_download/abc'],
            'host suffix' => ['package', 'https://givewp.com.example.com/edd-sl/package_download/abc'],
            'plain http' => ['package', 'http://givewp.com/edd-sl/package_download/abc'],
            'userinfo' => ['package', 'https://givewp.com@example.com/edd-sl/package_download/abc'],
            'userinfo on own host' => ['package', 'https://example.com@givewp.com/edd-sl/package_download/abc'],
            'backslash userinfo' => ['package', 'https://example.com\\@givewp.com/edd-sl/package_download/abc'],
            'relative' => ['package', '//example.com/edd-sl/package_download/abc'],
            'not a string' => ['package', ['https://givewp.com/']],
            'download link' => ['download_link', 'https://example.com/edd-sl/package_download/abc'],
        ];
    }

    /**
     * @since 4.21.0.2
     */
    public function testLicenseApiRequestVerifiesTls(): void
    {
        $args = null;

        add_filter('pre_http_request', static function ($preempt, $requestArgs) use (&$args) {
            $args = $requestArgs;

            return ['response' => ['code' => 200, 'message' => 'OK'], 'body' => '{}', 'headers' => [], 'cookies' => []];
        }, 10, 2);

        \Give_License::request_license_api(['edd_action' => 'check_licenses']);

        $this->assertIsArray($args);
        $this->assertTrue($args['sslverify'], 'License API requests must verify the TLS certificate');
    }

    /**
     * @since 4.21.0.2
     */
    private function checkUpdates(array $plugin): array
    {
        $transient = $this->runUpdateCheck($plugin);

        $this->assertArrayHasKey(self::PLUGIN_PATH, $transient->response);

        $result = (array)$transient->response[self::PLUGIN_PATH];

        array_walk_recursive($result, function ($value) {
            $this->assertIsNotObject($value);
        });

        return $result;
    }

    /**
     * @since 4.21.0.2
     */
    private function runUpdateCheck(array $plugin): \stdClass
    {
        update_option('give_licenses', []);
        update_option('give_get_versions', ['give-example-addon' => $plugin]);

        return give_check_addon_updates(new \stdClass());
    }

    /**
     * Shaped like an entry of the license server's check_licenses response.
     *
     * @since 4.21.0.2
     */
    private function getUpdateEntry(): array
    {
        $fields = $this->getDisplayFields();

        return [
            'name' => 'Example Add-on',
            'new_version' => '2.0.0',
            'stable_version' => '2.0.0',
            'slug' => 'give-example-addon',
            'url' => 'https://givewp.com/addons/example-addon/?changelog=1',
            'last_updated' => '2026-11-01 10:00:00',
            'sections' => serialize($fields['sections']),
            'license_check' => '',
            'msg' => '',
            'homepage' => 'https://givewp.com/addons/example-addon/',
            'package' => 'https://givewp.com/edd-sl/package_download/MTIzNDU2Nzg5MA==',
            'download_link' => 'https://givewp.com/edd-sl/package_download/MTIzNDU2Nzg5MA==',
            'icons' => serialize($fields['icons']),
            'banners' => serialize($fields['banners']),
            'upgrade_notice' => '',
            'stable_tag' => '2.0.0',
            'license' => 'GPLv2 or later',
            'tested' => '6.8',
            'gateway_fee' => 0,
        ];
    }

    /**
     * @since 4.21.0.2
     */
    private function getDisplayFields(): array
    {
        return [
            'sections' => [
                'description' => '<p>An example add-on.</p>',
                'changelog' => '<h4>2.0.0</h4><ul><li>Handles paths like C:\\uploads\\receipts</li></ul>',
            ],
            'banners' => [
                'high' => '',
                'low' => 'https://givewp.com/wp-content/uploads/example-banner.png',
            ],
            'icons' => [
                '1x' => 'https://givewp.com/wp-content/uploads/example-icon-128.png',
                '2x' => 'https://givewp.com/wp-content/uploads/example-icon-256.png',
            ],
        ];
    }
}
