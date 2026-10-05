<?php

namespace App\Modules\Content\Support;

/**
 * The language a lesson or a curriculum tree is delivered in (spec §5.10,
 * D-137). Bangla is the default and the fallback. The request locale is
 * used only when the version is complete in it: English is all-or-nothing,
 * so a version with some English but not all of it is delivered in Bangla.
 * The curriculum tree and the lesson resolve their locale independently.
 */
final class LocaleResolver
{
    public const FALLBACK = 'bn';

    /**
     * @return array{locale: string, available_locales: list<string>}
     */
    public static function resolve(string $requested, bool $completeInEnglish): array
    {
        return [
            'locale' => $requested === 'en' && $completeInEnglish ? 'en' : self::FALLBACK,
            'available_locales' => $completeInEnglish ? ['bn', 'en'] : ['bn'],
        ];
    }

    /**
     * @param  array<string, mixed>  $state  ContentProblems::state() of the version
     * @return array{locale: string, available_locales: list<string>}
     */
    public static function lesson(array $state, string $requested): array
    {
        return self::resolve($requested, ContentProblems::completeIn($state, 'en'));
    }

    /**
     * @param  array<string, mixed>  $outline  a CurriculumOutline
     * @return array{locale: string, available_locales: list<string>}
     */
    public static function curriculum(array $outline, string $requested): array
    {
        return self::resolve($requested, self::curriculumCompleteInEnglish($outline));
    }

    /**
     * Whether every text Bangla requires in a curriculum version has English:
     * the textbook title, chapter and topic titles and concept names, and
     * (Phase 5, spec §5.1) the title, learner title and guardian tip of
     * every catalogued misconception.
     *
     * @param  array<string, mixed>  $outline
     */
    public static function curriculumCompleteInEnglish(array $outline): bool
    {
        if (($outline['textbook_title']['en'] ?? null) === null) {
            return false;
        }

        foreach ($outline['chapters'] as $chapter) {
            if ($chapter['title']['en'] === null) {
                return false;
            }

            foreach ($chapter['topics'] as $topic) {
                if ($topic['title']['en'] === null) {
                    return false;
                }
            }
        }

        foreach ($outline['concepts'] as $concept) {
            if ($concept['name']['en'] === null) {
                return false;
            }
        }

        foreach ($outline['misconceptions'] ?? [] as $misconception) {
            foreach (['title', 'learner_title', 'guardian_tip'] as $field) {
                if (($misconception[$field]['en'] ?? null) === null) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * A {bn, en} text in the resolved locale, falling back to Bangla.
     *
     * @param  array{bn?: string|null, en?: string|null}  $text
     */
    public static function pick(array $text, string $locale): ?string
    {
        return $text[$locale] ?? $text[self::FALLBACK] ?? null;
    }
}
