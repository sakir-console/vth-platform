<?php

namespace App\Modules\Learning\Support;

/**
 * Which questions a check round draws (D-161, spec §6.4), pure. Each pool
 * question is ranked by, in order: its lineage waiting unanswered in
 * another open, usable run of the student; already drawn in this run; its
 * lineage revealed to the student (drawn in a completed lesson or review
 * run); its lineage answered today; the time its lineage was last
 * answered (never answered first); its position; its id. The first $size
 * are taken and returned in position order.
 *
 * Phase 5 (spec §5.5, D-232): a trailing `$preferred` list of lineages (a
 * practice round's questions linked to its target misconception) ranks
 * right after "already drawn in this run". With the default `[]` every
 * Phase 4 draw is unchanged.
 */
final class RoundDraw
{
    /**
     * @param  list<array{id: string, lineage_id: string, position: int}>  $pool
     * @param  list<string>  $openElsewhere  lineages waiting in another open, usable run
     * @param  list<string>  $drawnInRun  question ids (or lineages) already drawn in this run
     * @param  list<string>  $revealed  lineages whose answers a completed lesson or review run showed
     * @param  list<string>  $answeredToday  lineages answered on the drawing transaction's date
     * @param  array<string, string>  $lastAnsweredAt  lineage => latest answer instant (Y-m-d H:i:s.u)
     * @param  list<string>  $preferred  lineages drawn before the others (Phase 5 practice)
     * @return list<string> the drawn question ids in position order
     */
    public static function select(array $pool, array $openElsewhere, array $drawnInRun, array $revealed, array $answeredToday, array $lastAnsweredAt, int $size, array $preferred = []): array
    {
        if ($size < 1 || $pool === []) {
            return [];
        }

        $openElsewhere = array_flip($openElsewhere);
        $drawnInRun = array_flip($drawnInRun);
        $revealed = array_flip($revealed);
        $answeredToday = array_flip($answeredToday);
        $preferred = array_flip($preferred);

        $ranked = array_map(fn (array $question): array => [
            'question' => $question,
            'rank' => [
                isset($openElsewhere[$question['lineage_id']]) ? 1 : 0,
                isset($drawnInRun[$question['id']]) || isset($drawnInRun[$question['lineage_id']]) ? 1 : 0,
                isset($preferred[$question['lineage_id']]) ? 0 : 1,
                isset($revealed[$question['lineage_id']]) ? 1 : 0,
                isset($answeredToday[$question['lineage_id']]) ? 1 : 0,
                (string) ($lastAnsweredAt[$question['lineage_id']] ?? ''),
                (int) $question['position'],
                (string) $question['id'],
            ],
        ], $pool);

        usort($ranked, fn (array $a, array $b): int => self::compare($a['rank'], $b['rank']));

        $drawn = array_map(fn (array $entry): array => $entry['question'], array_slice($ranked, 0, $size));

        usort($drawn, fn (array $a, array $b): int => [(int) $a['position'], (string) $a['id']] <=> [(int) $b['position'], (string) $b['id']]);

        return array_map(fn (array $question): string => (string) $question['id'], $drawn);
    }

    /**
     * @param  list<int|string>  $a
     * @param  list<int|string>  $b
     */
    private static function compare(array $a, array $b): int
    {
        foreach ($a as $index => $value) {
            $order = is_string($value) ? strcmp($value, (string) $b[$index]) : $value <=> $b[$index];

            if ($order !== 0) {
                return $order < 0 ? -1 : 1;
            }
        }

        return 0;
    }
}
