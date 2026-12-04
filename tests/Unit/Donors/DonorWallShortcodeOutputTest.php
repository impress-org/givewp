<?php

namespace Give\Tests\Unit\Donors;

use Give\DonationForms\Models\DonationForm;
use Give\Donations\Models\Donation;
use Give\Donations\ValueObjects\DonationStatus;
use Give\Framework\Support\ValueObjects\Money;
use Give\Tests\TestCase;
use Give\Tests\TestTraits\RefreshDatabase;

/**
 * @since 4.16.9
 */
final class DonorWallShortcodeOutputTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A registered shortcode tag used to build deterministic payloads.
     */
    const TAG = 'svultag';

    /**
     * @since 4.16.9
     */
    public function setUp(): void
    {
        parent::setUp();

        // Donor and post IDs are reused across tests once the database is reset, but WordPress's
        // own non-persistent object cache is not — without this, a donor meta value written by an
        // earlier test can leak onto the "new" donor that reuses the same ID here.
        wp_cache_flush();

        add_shortcode(self::TAG, static function () {
            return 'RENDERED';
        });
    }

    /**
     * @since 4.16.9
     */
    public function tearDown(): void
    {
        remove_shortcode(self::TAG);

        parent::tearDown();
    }

    /**
     * A donor name carrying a self-nested shortcode must not survive to the donor-wall output as a
     * live tag, and the shortcode must not execute.
     *
     * @since 4.16.9
     */
    public function testDonorWallNeutralizesShortcodesInDonorFields(): void
    {
        /** @var DonationForm $form */
        $form = DonationForm::factory()->create();

        Donation::factory()->create([
            'formId' => $form->id,
            'status' => DonationStatus::COMPLETE(),
            'amount' => new Money(5000, 'USD'),
            'firstName' => '[svul[' . self::TAG . ']tag]Ada',
            'lastName' => 'Lovelace',
            'company' => '[' . self::TAG . ']Acme',
            'comment' => 'Great cause [' . self::TAG . ']',
            'anonymous' => false,
        ]);

        $html = $this->renderDonorWall();

        $this->assertStringNotContainsString('[' . self::TAG . ']', $html);
        $this->assertStringNotContainsString('RENDERED', $html);
    }

    /**
     * The donor-wall block prints the donor record's own name in the Gravatar image's alt
     * attribute, which only strip_shortcodes() (and not esc_attr()) used to guard. A name that is
     * a registered shortcode tag must stay inert, in attribute context, through the_content's
     * shortcode pass.
     *
     * @since TBD
     */
    public function testDonorWallBlockKeepsDonorTextInertInContentPass(): void
    {
        \Give_Cache::delete(\Give_Cache::get_key('give_valid_gravatars'));
        add_filter('pre_http_request', static function ($pre, $args, $url) {
            return false !== strpos($url, 'gravatar.com/avatar/')
                ? ['headers' => [], 'body' => '', 'response' => ['code' => 200, 'message' => 'OK'], 'cookies' => [], 'filename' => null]
                : $pre;
        }, 10, 3);

        /** @var DonationForm $form */
        $form = DonationForm::factory()->create();

        $donation = Donation::factory()->create([
            'formId' => $form->id,
            'status' => DonationStatus::COMPLETE(),
            'amount' => new Money(5000, 'USD'),
            'anonymous' => false,
        ]);

        // The template prints the donor record's own name, not the donation's billing name meta.
        $donor = $donation->donor;
        $donor->name = '[' . self::TAG . '] Lovelace';
        $donor->save();

        $html = $this->renderContent('<!-- wp:give/donor-wall /-->');

        $this->assertStringContainsString('gravatar.com/avatar/', $html);
        $this->assertStringNotContainsString('RENDERED', $html);
        $this->assertStringNotContainsString('[' . self::TAG . ']', $html);
    }

    /**
     * A donor name that merely contains a bracketed word, not a registered shortcode tag, must
     * still read normally — the zero-width marker is invisible once rendered, so stripping it is
     * what a real reader effectively sees.
     *
     * @since TBD
     */
    public function testDonorWallKeepsBracketedTextReadable(): void
    {
        /** @var DonationForm $form */
        $form = DonationForm::factory()->create();

        Donation::factory()->create([
            'formId' => $form->id,
            'status' => DonationStatus::COMPLETE(),
            'amount' => new Money(5000, 'USD'),
            'firstName' => 'Ada [Team Blue]',
            'lastName' => 'Lovelace',
            'anonymous' => false,
        ]);

        $html = $this->renderDonorWall();

        $this->assertStringContainsString('Ada [Team Blue]', str_replace("\u{200C}", '', $html));
    }

    /**
     * A tag split across two donor cards must not recombine into a live tag, and the markup
     * between the two cards must not be removed.
     *
     * @since TBD
     */
    public function testDonorWallKeepsMarkupWhenTagsSpanDonors(): void
    {
        /** @var DonationForm $form */
        $form = DonationForm::factory()->create();

        // The wall orders newest first, so the donor named "[/TAG]" is created first (oldest) and
        // "[TAG]" second (newest), making "[TAG] ... [/TAG]" the order they appear in the markup.
        Donation::factory()->create([
            'formId' => $form->id,
            'status' => DonationStatus::COMPLETE(),
            'amount' => new Money(5000, 'USD'),
            'firstName' => '[/' . self::TAG . ']',
            'lastName' => 'One',
            'anonymous' => false,
        ]);

        Donation::factory()->create([
            'formId' => $form->id,
            'status' => DonationStatus::COMPLETE(),
            'amount' => new Money(5000, 'USD'),
            'firstName' => '[' . self::TAG . ']',
            'lastName' => 'Two',
            'anonymous' => false,
        ]);

        $html = $this->renderDonorWall();

        // The markup between the two donor cards must survive intact...
        $this->assertSame(2, substr_count($html, 'give-donor give-card'));
        // ...and the split halves must not have recombined into a live tag, in this render or a
        // later shortcode pass over the same output.
        $this->assertStringNotContainsString('RENDERED', $html);
        $this->assertStringNotContainsString('RENDERED', do_shortcode($html));
    }

    /**
     * The donor wall's own output must stay inert even if something runs a second shortcode pass
     * over it.
     *
     * @since TBD
     */
    public function testDonorWallStaysInertAcrossTwoShortcodePasses(): void
    {
        /** @var DonationForm $form */
        $form = DonationForm::factory()->create();

        Donation::factory()->create([
            'formId' => $form->id,
            'status' => DonationStatus::COMPLETE(),
            'amount' => new Money(5000, 'USD'),
            'firstName' => '[' . self::TAG . ']',
            'lastName' => 'Lovelace',
            'anonymous' => false,
        ]);

        $html = $this->renderDonorWall();

        $this->assertStringNotContainsString('RENDERED', do_shortcode($html));
    }

    /**
     * A generic HTML entity decode — unlike core's own shortcode-specific unescape, which this
     * fix does not rely on — must not turn the marker back into literal, adjacent bracket syntax
     * before a later shortcode pass runs over the result.
     *
     * @since TBD
     */
    public function testDonorWallStaysInertAfterGenericEntityDecodeBeforeSecondPass(): void
    {
        /** @var DonationForm $form */
        $form = DonationForm::factory()->create();

        Donation::factory()->create([
            'formId' => $form->id,
            'status' => DonationStatus::COMPLETE(),
            'amount' => new Money(5000, 'USD'),
            'firstName' => '[' . self::TAG . ']',
            'lastName' => 'Lovelace',
            'anonymous' => false,
        ]);

        $html = $this->renderDonorWall();

        $decoded = html_entity_decode($html);

        $this->assertStringNotContainsString('RENDERED', do_shortcode($decoded));
    }

    /**
     * Render the donor-wall shortcode. The wall's own get_donation_data() unserializes every
     * donationmeta row and emits a benign warning on plain-string values (suppressed in production);
     * the test harness would otherwise promote that pre-existing warning to a failure, so it is
     * swallowed around the render only.
     *
     * @since 4.16.9
     */
    private function renderDonorWall(): string
    {
        set_error_handler(static function () {
            return true;
        }, E_WARNING | E_DEPRECATED | E_NOTICE);

        try {
            return (string)do_shortcode('[give_donor_wall show_company_name="true"]');
        } finally {
            restore_error_handler();
        }
    }

    /**
     * Render arbitrary content through the_content, the same filter pipeline a real page view
     * runs, so a block (not just the shortcode) is exercised.
     *
     * @since TBD
     */
    private function renderContent(string $content): string
    {
        set_error_handler(static function () {
            return true;
        }, E_WARNING | E_DEPRECATED | E_NOTICE);

        try {
            return (string) apply_filters('the_content', $content);
        } finally {
            restore_error_handler();
        }
    }
}
