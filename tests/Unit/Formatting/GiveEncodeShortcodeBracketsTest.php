<?php

namespace Give\Tests\Unit\Formatting;

use Give\Tests\TestCase;

/**
 * @covers ::give_encode_shortcode_brackets
 *
 * @since 4.20.0.2
 */
final class GiveEncodeShortcodeBracketsTest extends TestCase
{
    /**
     * @since 4.20.0.2
     */
    public function testEncodesBracketsInTextAndAttributeContext(): void
    {
        $this->assertSame(
            '&#091;a&#093; <img alt="&#091;b&#093;">',
            give_encode_shortcode_brackets('[a] <img alt="[b]">')
        );
    }

    /**
     * @since 4.20.0.2
     */
    public function testLeavesTextWithNoBracketsUnchanged(): void
    {
        $this->assertSame('plain', give_encode_shortcode_brackets('plain'));
    }

    /**
     * @since 4.20.0.2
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
     * @since 4.20.0.2
     */
    public function testEncodedBracketsSurviveDoShortcode(): void
    {
        $encoded = give_encode_shortcode_brackets('[a]');

        $this->assertSame($encoded, do_shortcode($encoded));
    }

    /**
     * A string with invalid UTF-8 (a lone continuation byte, the kind a byte-based substring
     * operation elsewhere in this codebase can produce from a multi-byte character) must still
     * come back as a non-empty string with its brackets encoded, not silently emptied out and
     * not trigger a deprecation notice.
     *
     * @since 4.20.0.2
     */
    public function testHandlesInvalidUtf8Input(): void
    {
        $invalid = "\xC3[a]";

        $result = give_encode_shortcode_brackets($invalid);

        $this->assertNotSame('', $result);
        $this->assertStringContainsString('&#091;a&#093;', $result);
    }
}
