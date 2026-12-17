<?php

namespace Give\Tests\Unit\License;

use Give\Tests\TestCase;
use Give_License;

/**
 * @since 4.21.0.2
 */
class TestLicensePluginRow extends TestCase
{
    /**
     * @since 4.21.0.2
     */
    public function testDownloadButtonLinksToLicenseServer(): void
    {
        $url = 'https://givewp.com/edd-sl/package_download/abc';

        $html = Give_License::html_plugin_row($this->getPluginRow($url));

        $this->assertStringContainsString('<a class="give-button button button-secondary button-small" href="' . esc_url($url) . '"', $html);
    }

    /**
     * @since 4.21.0.2
     *
     * @dataProvider getForeignDownloadUrls
     */
    public function testDownloadButtonIsDisabledForOtherHosts(string $url): void
    {
        $html = Give_License::html_plugin_row($this->getPluginRow($url));

        $this->assertStringNotContainsString('example.com', $html);
        $this->assertStringContainsString('<button class="give-button button button-secondary button-small" href="" disabled>', $html);
    }

    /**
     * @since 4.21.0.2
     */
    public function getForeignDownloadUrls(): array
    {
        return [
            'other host' => ['https://example.com/download.zip'],
            'host suffix' => ['https://givewp.com.example.com/download.zip'],
            'userinfo' => ['https://givewp.com@example.com/download.zip'],
        ];
    }

    /**
     * @since 4.21.0.2
     */
    private function getPluginRow(string $downloadUrl): array
    {
        return [
            'Name' => 'Give - Example Add-on',
            'Version' => '1.0.0',
            'ChangeLogSlug' => 'give-example-addon',
            'Status' => 'not installed',
            'DownloadURL' => $downloadUrl,
            'License' => [
                'license_key' => 'abc123',
                'license' => 'valid',
                'expires' => gmdate('Y-m-d H:i:s', strtotime('+1 year')),
            ],
        ];
    }
}
