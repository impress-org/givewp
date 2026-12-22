<?php

namespace Give\Tests\Feature\Controllers;

use Exception;
use Give\DonationForms\Actions\GenerateDonationFormViewRouteUrl;
use Give\DonationForms\Blocks\DonationFormBlock\Controllers\BlockRenderController;
use Give\DonationForms\DataTransferObjects\DonateControllerData;
use Give\DonationForms\Models\DonationForm;
use Give\Tests\TestCase;
use Give\Tests\TestTraits\RefreshDatabase;
use PHPUnit\Framework\MockObject\MockBuilder;

class BlockRenderControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Asset file the embed script enqueue reads instead of the built script's modification time.
     */
    private const EMBED_ASSET_FILE = GIVE_PLUGIN_DIR . 'build/donationFormBlockApp.asset.php';

    /**
     * @var bool Whether setUp() wrote the placeholder asset file.
     */
    private $createdAssetPlaceholder = false;

    /**
     * Rendering the block enqueues the embed script, and the PHP test workflows do not run the asset build.
     * A placeholder asset file is written only when the build has not produced one.
     *
     * @since 4.20.0.2
     */
    public function setUp(): void
    {
        parent::setUp();

        if (file_exists(self::EMBED_ASSET_FILE)) {
            return;
        }

        wp_mkdir_p(dirname(self::EMBED_ASSET_FILE));
        file_put_contents(self::EMBED_ASSET_FILE, "<?php return ['dependencies' => [], 'version' => '0.0.0'];\n");
        $this->createdAssetPlaceholder = true;
    }

    /**
     * @since TBD Reset the request.
     * @since 4.20.0.2
     */
    public function tearDown(): void
    {
        $_GET = [];

        if ($this->createdAssetPlaceholder) {
            unlink(self::EMBED_ASSET_FILE);
        }

        parent::tearDown();
    }

    /**
     * @since 4.1.0
     *
     * @throws Exception
     */
    public function testMultipleEmbedsOnSamePageGenerateUniqueEmbedIds(): void
    {
        $donationForm = DonationForm::factory()->create();

        $blockRenderController = $this->createMockWithCallback(
            BlockRenderController::class,
            function (MockBuilder $mockBuilder) {
                $mockBuilder->setMethods(['loadEmbedScript']
                ); // partial mock gateway by setting methods on the mock builder
                return $mockBuilder->getMock();
            }
        );

        $render1 = $blockRenderController->render(['formId' => $donationForm->id]);
        $render2 = $blockRenderController->render(['formId' => $donationForm->id]);
        $render3 = $blockRenderController->render(['formId' => $donationForm->id]);

        $this->assertStringContainsString("data-givewp-embed-id='givewp-embed-1'", $render1);
        $this->assertStringContainsString("data-givewp-embed-id='givewp-embed-2'", $render2);
        $this->assertStringContainsString("data-givewp-embed-id='givewp-embed-3'", $render3);
    }

    /**
     * @since 4.17.0
     */
    public function testOnPageRenderPrintsTheSkeletonInsideTheRootAndTheModalDoesNot(): void
    {
        $donationForm = DonationForm::factory()->create();

        $blockRenderController = $this->createMockWithCallback(
            BlockRenderController::class,
            function (MockBuilder $mockBuilder) {
                $mockBuilder->setMethods(['loadEmbedScript']);
                return $mockBuilder->getMock();
            }
        );

        $onPage = $blockRenderController->render(['formId' => $donationForm->id, 'formFormat' => 'onpage']);
        $modal = $blockRenderController->render(['formId' => $donationForm->id, 'formFormat' => 'modal']);

        $this->assertMatchesRegularExpression(
            "/<div class='root-data-givewp-embed'[^>]*>(<style[^>]*>.*<\/style>)?\s*<div class=\"givewp-embed-skeleton givewp-embed-skeleton--classic\"/s",
            $onPage
        );
        $this->assertStringNotContainsString('givewp-embed-skeleton', $modal);
    }

    /**
     * @since 4.14.5
     *
     * @throws Exception
     */
    public function testRenderEscapesBlockAttributesInHtmlOutput(): void
    {
        $donationForm = DonationForm::factory()->create();

        $blockRenderController = $this->createMockWithCallback(
            BlockRenderController::class,
            function (MockBuilder $mockBuilder) {
                $mockBuilder->setMethods(['loadEmbedScript']);
                return $mockBuilder->getMock();
            }
        );

        $xssPayload = "' onmouseover='alert(1)' x='";
        $escapedPayload = esc_attr($xssPayload);

        $render = $blockRenderController->render([
            'formId' => $donationForm->id,
            'blockId' => $xssPayload,
            'openFormButton' => $xssPayload,
            'formFormat' => $xssPayload,
        ]);

        // The raw payload should not appear unescaped in the output
        $this->assertStringNotContainsString($xssPayload, $render);

        // The escaped version should be present in each attribute
        $this->assertStringContainsString("data-givewp-embed-id='$escapedPayload'", $render);
        $this->assertStringContainsString("data-form-format='$escapedPayload'", $render);
        $this->assertStringContainsString("data-open-form-button='$escapedPayload'", $render);
    }

    /**
     * @since 3.0.0
     */
    public function testShouldReturnIframe(): void
    {
        /** @var DonationForm $donationForm */
        $donationForm = DonationForm::factory()->create();
        $viewUrl = (new GenerateDonationFormViewRouteUrl())($donationForm->id);

        $blockRenderController = $this->createMockWithCallback(
            BlockRenderController::class,
            function (MockBuilder $mockBuilder) {
                $mockBuilder->setMethods(['loadEmbedScript']
                ); // partial mock gateway by setting methods on the mock builder
                return $mockBuilder->getMock();
            }
        );

        $this->assertSame(
            str_replace(
                "<iframe data-givewp-embed src='$viewUrl' data-givewp-embed-id='123'
                style='width: 1px;min-width: 100%;border: 0;'></iframe>",
                " ",
                ''
            ),
            str_replace($blockRenderController->render(['formId' => $donationForm->id, 'blockId' => '123']), " ", '')
        );
    }

    /**
     * A donor who comes back from a failed payment gets the form again, with a message, in the embed
     * they donated with and not in the other embeds of the page.
     *
     * @since TBD
     */
    public function testShouldTellOnlyTheReturningEmbedThatThePaymentFailed(): void
    {
        $formId = DonationForm::factory()->create()->id;
        $data = new DonateControllerData();
        $data->formId = $formId;
        $data->isEmbed = true;
        $data->embedId = '123';
        $data->originUrl = 'https://example.org/donate/?givewp-event=donation-completed&givewp-receipt-id=old';
        parse_str(parse_url($data->getFailedUrl(), PHP_URL_QUERY), $_GET);

        $this->assertSame((new GenerateDonationFormViewRouteUrl())($formId, true), $this->renderSource($formId, '123'));
        $this->assertSame((new GenerateDonationFormViewRouteUrl())($formId), $this->renderSource($formId, '456'));
    }

    /**
     * @since TBD
     */
    private function renderSource(int $formId, string $embedId): string
    {
        $controller = $this->createMockWithCallback(
            BlockRenderController::class,
            function (MockBuilder $mockBuilder) {
                return $mockBuilder->setMethods(['loadEmbedScript'])->getMock();
            }
        );

        $render = $controller->render(['formId' => $formId, 'blockId' => $embedId]);
        preg_match("/data-src='([^']*)'/", $render, $matches);

        return html_entity_decode($matches[1]);
    }

    /**
     * The embed script reads the site's home URL from this global to tell its own site apart from
     * any other origin.
     *
     * @since 4.20.0.2
     *
     * @throws Exception
     */
    public function testLoadEmbedScriptPrintsEmbedHomeUrl(): void
    {
        $donationForm = DonationForm::factory()->create();

        (new BlockRenderController())->render(['formId' => $donationForm->id]);

        $before = implode("\n", (array)wp_scripts()->get_data('givewp-donation-form-embed-app', 'before'));

        $this->assertStringContainsString(
            'window.givewpDonationFormEmbedHomeUrl = ' . wp_json_encode(home_url('/')),
            $before
        );
    }
}
