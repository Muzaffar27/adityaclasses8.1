<?php

namespace App\Services;

class HomepageFactRotation
{
    public function advance(array $state, array $approved, int $slot): array
    {
        $current = $state['current'] ?? null;
        if (($state['slot'] ?? -1) >= $slot && in_array($current, $approved, true)) {
            return $state;
        }

        $shown = $state['shown'] ?? [];
        $remaining = array_values(array_diff($approved, $shown));
        if (!$remaining) {
            $shown = [];
            $remaining = $approved;
            // Prevent an immediate repeat at the boundary between cycles.
            if (count($remaining) > 1) {
                $remaining = array_values(array_diff($remaining, [$current]));
            }
        }

        $next = $remaining ? $remaining[random_int(0, count($remaining) - 1)] : null;
        if ($next !== null) {
            $shown[] = $next;
        }

        return ['slot' => $slot, 'current' => $next, 'shown' => $shown];
    }
}
