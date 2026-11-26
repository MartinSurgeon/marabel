<?php
/**
 * Remark Bank — ready-made remarks for the quick picker.
 *
 * Kept in code (not only in predefined_remarks) so every install has a full,
 * grouped list without running a migration. Remarks people save themselves
 * still live in predefined_remarks and appear in a "Saved" group.
 *
 * Groups hold 5–6 remarks each so the user scans a short list, not 30 lines.
 */

class RemarkBank {

    /** Longest remark the report card can show comfortably. */
    public const MAX_LENGTH = 300;

    /** Picker label for remarks saved by users, per category. */
    private const SAVED_LABEL = [
        'teacher'    => 'Saved by teachers',
        'headmaster' => 'Saved remarks',
    ];

    public const BANKS = [
        // ── Class teacher's remarks ──────────────────────────────
        'teacher' => [
            [
                'key'     => 'excellent',
                'label'   => 'Excellent',
                'remarks' => [
                    'An excellent performance. Keep it up.',
                    'Very hardworking and focused. Keep up the good work.',
                    'Shows good understanding of classwork. Keep it up.',
                    'Shows interest in learning and asks relevant questions.',
                    'A brilliant student who takes studies seriously.',
                    'Outstanding effort this term. Well done.',
                ],
            ],
            [
                'key'     => 'good',
                'label'   => 'Good progress',
                'remarks' => [
                    'A hardworking student with steady progress.',
                    'Has improved significantly this term. Well done.',
                    'A good performance. Aim higher next term.',
                    'Works well and completes tasks on time.',
                    'A promising student who can do even better with more effort.',
                    'Good effort this term. Keep improving.',
                ],
            ],
            [
                'key'     => 'average',
                'label'   => 'Can do better',
                'remarks' => [
                    'Performance is satisfactory but there is room for improvement.',
                    'Can do better with more effort and concentration.',
                    'An average performance. Needs to study harder.',
                    'Has potential but must take studies more seriously.',
                    'Should read more and practise at home.',
                ],
            ],
            [
                'key'     => 'improve',
                'label'   => 'Needs improvement',
                'remarks' => [
                    'Needs to participate more actively in class.',
                    'Should pay more attention during lessons.',
                    'Needs to improve on homework submission.',
                    'Needs extra support in reading and writing.',
                    'Must work harder. Support at home is encouraged.',
                    'Must be regular and punctual in school.',
                ],
            ],
            [
                'key'     => 'conduct',
                'label'   => 'Conduct & character',
                'remarks' => [
                    'Demonstrates good behaviour and respect towards others.',
                    'Well-behaved, obedient and respectful.',
                    'Neat, punctual and regular in school.',
                    'Helpful and works well with classmates.',
                    'Should be more disciplined in class.',
                    'Talks too much in class. Needs to be more focused.',
                ],
            ],
        ],

        // ── Headteacher's comments ───────────────────────────────
        'headmaster' => [
            [
                'key'     => 'excellent',
                'label'   => 'Excellent',
                'remarks' => [
                    'Excellent performance. Keep it up.',
                    'Outstanding results. The school is proud of you.',
                    'A commendable effort this term.',
                    'A disciplined student. Keep striving for excellence.',
                    'Keep up the good work and remain focused.',
                ],
            ],
            [
                'key'     => 'good',
                'label'   => 'Good progress',
                'remarks' => [
                    'Good performance. Aim higher next term.',
                    'Performance is improving. Keep pushing forward.',
                    'Steady progress. Keep working hard.',
                    'Exhibits good character. Maintain it.',
                    'A good term. Aim for excellence next term.',
                ],
            ],
            [
                'key'     => 'average',
                'label'   => 'Can do better',
                'remarks' => [
                    'Shows potential. Work harder to achieve better results.',
                    'A satisfactory performance. More effort is required.',
                    'Can do better with more seriousness.',
                    'An average performance. Aim higher next term.',
                ],
            ],
            [
                'key'     => 'improve',
                'label'   => 'Needs improvement',
                'remarks' => [
                    'Needs to take studies more seriously.',
                    'Parents are encouraged to support learning at home.',
                    'Weak performance. Extra effort and support are needed.',
                    'Must improve attendance and punctuality.',
                    'Needs close supervision at home and in school.',
                ],
            ],
            [
                'key'     => 'promotion',
                'label'   => 'Promotion',
                'remarks' => [
                    'Recommended for promotion.',
                    'Promoted to the next class.',
                    'Promoted. Keep up the good work.',
                    'Promoted on trial. Must work harder.',
                    'Advised to repeat the class.',
                ],
            ],
        ],
    ];

    /**
     * Picker groups for a category: the built-in bank, then any remarks
     * people saved that are not already in it.
     *
     * @return array<int, array{key: string, label: string, remarks: string[]}>
     */
    public static function groups(string $category): array {
        $groups = self::BANKS[$category] ?? [];

        $saved = DB::query(
            "SELECT content FROM predefined_remarks
             WHERE category = ?
             ORDER BY is_system DESC, content ASC",
            [$category]
        );

        $seen  = array_flip(array_map([self::class, 'normalise'], self::builtIn($category)));
        $extra = [];
        foreach ($saved as $row) {
            $text = trim((string)$row['content']);
            $norm = self::normalise($text);
            if ($text === '' || isset($seen[$norm])) continue;
            $seen[$norm] = true;
            $extra[] = $text;
        }

        if ($extra) {
            $groups[] = ['key' => 'saved', 'label' => self::SAVED_LABEL[$category] ?? 'Saved remarks', 'remarks' => $extra];
        }
        return $groups;
    }

    /** Label the picker uses for the "saved" group of a category. */
    public static function savedLabel(string $category): string {
        return self::SAVED_LABEL[$category] ?? 'Saved remarks';
    }

    /** True if the text is already one of the built-in remarks for the category. */
    public static function isBuiltIn(string $text, string $category): bool {
        $norm = self::normalise($text);
        foreach (self::builtIn($category) as $remark) {
            if (self::normalise($remark) === $norm) return true;
        }
        return false;
    }

    /** @return string[] */
    private static function builtIn(string $category): array {
        $bank = self::BANKS[$category] ?? [];
        return $bank ? array_merge(...array_column($bank, 'remarks')) : [];
    }

    /** Case- and spacing-insensitive form used to spot duplicates. */
    private static function normalise(string $text): string {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($text)));
    }
}
