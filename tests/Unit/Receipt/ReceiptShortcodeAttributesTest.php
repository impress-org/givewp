<?php

namespace Give\Tests\Unit\Receipt;

use Give\Tests\TestCase;

/**
 * Covers how give_get_receipt() decodes the receipt shortcode attributes it is sent. The function
 * itself reads the request through filter_input_array(), which tests cannot set, so these tests
 * run the same decoding and pass the result to give_receipt_shortcode().
 *
 * @covers ::give_receipt_shortcode
 *
 * @since TBD
 */
final class ReceiptShortcodeAttributesTest extends TestCase
{
    /**
     * @since TBD
     */
    public function testKeepsTranslatedTextEncodedAsJsonEscapes(): void
    {
        $error = 'Отсутствует идентификатор пожертвования';

        $args = $this->renderReceiptWith(wp_json_encode(['error' => $error]));

        $this->assertSame($error, $args['error']);
    }

    /**
     * @since TBD
     */
    public function testStripsTagsHiddenInJsonEscapes(): void
    {
        $args = $this->renderReceiptWith('{"error":"<script>alert(1)</script>Missing id"}');

        $this->assertStringNotContainsString('<', $args['error']);
        $this->assertStringContainsString('Missing id', $args['error']);
    }

    /**
     * @since TBD
     */
    public function testSanitizesNestedValues(): void
    {
        $args = $this->renderReceiptWith('{"error":{"nested":"<img src=x onerror=alert(1)>"}}');

        $this->assertIsArray($args['error']);
        $this->assertStringNotContainsString('<', $args['error']['nested']);
    }

    /**
     * Decodes the attributes the way give_get_receipt() does and returns the receipt arguments
     * give_receipt_shortcode() settles on.
     *
     * @since TBD
     */
    private function renderReceiptWith(string $shortcodeAtts): array
    {
        global $give_receipt_args;

        /*
         * Another test in the same process may have defined DOING_AJAX. Keep the shortcode on its
         * placeholder path so it settles the arguments without rendering the receipt.
         */
        add_filter('wp_doing_ajax', '__return_false');

        $atts = (array) json_decode(sanitize_text_field($shortcodeAtts), true);

        give_receipt_shortcode($atts);

        return $give_receipt_args;
    }
}
