<?php

namespace App\Support;

/**
 * Machine-readable prefixes stored in apt_appointments.patient_notes.
 *
 * Examples:
 *   "[TOOTH molar; impacted; teeth 2] Please call before arriving"
 *   "[EMERGENCY] [TOOTH fractured] Swelling since last night"
 *
 * The prefix is written by the clinic side and is never trusted as a duration
 * source; BookingService always recalculates from the parsed factors.
 */
class NoteTags
{
    public const MAX = 500;

    /** @return string[] */
    public static function toothGroups(): array
    {
        return ['incisor', 'canine', 'premolar', 'molar', 'not_sure'];
    }

    /** @return string[] */
    public static function conditions(): array
    {
        return ['none', 'fractured', 'impacted', 'bony_impacted', 'not_sure'];
    }

    /** Build the final 500-char-limited note string, preserving both prefixes. */
    public static function build(?string $freeText, array $factors = [], bool $emergency = false, ?string $emergencyDetails = null): ?string
    {
        $prefix = ($emergency ? '[EMERGENCY] ' : '').self::prefix($factors);
        $free = trim((string) $freeText);

        if ($emergency && trim((string) $emergencyDetails) !== '') {
            $free = trim(trim((string) $emergencyDetails).' '.$free);
        }

        $text = trim($prefix.$free);
        if ($text === '') {
            return null;
        }

        if (mb_strlen($text) <= self::MAX) {
            return $text;
        }

        // Truncate only the free text. The prefix is kept intact.
        $room = max(0, self::MAX - mb_strlen($prefix));

        return rtrim($prefix.mb_substr($free, 0, $room));
    }

    /** Build the "[TOOTH ...]" prefix from factors. Returns '' when nothing useful is present. */
    public static function prefix(array $factors): string
    {
        $parts = [];

        $toothGroup = strtolower(trim((string) ($factors['tooth_group'] ?? '')));
        if (in_array($toothGroup, ['incisor', 'canine', 'premolar', 'molar'], true)) {
            $parts[] = $toothGroup;
        }

        $condition = strtolower(trim((string) ($factors['condition'] ?? '')));
        if (in_array($condition, ['fractured', 'impacted', 'bony_impacted'], true)) {
            $parts[] = $condition;
        }

        foreach (['teeth', 'surfaces', 'canals', 'units'] as $key) {
            $count = (int) ($factors[$key] ?? 1);
            if ($count > 1) {
                $parts[] = $key.' '.$count;
            }
        }

        $fdi = (int) ($factors['fdi_tooth'] ?? 0);
        if ($fdi > 0) {
            $parts[] = 'fdi '.$fdi;
        }

        return $parts ? '[TOOTH '.implode('; ', $parts).'] ' : '';
    }

    /**
     * Read factors back out of a note string.
     *
     * @return array{tooth_group?:string,condition?:string,teeth?:int,surfaces?:int,canals?:int,units?:int,fdi_tooth?:int}
     */
    public static function parse(?string $notes): array
    {
        if (! $notes || ! preg_match('/\[TOOTH\s+([^\]]*)\]/i', $notes, $match)) {
            return [];
        }

        $out = [];
        foreach (explode(';', $match[1]) as $rawToken) {
            $token = strtolower(trim(preg_replace('/\s+/', ' ', $rawToken)));
            if ($token === '') {
                continue;
            }

            if (in_array($token, self::toothGroups(), true)) {
                if ($token !== 'not_sure') {
                    $out['tooth_group'] = $token;
                }
                continue;
            }

            if (in_array($token, self::conditions(), true)) {
                if ($token !== 'not_sure') {
                    $out['condition'] = $token;
                }
                continue;
            }

            if (preg_match('/^(teeth|surfaces|canals|units|fdi)\s+(\d+)$/', $token, $number)) {
                $key = $number[1] === 'fdi' ? 'fdi_tooth' : $number[1];
                $out[$key] = (int) $number[2];
            }
        }

        return $out;
    }

    /** Free text with machine prefixes removed (for display only). */
    public static function strip(?string $notes): string
    {
        $text = preg_replace('/\[(?:TOOTH|EMERGENCY)[^\]]*\]/i', ' ', (string) $notes);

        return trim(preg_replace('/\s+/', ' ', (string) $text));
    }

    /** Short human-readable description of parsed tooth factors. */
    public static function describe(array $factors): string
    {
        $parts = [];
        $groups = ['incisor' => 'front tooth', 'canine' => 'canine', 'premolar' => 'premolar', 'molar' => 'molar'];
        $conditions = ['fractured' => 'fractured', 'impacted' => 'impacted', 'bony_impacted' => 'impacted in bone'];

        if (isset($groups[$factors['tooth_group'] ?? ''])) {
            $parts[] = $groups[$factors['tooth_group']];
        }
        if (isset($conditions[$factors['condition'] ?? ''])) {
            $parts[] = $conditions[$factors['condition']];
        }
        foreach (['teeth' => 'teeth', 'surfaces' => 'surfaces', 'canals' => 'canals', 'units' => 'units'] as $key => $label) {
            if (($factors[$key] ?? 1) > 1) {
                $parts[] = $factors[$key].' '.$label;
            }
        }
        if (! empty($factors['fdi_tooth'])) {
            $parts[] = 'FDI '.$factors['fdi_tooth'];
        }

        return implode(' · ', $parts);
    }
}
