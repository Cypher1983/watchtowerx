<?php

declare(strict_types=1);

namespace App\Services\Security;

/**
 * A letter for a set of open findings, so a site or server reads at a glance:
 * F with anything critical, D with several high findings, C with one or two,
 * B with medium ones only, A with nothing worse than low.
 */
final class SecurityGrade
{
    /** This many high findings make a D rather than a C. */
    private const MANY_HIGH = 3;

    /**
     * @param  array<string, int>  $counts  open findings per severity
     */
    public static function for(array $counts): string
    {
        return match (true) {
            ($counts['critical'] ?? 0) > 0 => 'F',
            ($counts['high'] ?? 0) >= self::MANY_HIGH => 'D',
            ($counts['high'] ?? 0) > 0 => 'C',
            ($counts['medium'] ?? 0) > 0 => 'B',
            default => 'A',
        };
    }

    /**
     * What each grade means, best first, in the words the page shows.
     *
     * @return list<array{grade: string, rule: string}>
     */
    public static function legend(): array
    {
        return [
            ['grade' => 'A', 'rule' => 'Nothing worse than low'],
            ['grade' => 'B', 'rule' => 'Medium, none high'],
            ['grade' => 'C', 'rule' => '1 or '.(self::MANY_HIGH - 1).' high'],
            ['grade' => 'D', 'rule' => self::MANY_HIGH.' or more high'],
            ['grade' => 'F', 'rule' => 'Any critical'],
        ];
    }

    /**
     * The fewest findings to resolve for a better grade, and the grade that
     * leaves: not always the next letter, as an F with nothing else open
     * becomes an A. Null when the grade is already an A.
     *
     * @param  array<string, int>  $counts  open findings per severity
     */
    public static function nextStep(array $counts): ?string
    {
        $grade = self::for($counts);

        if ($grade === 'A') {
            return null;
        }

        $severity = match ($grade) {
            'F' => 'critical',
            'D', 'C' => 'high',
            default => 'medium',
        };
        $open = $counts[$severity];
        $left = $grade === 'D' ? self::MANY_HIGH - 1 : 0;
        $resolve = $open - $left;
        $better = self::for([$severity => $left] + $counts);

        $what = match (true) {
            $left > 0 => "{$resolve} of the {$open} {$severity} findings",
            $open === 1 => "the {$severity} finding",
            default => "all {$open} {$severity} findings",
        };

        return "Resolve {$what} to reach {$better}.";
    }
}
