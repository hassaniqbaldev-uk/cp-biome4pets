<?php

namespace App\Support;

/**
 * Deterministic clean-up applied to AI-generated, client-facing copy at STORE time
 * (interpretations, retest summary, diet guidance), so the house "no dashes" rule is
 * guaranteed by code rather than relying on the model obeying the prompt.
 *
 * The ONLY transform today is dash normalisation (plainDashes): em dashes (—, U+2014)
 * and en dashes (–, U+2013) are replaced — an en dash BETWEEN digits is a numeric range
 * and becomes " to " (e.g. "3–4" -> "3 to 4"); every other em/en dash becomes ", ".
 * Resulting double spaces and space-before-comma are tidied. Plain ASCII hyphen-minus
 * ("-") is left alone (it is not a dash we forbid, and it appears in ranges we keep).
 *
 * ARRAY-SAFE: the public helper accepts a string, an array (mapped recursively), or any
 * other scalar (returned untouched), so a caller can hand it a field that is sometimes a
 * string and sometimes an array (e.g. recommended_actions, diet include/avoid) without
 * ever calling a string function on an array.
 */
class AiText
{
    /**
     * Normalise em/en dashes in AI copy. String in -> cleaned string; array in -> same
     * structure with every string leaf cleaned (keys preserved); any non-string scalar
     * (int, float, bool, null) returned unchanged.
     *
     * @param  string|array<mixed>|int|float|bool|null  $value
     * @return string|array<mixed>|int|float|bool|null
     */
    public static function plainDashes(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map([self::class, 'plainDashes'], $value);
        }

        if (! is_string($value)) {
            // Leave ints, floats, bools and null exactly as they are.
            return $value;
        }

        // 1. En dash between digits = a numeric range -> " to " (e.g. "3–4" -> "3 to 4").
        $out = preg_replace('/(?<=\d)\x{2013}(?=\d)/u', ' to ', $value);

        // 2. Any remaining em dash or en dash -> ", ".
        $out = preg_replace('/[\x{2014}\x{2013}]/u', ', ', $out);

        // 3. Tidy artefacts: a space before a comma, and runs of spaces.
        $out = preg_replace('/\s+,/u', ',', $out);
        $out = preg_replace('/ {2,}/u', ' ', $out);

        return $out;
    }
}
