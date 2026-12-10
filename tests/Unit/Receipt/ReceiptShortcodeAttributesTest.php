<?php

namespace Give\Tests\Unit\Receipt;

use Give\Tests\TestCase;

/**
 * Covers how give_get_receipt() decodes the receipt shortcode attributes it is sent, and how
 * give_receipt_shortcode() sanitizes what that decoding reveals.
 *
 * @covers ::give_decode_receipt_shortcode_atts
 * @covers ::give_receipt_shortcode
 *
 * @since 4.21.0
 */
final class ReceiptShortcodeAttributesTest extends TestCase
{
    /**
     * @since 4.21.0
     */
    public function testKeepsTranslatedTextEncodedAsJsonEscapes(): void
    {
        $error = 'Отсутствует идентификатор пожертвования';

        $args = $this->renderReceiptWith(wp_json_encode(['error' => $error]));

        $this->assertSame($error, $args['error']);
    }

    /**
     * @since 4.21.0
     */
    public function testStripsTagsHiddenInJsonEscapes(): void
    {
        $args = $this->renderReceiptWith('{"error":"\u003cscript\u003ealert(1)\u003c/script\u003eMissing id"}');

        $this->assertStringNotContainsString('<', $args['error']);
        $this->assertStringContainsString('Missing id', $args['error']);
    }

    /**
     * @since 4.21.0
     */
    public function testSanitizesNestedValues(): void
    {
        $args = $this->renderReceiptWith('{"error":{"nested":"\u003cimg src=x onerror=alert(1)\u003e"}}');

        $this->assertIsArray($args['error']);
        $this->assertStringNotContainsString('<', $args['error']['nested']);
    }

    /**
     * Decodes the attributes as give_get_receipt() does and returns the receipt arguments
     * give_receipt_shortcode() settles on.
     *
     * @since 4.21.0
     */
    private function renderReceiptWith(string $shortcodeAtts): array
    {
        global $give_receipt_args;

        /*
         * Another test in the same process may have defined DOING_AJAX. Keep the shortcode on its
         * placeholder path so it settles the arguments without rendering the receipt.
         */
        add_filter('wp_doing_ajax', '__return_false');

        $atts = give_decode_receipt_shortcode_atts($shortcodeAtts);

        give_receipt_shortcode($atts);

        return $give_receipt_args;
    }
}
