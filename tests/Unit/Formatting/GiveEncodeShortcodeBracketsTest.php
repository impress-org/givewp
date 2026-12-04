<?php

namespace Give\Tests\Unit\Formatting;

use Give\Tests\TestCase;

/**
 * @covers ::give_encode_shortcode_brackets
 *
 * @since TBD
 */
final class GiveEncodeShortcodeBracketsTest extends TestCase
{
    /**
     * @since TBD
     */
    public function testEncodesBracketsInTextAndAttributeContext(): void
    {
        $zwnj = "\u{200C}";

        $this->assertSame(
            "[{$zwnj}a{$zwnj}] <img alt=\"[{$zwnj}b{$zwnj}]\">",
            give_encode_shortcode_brackets('[a] <img alt="[b]">')
        );
    }

    /**
     * @since TBD
     */
    public function testLeavesTextWithNoBracketsUnchanged(): void
    {
        $this->assertSame('plain', give_encode_shortcode_brackets('plain'));
    }

    /**
     * @since TBD
     */
    public function testIsIdempotent(): void
    {
        $once = give_encode_shortcode_brackets('[a]');
        $twice = give_encode_shortcode_brackets($once);

        $this->assertSame($once, $twice);
    }

    /**
     * The entities this helper writes must not be the ones core's do_shortcode() unescapes back
     * into literal brackets at the end of its own run.
     *
     * @since TBD
     */
    public function testEncodedBracketsSurviveDoShortcode(): void
    {
        $encoded = give_encode_shortcode_brackets('[a]');

        $this->assertSame($encoded, do_shortcode($encoded));
    }

    /**
     * The marker is a literal character, not an HTML entity reference, so a generic
     * html_entity_decode() pass — unlike core's own shortcode-specific unescape, which this
     * helper never relies on — must leave it completely untouched.
     *
     * @since TBD
     */
    public function testSurvivesGenericEntityDecode(): void
    {
        $encoded = give_encode_shortcode_brackets('[a]');

        $this->assertSame($encoded, html_entity_decode($encoded));
    }
}
