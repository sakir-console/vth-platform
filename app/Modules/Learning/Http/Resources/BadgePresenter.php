<?php

namespace App\Modules\Learning\Http\Resources;

use App\Modules\Content\Support\LocaleResolver;
use App\Modules\Learning\Support\RewardRules;
use App\Modules\Learning\Support\VersionConcepts;

/**
 * BadgeView and RewardDelta (spec §9.1). A topic badge is named by its
 * topic's reviewed title in the curriculum version stored on the award, in
 * that curriculum's resolved language (D-194, D-137); each version's outline
 * is read once per presenter.
 */
final class BadgePresenter
{
    /** @var array<string, VersionConcepts> */
    private array $versions = [];

    /**
     * @param  object{badge_key: string, instance_key: string|null, curriculum_version_id: string|null, local_date: string}  $badge
     * @return array{key: string, topic: array{title: string, lang: string}|null, earned_on: string}
     */
    public function view(object $badge, string $requestedLocale): array
    {
        return [
            'key' => (string) $badge->badge_key,
            'topic' => $this->topic($badge->instance_key, $badge->curriculum_version_id, $requestedLocale),
            'earned_on' => substr((string) $badge->local_date, 0, 10),
        ];
    }

    /**
     * A RewardDelta: the stars in the order they were written (§6.14 star
     * order, then id) with their sum, and the badges.
     *
     * @param  array{stars: list<object>, badges: list<object>}  $rows
     * @return array{stars: int, awards: list<array{reason: string, amount: int}>, badges: list<array<string, mixed>>}
     */
    public function delta(array $rows, string $requestedLocale): array
    {
        $order = array_flip(RewardRules::STAR_ORDER);
        $stars = $rows['stars'];
        usort($stars, fn (object $a, object $b): int => [(string) $a->occurred_at, $order[$a->reason] ?? 99, (string) $a->id] <=> [(string) $b->occurred_at, $order[$b->reason] ?? 99, (string) $b->id]);
        $catalogue = array_flip(RewardRules::BADGE_ORDER);
        $badges = $rows['badges'];
        usort($badges, fn (object $a, object $b): int => [(string) $a->occurred_at, $catalogue[$a->badge_key] ?? 99, (string) $a->id] <=> [(string) $b->occurred_at, $catalogue[$b->badge_key] ?? 99, (string) $b->id]);

        return [
            'stars' => array_sum(array_map(fn (object $star): int => (int) $star->amount, $stars)),
            'awards' => array_map(fn (object $star): array => ['reason' => (string) $star->reason, 'amount' => (int) $star->amount], $stars),
            'badges' => array_map(fn (object $badge): array => $this->view($badge, $requestedLocale), $badges),
        ];
    }

    /**
     * @return array{title: string, lang: string}|null
     */
    private function topic(?string $lineageId, ?string $versionId, string $requestedLocale): ?array
    {
        if ($lineageId === null || $versionId === null) {
            return null;
        }

        $version = $this->versions[$versionId] ??= VersionConcepts::load($versionId);
        $locale = $version->locale($requestedLocale);
        $topic = $version->topicByLineage($lineageId);

        return ['title' => $topic === null ? '' : (LocaleResolver::pick($topic['title'], $locale) ?? ''), 'lang' => $locale];
    }
}
