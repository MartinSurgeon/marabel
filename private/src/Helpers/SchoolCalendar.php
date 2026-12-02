<?php
/**
 * School calendar helpers shared by Academic Years & Terms and Session Transition:
 * the current term, readable dates, where a term stands today, and year names.
 */

class SchoolCalendar {

    /** The current (active) term with its year name, or null if none is set. */
    public static function current(): ?array {
        return DB::queryOne(
            "SELECT t.*, ay.year_name
             FROM terms t
             JOIN academic_years ay ON ay.id = t.academic_year_id
             WHERE t.is_active = 1
             ORDER BY t.id DESC LIMIT 1"
        );
    }

    /** Today in the school's time zone, as Y-m-d. */
    public static function today(): string {
        return date('Y-m-d');
    }

    /** "14 Aug 2026", or '' when there is no date. */
    public static function date(?string $d): string {
        if (!$d || !strtotime($d)) return '';
        return date('j M Y', strtotime($d));
    }

    /**
     * "14 Aug – 18 Dec 2026", or "8 Sep 2026 – 15 Jan 2027" across years.
     * '' when neither date is set.
     */
    public static function range(?string $start, ?string $end): string {
        $s = $start ? strtotime($start) : false;
        $e = $end ? strtotime($end) : false;
        if ($s && $e) {
            return date('Y', $s) === date('Y', $e)
                ? date('j M', $s) . ' – ' . date('j M Y', $e)
                : date('j M Y', $s) . ' – ' . date('j M Y', $e);
        }
        if ($s) return 'From ' . date('j M Y', $s);
        if ($e) return 'Until ' . date('j M Y', $e);
        return '';
    }

    /** Whole days from $from to $to (negative when $to is earlier). */
    public static function daysBetween(string $from, string $to): int {
        return (int)round((strtotime($to) - strtotime($from)) / 86400);
    }

    /** "today", "tomorrow", "in 16 days", "yesterday", "3 days ago". */
    public static function relative(string $date, ?string $today = null): string {
        $n = self::daysBetween($today ?? self::today(), $date);
        return match (true) {
            $n === 0  => 'today',
            $n === 1  => 'tomorrow',
            $n === -1 => 'yesterday',
            $n > 1    => "in {$n} days",
            default   => abs($n) . ' days ago',
        };
    }

    /**
     * Where a term stands: current, finished, upcoming, or started (a later
     * term whose start date has passed while an earlier one is still current).
     * Terms before the current one are finished, whatever their dates say.
     * $term needs year_name; $current is the current term.
     */
    public static function phase(array $term, ?array $current, ?string $today = null): string {
        $today ??= self::today();
        if (!empty($term['is_active'])) return 'current';
        $started = !empty($term['start_date']) && $term['start_date'] <= $today;

        if ($current) {
            $here  = [(string)($term['year_name'] ?? ''), (int)$term['term_number']];
            $there = [(string)$current['year_name'], (int)$current['term_number']];
            if ($here < $there) return 'finished';
            return $started ? 'started' : 'upcoming';
        }
        if (!empty($term['end_date']) && $term['end_date'] < $today) return 'finished';
        return $started ? 'started' : 'upcoming';
    }

    /** Share of the term that has passed, 0–100, or null without both dates. */
    public static function progress(array $term, ?string $today = null): ?int {
        if (empty($term['start_date']) || empty($term['end_date'])) return null;
        $total = self::daysBetween($term['start_date'], $term['end_date']);
        if ($total <= 0) return null;
        $done = self::daysBetween($term['start_date'], $today ?? self::today());
        return max(0, min(100, (int)round($done / $total * 100)));
    }

    /** A valid school-year name: "2026/2027" (the second year follows the first). */
    public static function validYearName(string $name): bool {
        return (bool)preg_match('#^(\d{4})/(\d{4})$#', $name, $m) && (int)$m[2] === (int)$m[1] + 1;
    }

    /** The year after "2026/2027" is "2027/2028"; '' if the name is not in that form. */
    public static function nextYearName(string $name): string {
        return preg_match('#^(\d{4})/\d{4}$#', $name, $m)
            ? ((int)$m[1] + 1) . '/' . ((int)$m[1] + 2)
            : '';
    }

    /** "1,204" — counts read faster with separators. */
    public static function n(int $n): string {
        return number_format($n);
    }

    /** "1 class", "14 classes" */
    public static function plural(int $n, string $one, ?string $many = null): string {
        return self::n($n) . ' ' . ($n === 1 ? $one : ($many ?? $one . 's'));
    }

    /** "a, b and c" */
    public static function listing(array $parts): string {
        $parts = array_values(array_filter($parts, fn($p) => $p !== ''));
        if (count($parts) < 2) return $parts[0] ?? '';
        $last = array_pop($parts);
        return implode(', ', $parts) . ' and ' . $last;
    }
}
