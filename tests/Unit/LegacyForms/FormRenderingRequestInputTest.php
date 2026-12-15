<?php

namespace Give\Tests\Unit\LegacyForms;

use Give\Tests\TestCase;

/**
 * Checks that unslashing and sanitizing request input in the legacy form rendering code
 * did not change how valid requests behave.
 *
 * @since 4.19.1
 */
final class FormRenderingRequestInputTest extends TestCase
{
    /**
     * @since 4.19.1
     */
    public function tearDown(): void
    {
        $_GET = [];
        $_POST = [];
        $_REQUEST = [];

        parent::tearDown();
    }

    /**
     * @since 4.19.1
     */
    public function testRedirectAndPopupFormAddsPostedPaymentModeForFormGrid(): void
    {
        $_POST['is-form-grid'] = wp_slash('true');
        $_POST['payment-mode'] = wp_slash('offline');

        $url = give_redirect_and_popup_form('https://example.org/page/?x=1', ['form-id' => 12]);

        $this->assertSame('https://example.org/page/?form-id=12&payment-mode=offline', $url);
    }

    /**
     * @since 4.19.1
     */
    public function testRedirectAndPopupFormDoesNotFailWhenPaymentModeIsMissing(): void
    {
        $_POST['is-form-grid'] = 'true';

        $url = give_redirect_and_popup_form('https://example.org/page/', ['form-id' => 12]);

        $this->assertSame('https://example.org/page/?form-id=12&payment-mode', $url);
    }

    /**
     * @since 4.19.1
     */
    public function testRedirectAndPopupFormLeavesUrlAloneOutsideFormGrid(): void
    {
        $url = give_redirect_and_popup_form('https://example.org/page/?x=1', ['form-id' => 12]);

        $this->assertSame('https://example.org/page/?x=1', $url);
    }

    /**
     * @since 4.19.1
     */
    public function testSuccessPageContentUsesTheConfirmationFilterFromTheUrl(): void
    {
        $pageId = self::factory()->post->create(['post_type' => 'page']);
        give_update_option('success_page', $pageId);
        $this->go_to(get_permalink($pageId));
        $_GET['payment-confirmation'] = wp_slash('unit_test');

        add_filter('give_payment_confirm_unit_test', static function ($content) {
            return $content . ' confirmed';
        });

        $this->assertSame('Thanks confirmed', give_filter_success_page_content('Thanks'));
    }

    /**
     * @since 4.19.1
     */
    public function testPriceRangeFollowsTheOrderParam(): void
    {
        $formId = self::factory()->post->create(['post_type' => 'give_forms']);

        $_REQUEST['order'] = wp_slash('desc');
        $desc = give_price_range($formId);
        unset($_REQUEST['order']);
        $asc = give_price_range($formId);

        $this->assertStringContainsString('give_price_range_high', $desc);
        $this->assertStringStartsWith('<span class="give_price_range_low">', $asc);
    }

    /**
     * @since 4.19.1
     */
    public function testFinalTotalReadsThePostedTotalWithQuotesAndBackslashes(): void
    {
        $formId = self::factory()->post->create(['post_type' => 'give_forms']);
        $_POST['give_total'] = wp_slash('25.50');

        ob_start();
        give_checkout_final_total($formId);
        $html = ob_get_clean();

        $this->assertStringContainsString('data-total="25.50"', $html);
    }

    /**
     * @since 4.20.0
     */
    public function testCommentRefillEncodesSquareBracketsAndPreservesText(): void
    {
        $formId = self::factory()->post->create(['post_type' => 'give_forms']);
        update_post_meta($formId, '_give_donor_comment', 'enabled');

        $comment = 'Please keep [audio src=https://example.org/demo.mp3] in the comment.';
        $_POST['give_comment'] = wp_slash($comment);

        ob_start();
        give_user_info_fields($formId);
        $html = ob_get_clean();

        $this->assertStringContainsString('&#091;audio src=https://example.org/demo.mp3&#093;', $html);
        $this->assertStringNotContainsString('[audio src=', $html);
        $this->assertStringNotContainsString('wp-audio-shortcode', do_shortcode($html));
        $this->assertSame(
            1,
            preg_match('/<textarea\b[^>]*\bname="give_comment"[^>]*>(.*?)<\/textarea>/s', $html, $matches)
        );
        $this->assertSame($comment, html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * @since 4.21.0.2
     */
    public function testPrefillProfileAndBillingFieldsEncodeSquareBrackets(): void
    {
        $formId = self::factory()->post->create(['post_type' => 'give_forms']);
        update_post_meta($formId, '_give_form_template', 'legacy');
        update_post_meta($formId, '_give_company_field', 'optional');

        $fields = [
            'give_first'     => '[audio src=https://example.org/first.mp3]',
            'give_last'      => '[audio src=https://example.org/last.mp3]',
            'company_name'   => '[audio src=https://example.org/company.mp3]',
            'give_email'     => 'donor@example.org',
            'card_address'   => '[audio src=https://example.org/address1.mp3]',
            'card_address_2' => '[audio src=https://example.org/address2.mp3]',
            'card_city'      => '[audio src=https://example.org/city.mp3]',
            'card_zip'       => '12345',
        ];

        $savedFormGet   = $_GET['form-id'] ?? null;
        $_GET['form-id'] = $formId;
        Give()->session->set('give_purchase', ['post_data' => $fields]);

        try {
            ob_start();
            give_user_info_fields($formId);
            give_default_cc_address_fields($formId);
            $html = ob_get_clean();
        } finally {
            Give()->session->set('give_purchase', []);
            if (null === $savedFormGet) {
                unset($_GET['form-id']);
            } else {
                $_GET['form-id'] = $savedFormGet;
            }
        }

        $this->assertSame(6, substr_count($html, '&#091;audio src='));
        $this->assertStringNotContainsString('[audio src=', $html);
        $this->assertStringNotContainsString('wp-audio-shortcode', do_shortcode($html));

        foreach ($fields as $name => $value) {
            $inputName = 'company_name' === $name ? 'give_company_name' : $name;
            $this->assertSame(
                1,
                preg_match('/<input\b[^>]*name="' . preg_quote($inputName, '/') . '"[^>]*>/is', $html, $tag),
                "Expected {$inputName} input to render."
            );
            $this->assertSame(
                1,
                preg_match('/value="([^"]*)"/s', $tag[0], $valueMatch),
                "Expected {$name} value attribute."
            );
            $this->assertSame($value, html_entity_decode($valueMatch[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }
    }
}
