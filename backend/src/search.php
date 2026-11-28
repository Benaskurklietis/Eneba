<?php

declare(strict_types=1);

// Exact name > literal substring > conservative word-level typo matches.
// A scan is sufficient for the twenty-product catalog; no search index/service.
function productSearchScore(string $name, string $query): int
{
    $literal = preg_quote($query, '/');
    if (preg_match('/\A' . $literal . '\z/iu', $name) === 1) {
        return 300;
    }
    if (preg_match('/' . $literal . '/iu', $name) === 1) {
        return 200;
    }
    // Keep punctuation/wildcard/SQL-like input literal instead of interpreting it.
    if (preg_match("/\A[\p{L}\p{N}\s'’\-]+\z/u", $query) !== 1) {
        return 0;
    }
    preg_match_all('/[0-9]+/', $name, $nameNumbers);
    preg_match_all('/[0-9]+/', $query, $queryNumbers);
    if (array_diff($queryNumbers[0], $nameNumbers[0]) !== []) {
        return 0;
    }
    $fullLimit = strlen($query) < 4 ? 0 : (strlen($query) >= 8 ? 2 : 1);
    if (abs(strlen($name) - strlen($query)) <= $fullLimit) {
        $edits = levenshtein(strtolower($query), strtolower($name));
        if ($edits <= $fullLimit) {
            return 100 - $edits;
        }
    }
    $split = static fn (string $text): array => preg_split('/[^\p{L}\p{N}]+/u', strtolower($text), -1, PREG_SPLIT_NO_EMPTY);
    $words = $split($name);
    $terms = $split($query);
    if ($terms === []) {
        return 0;
    }

    $distance = 0;
    foreach ($terms as $term) {
        // Short terms and numbers must match a whole word exactly. Longer terms
        // tolerate one edit, or two for eight-plus characters (e.g. Minecraft).
        $limit = ctype_digit($term) || strlen($term) < 4 ? 0 : (strlen($term) >= 8 ? 2 : 1);
        $bestIndex = null;
        $bestDistance = $limit + 1;
        foreach ($words as $index => $word) {
            if (abs(strlen($word) - strlen($term)) > $limit) {
                continue;
            }
            $edits = preg_match('/\A' . preg_quote($term, '/') . '\z/iu', $word) === 1
                ? 0 : levenshtein($term, $word);
            if ($edits < $bestDistance) {
                $bestIndex = $index;
                $bestDistance = $edits;
            }
        }
        if ($bestIndex === null || ($distance += $bestDistance) > 2) {
            return 0;
        }
        unset($words[$bestIndex]); // A name word cannot satisfy two query terms.
    }
    return 100 - $distance;
}
