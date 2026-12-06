<?php

namespace App\Services;

use App\Models\Service;

/**
 * Turns service + tooth factors into an appointment treatment length.
 *
 * The browser may send factors (tooth kind, condition, counts), but the server
 * always calls this resolver again. Unknown factor values simply add nothing,
 * so a missing/uncertain answer can never make the appointment shorter than
 * the configured base. Services without a rule keep their svc_services value.
 */
class DurationResolver
{
    public const TOOTH_GROUPS = ['incisor', 'canine', 'premolar', 'molar'];
    public const CONDITIONS = ['none', 'fractured', 'impacted', 'bony_impacted'];
    public const COUNT_FACTORS = ['teeth', 'surfaces', 'canals', 'units'];

    /** @return array<string,mixed>|null */
    public function rulesFor(Service $svc): ?array
    {
        $services = (array) config('duration_rules.services', []);
        if (isset($services[$svc->service_name])) {
            return $services[$svc->service_name];
        }

        $category = $svc->category?->category_name;
        $categories = (array) config('duration_rules.categories', []);
        if ($category && isset($categories[$category])) {
            return $categories[$category];
        }

        return null;
    }

    public function hasRules(Service $svc): bool
    {
        return $this->rulesFor($svc) !== null;
    }

    /** @return string[] */
    public function fields(Service $svc): array
    {
        return (array) ($this->rulesFor($svc)['fields'] ?? []);
    }

    /** Base before modifiers (rules) or the old service duration (no rules). */
    public function base(Service $svc): int
    {
        $rule = $this->rulesFor($svc);
        if ($rule && isset($rule['base'])) {
            return max(1, (int) $rule['base']);
        }

        return (int) $svc->duration_minutes ?: 30;
    }

    public function cap(Service $svc): int
    {
        $rule = $this->rulesFor($svc);
        return max($this->base($svc), (int) ($rule['cap'] ?? 180));
    }

    /**
     * @param array{tooth_group?:?string,condition?:?string,teeth?:int,surfaces?:int,canals?:int,units?:int} $factors
     */
    public function resolve(Service $svc, array $factors = []): int
    {
        $rule = $this->rulesFor($svc);
        if (! $rule) {
            // Preserve the old fallback exactly: duration_minutes, or 30 if empty.
            return (int) $svc->duration_minutes ?: 30;
        }

        $base = $this->base($svc);
        $cap = $this->cap($svc);
        $mods = (array) ($rule['modifiers'] ?? []);
        $total = $base;

        $toothGroup = strtolower(trim((string) ($factors['tooth_group'] ?? '')));
        if ($toothGroup !== '' && isset($mods['tooth_group'][$toothGroup])) {
            $total += (int) $mods['tooth_group'][$toothGroup];
        }

        $condition = strtolower(trim((string) ($factors['condition'] ?? '')));
        if ($condition !== '' && isset($mods['condition'][$condition])) {
            $total += (int) $mods['condition'][$condition];
        }

        $perExtra = [
            'teeth' => 'per_extra_teeth',
            'surfaces' => 'per_extra_surfaces',
            'canals' => 'per_extra_canals',
            'units' => 'per_extra_units',
        ];
        foreach ($perExtra as $factor => $modifierKey) {
            $perUnit = (int) ($mods[$modifierKey] ?? 0);
            if ($perUnit <= 0) {
                continue;
            }
            $count = max(1, (int) ($factors[$factor] ?? 1));
            $total += max(0, $count - 1) * $perUnit;
        }

        // Round UP to the next 5-minute mark, then clamp.
        $total = (int) (ceil($total / 5) * 5);

        return max($base, min($total, $cap));
    }
}
