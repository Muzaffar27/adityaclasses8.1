<?php

namespace App\Services;

class PdfSamplePolicy
{
    public function __construct(private ExactMathAnswerService $maths) {}

    // Only a complete, computable expression with explicit instructions can skip review.
    public function automatic(array $content): bool
    {
        if (!empty($content['diagrams']) || trim($content['instructions'] ?? '') === '') return false;
        $math = $content['math'] ?? null;
        if ($math) {
            if (!empty($content['text']) || ($math['type'] ?? '') !== 'expression' || !$this->shape($math)) return false;
            $operators = array_filter($math['children'], fn ($n) => $n['type'] === 'operator' && $n['value'] !== '=');
            if (!$operators || count($math['children']) < 3) return false;
        } elseif (!preg_match('/^[1-9]\d*(?:(?:\s*,\s*|\s+and\s+)[1-9]\d*)+$/iD', trim($content['text'] ?? ''))) {
            return false;
        }
        return !empty($this->maths->suggest($content)['supported']);
    }

    // Match the largest remaining group, preserving instructions, operators and tree structure.
    public function group(iterable $questions): ?array
    {
        $groups = [];
        foreach ($questions as $q) {
            if ($q['status'] !== 'pending' || !empty($q['review_note'])) continue;
            $content = $q['content'];
            if (!empty($content['diagrams']) || empty($q['origin']['page'])) continue;
            if (!($this->maths->suggest($content)['supported'] ?? false)) continue;
            if (!empty($content['math'])) {
                $shape = $this->shape($content['math']);
                if ($shape === null || ($content['math']['type'] ?? '') !== 'expression') continue;
            } else {
                $text = trim($content['text'] ?? '');
                if (!preg_match('/^[1-9]\d*(?:(?:\s*,\s*|\s+and\s+)[1-9]\d*)+$/iD', $text)) continue;
                $shape = preg_replace('/\d+/', '#', $text);
            }
            $key = json_encode([$content['instructions'] ?? '', $shape], JSON_THROW_ON_ERROR);
            $groups[$key][] = $q['id'];
        }
        $best = [];
        foreach ($groups as $ids) if (count($ids) > count($best)) $best = $ids;
        return count($best) >= 2 ? ['id' => $best[0], 'ids' => $best] : null;
    }

    private function shape(array $node): ?array
    {
        $type = $node['type'] ?? '';
        if ($type === 'number' && preg_match('/^\d{1,6}(?:\.\d{1,6})?$/D', $node['value'] ?? '')) {
            return ['number', str_contains($node['value'], '.') ? 'decimal' : 'integer'];
        }
        if ($type === 'operator') return ['operator', $node['value']];
        $children = match ($type) {
            'expression' => $node['children'] ?? [],
            'fraction' => [$node['numerator'] ?? null, $node['denominator'] ?? null],
            'power' => [$node['base'] ?? null, $node['exponent'] ?? null],
            default => [],
        };
        if (count($children) < 2) return null;
        $shape = [$type];
        foreach ($children as $child) {
            if (!is_array($child) || !($part = $this->shape($child))) return null;
            $shape[] = $part;
        }
        return $shape;
    }
}
