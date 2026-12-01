<?php

namespace Tests\Unit;

use App\Support\AiText;
use PHPUnit\Framework\TestCase;

/**
 * AiText::plainDashes — the deterministic dash normaliser applied to AI client-facing
 * copy at store time. Em dashes (—) and en dashes (–) are removed: an en dash between
 * digits becomes " to " (a numeric range), every other em/en dash becomes ", ". The
 * helper is ARRAY-SAFE (maps recursively) and leaves non-string scalars untouched, so a
 * caller can hand it a field that is sometimes a string and sometimes an array.
 */
class AiTextTest extends TestCase
{
    public function test_em_dash_becomes_comma_space(): void
    {
        $this->assertSame(
            'The gut is more balanced, a good sign.',
            AiText::plainDashes('The gut is more balanced — a good sign.'),
        );
    }

    public function test_en_dash_between_digits_becomes_to(): void
    {
        $this->assertSame('over 3 to 4 weeks', AiText::plainDashes('over 3–4 weeks'));
    }

    public function test_en_dash_between_words_becomes_comma_space(): void
    {
        $this->assertSame('steady progress, keep going', AiText::plainDashes('steady progress – keep going'));
    }

    public function test_no_dashes_left_and_plain_hyphen_is_kept(): void
    {
        $out = AiText::plainDashes('well-balanced — 3–4 times – daily');
        $this->assertStringNotContainsString("\u{2014}", $out);
        $this->assertStringNotContainsString("\u{2013}", $out);
        // Plain ASCII hyphen-minus is NOT a forbidden dash and must survive.
        $this->assertStringContainsString('well-balanced', $out);
    }

    public function test_string_without_dashes_is_unchanged(): void
    {
        $this->assertSame('A plain sentence.', AiText::plainDashes('A plain sentence.'));
    }

    public function test_array_is_mapped_recursively_and_keys_preserved(): void
    {
        $in = ['a' => 'one — two', 'nested' => ['b' => 'x–y', 'n' => 5, 'z' => 'plain']];
        $this->assertSame(
            ['a' => 'one, two', 'nested' => ['b' => 'x, y', 'n' => 5, 'z' => 'plain']],
            AiText::plainDashes($in),
        );
    }

    public function test_non_string_scalars_pass_through_untouched(): void
    {
        $this->assertSame(5, AiText::plainDashes(5));
        $this->assertSame(1.5, AiText::plainDashes(1.5));
        $this->assertSame(true, AiText::plainDashes(true));
        $this->assertNull(AiText::plainDashes(null));
    }

    public function test_empty_string_stays_empty(): void
    {
        $this->assertSame('', AiText::plainDashes(''));
    }
}
