<?php

namespace App\Services;

/** Checks extraction structure only. Never creates or approves an answer key. */
class ExtractionQuality
{
    public function __construct(private ExactMathAnswerService $maths) {}

    public function accepts(array $content): bool
    {
        if (!empty($content['diagrams'])) return false;
        $prompt = trim($content['instructions'] ?? '');
        $text = trim($content['text'] ?? '');
        $full = trim($prompt.' '.$text);
        if ($full === '' || preg_match('/[�□■]|\.{3}|_{2}|\b(?:diagram|graph|figure|pictured|shown|drawing|sketch|draw|image|below|above|table|illustration|marked|placeholder)\b/iu', $full)) return false;
        if (!empty($content['math'])) {
            if ($text !== '' || !preg_match('/^(?:[A-Z]\.\s+Question \d+:\s+)?(?:factorise|expand|solve|express)\b/i', $prompt)) return false;
            $expression = $this->flatten($content['math']);
            return $expression !== null && $this->formula($expression, $prompt);
        }
        if ($text === '' || !$this->balanced($full) || preg_match('/\b(?:fi|fl)\s+[a-z]{2,}\b|\b[a-z]{3,}\s+[a-z]\s+[a-z]\b/i', $text)) return false;
        if (preg_match('/^find the mode, mean and median/i', $prompt)
            && preg_match('/^Score: (\d+(?:, \d+)+)\RFrequency: (\d+(?:, \d+)+)$/D', $text, $data)) {
            return substr_count($data[1], ',') === substr_count($data[2], ',');
        }
        if (preg_match('/\(\s*([a-z])\s*\).*\(\s*\1\s*\)/is', $text)) return false;
        // These complete question formats have deterministic source-maths rules.
        // Keep the full prompt checks here, since the answer solver also accepts some incomplete prompts.
        if (!preg_match('/\d\s+\d/', $text) && (
            ($prompt === '' && preg_match('/^(?:Convert |What do we call |What is the name of |How do we call |How many sides does |(?:Calculate|What is) the sum of the interior angles |The sum of the interior angles of a polygon is )/i', $text))
            ||
            (preg_match('/^Make [a-z] the subject of the formula\.$/iD', $prompt)
                && preg_match('/^[a-z0-9 ()+\-\x{2212}\x{2013}=]+$/iuD', $text)
                && substr_count($text, '=') === 1)
            || (preg_match('/^Percentage Increase & Decrease$/iD', $prompt)
                && preg_match('/^The price of [a-z ]+ (?:rises|falls) from Rs \d+ to Rs \d+\. Find the percentage (?:increase|decrease)[.?]?$/iD', $text))
            || ($prompt === 'Rewrite the following statements using (i) the symbols ∝ and (ii) as an equation with constant k.'
                && preg_match('/^([a-z]) (?:varies directly as|is directly proportional to) ([a-z])\.$/iD', $text, $variables)
                && $variables[1] !== $variables[2])
        )) return !empty($this->maths->suggest($content)['supported']);
        if (preg_match('/\b(?:find|calculate|determine|express|rewrite|how many|how long|what is|what are|work out)\b/i', $full)
            && preg_match('/[a-z]{3,}\s+[a-z]{2,}/i', $text)
            && preg_match('/[.?!]$/D', $text) && preg_match('/\d|\b[xyz]\b/i', $text)
            && !preg_match('/(?:\d\s+\d|\b(?:and|or|of|the|to|is|if|from|by)\s*[.?!]$|[=+×÷]\s*[.?!]$)/iu', $text)) {
            return true;
        }
        if (!preg_match('/^(?:solve|factorise|expand|make [a-z] the subject|evaluate|simplify|express|find the gradient)\b/i', $prompt)) return false;
        if (preg_match('/^find the gradient/i', $prompt)) {
            $text = str_replace('−', '-', $text);
            return (bool) preg_match('/^[A-Z] \(-?\d+, -?\d+\) and [A-Z] \(-?\d+, -?\d+\)$/D', $text);
        }
        if (preg_match('/^express the percentage/i', $prompt)) return (bool) preg_match('/^\d+(?:\.\d+)?%$/D', $text);
        $lines = preg_split('/\R/u', $text);
        if (count($lines) !== (stripos($prompt, 'simultaneous') !== false ? 2 : 1)) return false;
        foreach ($lines as $line) {
            if (!$this->formula(trim($line), $prompt)) return false;
        }
        return true;
    }

    private function flatten(array $node): ?string
    {
        $value = (string) ($node['value'] ?? '');
        switch ($node['type'] ?? '') {
            case 'number': return preg_match('/^\d+(?:\.\d+)?$/D', $value) ? $value : null;
            case 'variable': return preg_match('/^[a-z]$/D', $value) ? $value : null;
            case 'operator': return preg_match('/^[()+\-−×=<>]$/uD', $value) ? $value : null;
            case 'power':
                $base = $node['base'] ?? [];
                $exponent = $node['exponent'] ?? [];
                if (!in_array($base['type'] ?? '', ['variable', 'number'], true) || ($exponent['type'] ?? '') !== 'number'
                    || !in_array($exponent['value'] ?? '', ['2','3'], true)) return null;
                $letter = $this->flatten($base);
                return $letter === null ? null : $letter.($exponent['value'] === '2' ? '²' : '³');
            case 'expression':
                $parts = [];
                foreach ($node['children'] ?? [] as $child) {
                    if (!is_array($child) || ($part = $this->flatten($child)) === null) return null;
                    $parts[] = $part;
                }
                return implode(' ', $parts);
        }
        return null;
    }

    private function balanced(string $text): bool
    {
        $depth = 0;
        foreach (str_split($text) as $char) {
            if ($char === '(') $depth++;
            if ($char === ')' && --$depth < 0) return false;
        }
        return $depth === 0;
    }

    private function formula(string $line, string $prompt): bool
    {
        $line = strtr($line, ['−'=>'-', '–'=>'-', '÷'=>'/', '≥'=>'>', '≤'=>'<']);
        if (preg_match('/^make x the subject/i', $prompt)) {
            if (substr_count($line, 'x') !== 1 || preg_match('/[a-z]{3}|[a-z]\s+[a-z]/', $line)) return false;
            $line = preg_replace('/([a-z])([a-z])/', '$1×$2', $line);
        }
        if (preg_match('/\d\s+\d|[a-z]\s*[a-z]|[a-z]\s*\d|[^\d\s.a-z²³⁴⁵⁶⁷⁸⁹()+×=<>\/√-]/u', $line)) return false;
        $line = preg_replace('/\s+/', '', $line);
        $relation = preg_match('/^(?:solve|make )/i', $prompt);
        if (!$relation) $line = preg_replace('/=$/', '', $line);
        if (!$this->balanced($line) || preg_match('/\(\)|\([+×=<>\/]|[+\-×=<>\/√(]\)|[+\-×=<>\/√(]$|^[+×=<>\/)]|(?:[+\-×\/][+\-×=<>\/]|[=<>][+×=<>\/])|\/0(?:$|\D)|(?<!\d)\.|\.(?!\d)|(?<![a-z\d])[²³⁴⁵⁶⁷⁸⁹]/u', $line)) return false;
        if (preg_match('/\d\.\d+\.|√(?![1-9])|\)[0-9]/u', $line)) return false;
        if (preg_match('/^simplify/i', $prompt) && preg_match('/^√[1-9]\d*$/uD', $line)) return true;
        if ($relation) return preg_match('/[a-z]/', $line) && preg_match('/^[^=<>]+[=<>][^=<>]+$/D', $line);
        if (preg_match('/[=<>]/', $line)) return false;
        if (preg_match('/standard form/i', $prompt) && preg_match('/^\d+(?:\.\d+)?$/D', $line)) return true;
        if (preg_match('/factorise|expand/i', $prompt) && !preg_match('/[a-z]/', $line)) return false;
        return (bool) preg_match('/[a-z\d)][+\-×\/(]|[²³⁴⁵⁶⁷⁸⁹][+\-×\/]/u', $line);
    }
}
