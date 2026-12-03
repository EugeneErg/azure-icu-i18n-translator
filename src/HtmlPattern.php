<?php

declare(strict_types=1);

namespace EugeneErg\AzureIcuI18nTranslator;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;

use function array_filter;
use function array_map;
use function array_unshift;
use function array_values;
use function count;
use function html_entity_decode;
use function htmlspecialchars;
use function implode;
use function is_string;
use function ltrim;
use function preg_match;
use function preg_replace;
use function preg_split;
use function rtrim;
use function str_replace;

use const ENT_HTML5;
use const ENT_NOQUOTES;
use const ENT_QUOTES;
use const PREG_SPLIT_DELIM_CAPTURE;

/**
 * A pattern as HTML Azure Translator keeps markup of: a variable is `<span translate="no">0</span>`, which it
 * leaves untranslated and moves where the target language puts the words around it; the text is escaped,
 * and a line break is a `<br>` (HTML would fold it into a space).
 *
 * The answer is read back leniently: what Azure Translator did to the placeholders is checked by the translator,
 * text by text, so one bad text of a batch fails alone.
 */
final class HtmlPattern
{
    private const PLACEHOLDER = '~<span\\s+translate\\s*=\\s*["\']?no["\']?\\s*>\\s*(\\d+)\\s*</span\\s*>~i';

    /**
     * @param array<string|Variable> $pattern
     */
    public static function encode(array $pattern): string
    {
        $html = '';

        foreach ($pattern as $part) {
            $html .= $part instanceof Variable
                ? '<span translate="no">' . $part->value . '</span>'
                : str_replace("\n", '<br>', htmlspecialchars(str_replace("\r\n", "\n", $part), ENT_NOQUOTES|ENT_HTML5, 'UTF-8'));
        }

        return $html;
    }

    /**
     * @param array<string|Variable> $source the pattern sent: its leading and trailing spaces are kept
     *
     * @return list<string|Variable>
     */
    public static function decode(string $html, array $source): array
    {
        $parts = preg_split(self::PLACEHOLDER, $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        $result = [];

        foreach ($parts === false ? [$html] : $parts as $position => $part) {
            if ($position % 2 === 1) {
                $result[] = new Variable((int) $part);
            } elseif ($part !== '') {
                $text = preg_replace('~\\s*<br\\s*/?>\\s*~i', "\n", $part) ?? $part;
                $result[] = html_entity_decode($text, ENT_QUOTES|ENT_HTML5, 'UTF-8');
            }
        }

        return self::layout($result, $source);
    }

    /**
     * Whether Azure Translator is needed at all: variables, spaces, digits and punctuation stay as they are.
     *
     * @param array<string|Variable> $pattern
     */
    public static function hasWords(array $pattern): bool
    {
        foreach ($pattern as $part) {
            if (is_string($part) && preg_match('/\\p{L}/u', $part) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<string|Variable> $translated
     * @param array<string|Variable> $source
     *
     * @return list<string|Variable>
     */
    private static function layout(array $translated, array $source): array
    {
        $joined = implode('', array_map(static fn (string|Variable $part): string => $part instanceof Variable ? "\0" : $part, $source));
        preg_match('/\\A(\\s*).*?(\\s*)\\z/su', $joined, $match);
        $leading = $match[1] ?? '';
        $trailing = $match[2] ?? '';

        if ($translated === []) {
            return $leading . $trailing === '' ? [] : [$leading . $trailing];
        }

        $first = $translated[0];

        if (is_string($first)) {
            $translated[0] = $leading . ltrim($first);
        } elseif ($leading !== '') {
            array_unshift($translated, $leading);
        }

        $end = count($translated) - 1;
        $final = $translated[$end];

        if (is_string($final)) {
            $translated[$end] = rtrim($final) . $trailing;
        } elseif ($trailing !== '') {
            $translated[] = $trailing;
        }

        return array_values(array_filter($translated, static fn (string|Variable $part): bool => $part !== ''));
    }
}
