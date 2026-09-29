<?php

/*
| Phase 4 check question tables T1–T7 (spec §3.3): columns, named foreign
| keys, uniques, indexes and CHECKs; and the raw rows the database refuses
| whatever the Actions do (two correct options, options or items on the
| wrong question type, a concept the version does not declare, a question
| of another version, answer ranges, unknown types).
*/

require_once __DIR__.'/../../Helpers/Learning.php';

use App\Modules\Content\Enums\ContentAnchor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->author = curriculumAuthor();
    $this->reviewer = curriculumReviewer();
    $this->outline = publishedOutline(curriculumFor($this->author), $this->author, $this->reviewer);
    $pin = $this->outline['version'];
    $this->version = contentVersionFor(contentFor($pin->curriculum, $this->author), $pin, $this->author, $this->outline['topics'][0]);
    contentConceptFor($this->version, $this->outline['concepts']['first']);
    $this->otherVersion = contentVersionFor(contentFor($pin->curriculum, $this->author, ContentAnchor::Concept), $pin, $this->author);
    contentConceptFor($this->otherVersion, $this->outline['concepts']['second']);
});

it('declares the check question tables exactly', function (string $table, array $columns, array $foreignKeys, array $uniques, array $indexes, array $checks) {
    expect(p4Columns($table))->toBe($columns)
        ->and(p4ForeignKeys($table))->toBe($foreignKeys)
        ->and(p4Indexes($table, true))->toBe($uniques)
        ->and(p4Indexes($table, false))->toBe($indexes)
        ->and(p4ConstraintNames($table, 'CHECK'))->toBe(collect($checks)->map(fn (string $name): string => "{$table}_{$name}_check")->sort()->values()->all());
})->with([
    'T1' => ['content_check_questions',
        ['id' => 'char(26)', 'content_version_id' => 'char(26)', 'lineage_id' => 'char(26)', 'position' => 'tinyint unsigned', 'type' => 'varchar(8)', 'number_answer' => 'int null', 'created_at' => 'timestamp null', 'updated_at' => 'timestamp null'],
        ['content_check_questions_version_fk' => ['content_versions', ['content_version_id'], ['id']]],
        [
            'content_check_questions_draw_scope_unique' => ['id', 'content_version_id', 'type', 'lineage_id'],
            'content_check_questions_lineage_unique' => ['content_version_id', 'lineage_id'],
            'content_check_questions_type_scope_unique' => ['id', 'type'],
            'content_check_questions_version_scope_unique' => ['id', 'content_version_id'],
        ],
        ['content_check_questions_order_index' => ['content_version_id', 'position']],
        ['number', 'number_range', 'position', 'type'],
    ],
    'T2' => ['content_check_question_translations',
        ['content_check_question_id' => 'char(26)', 'locale' => 'varchar(8)', 'prompt' => 'varchar(300) null', 'explanation' => 'varchar(500) null', 'hint' => 'varchar(200) null', 'created_at' => 'timestamp null', 'updated_at' => 'timestamp null'],
        ['content_check_question_translations_question_fk' => ['content_check_questions', ['content_check_question_id'], ['id']]],
        [],
        [],
        ['explanation', 'hint', 'locale', 'not_empty', 'prompt'],
    ],
    'T3' => ['content_check_question_concepts',
        ['content_check_question_id' => 'char(26)', 'content_version_id' => 'char(26)', 'learning_concept_id' => 'char(26)', 'created_at' => 'timestamp'],
        [
            'content_check_question_concepts_concept_fk' => ['content_version_concepts', ['content_version_id', 'learning_concept_id'], ['content_version_id', 'learning_concept_id']],
            'content_check_question_concepts_question_fk' => ['content_check_questions', ['content_check_question_id', 'content_version_id'], ['id', 'content_version_id']],
        ],
        ['content_check_question_concepts_scope_unique' => ['content_check_question_id', 'learning_concept_id']],
        [
            'content_check_question_concepts_concept_fk_index' => ['content_version_id', 'learning_concept_id'],
            'content_check_question_concepts_lookup_index' => ['learning_concept_id', 'content_version_id'],
            'content_check_question_concepts_question_fk_index' => ['content_check_question_id', 'content_version_id'],
        ],
        [],
    ],
    'T4' => ['content_check_options',
        ['id' => 'char(26)', 'content_check_question_id' => 'char(26)', 'question_type' => 'varchar(8)', 'lineage_id' => 'char(26)', 'position' => 'tinyint unsigned', 'is_correct' => 'tinyint(1)', 'correct_question_id' => 'char(26) null stored', 'created_at' => 'timestamp null', 'updated_at' => 'timestamp null'],
        ['content_check_options_question_fk' => ['content_check_questions', ['content_check_question_id', 'question_type'], ['id', 'type']]],
        [
            'content_check_options_answer_scope_unique' => ['id', 'content_check_question_id', 'is_correct'],
            'content_check_options_correct_unique' => ['correct_question_id'],
            'content_check_options_lineage_unique' => ['content_check_question_id', 'lineage_id'],
        ],
        [
            'content_check_options_order_index' => ['content_check_question_id', 'position'],
            'content_check_options_question_fk_index' => ['content_check_question_id', 'question_type'],
        ],
        ['position', 'type'],
    ],
    'T5' => ['content_check_option_translations',
        ['content_check_option_id' => 'char(26)', 'locale' => 'varchar(8)', 'text' => 'varchar(150) null', 'feedback' => 'varchar(200) null', 'created_at' => 'timestamp null', 'updated_at' => 'timestamp null'],
        ['content_check_option_translations_option_fk' => ['content_check_options', ['content_check_option_id'], ['id']]],
        [],
        [],
        ['feedback', 'locale', 'not_empty', 'text'],
    ],
    'T6' => ['content_check_items',
        ['id' => 'char(26)', 'content_check_question_id' => 'char(26)', 'question_type' => 'varchar(8)', 'lineage_id' => 'char(26)', 'position' => 'tinyint unsigned', 'created_at' => 'timestamp null', 'updated_at' => 'timestamp null'],
        ['content_check_items_question_fk' => ['content_check_questions', ['content_check_question_id', 'question_type'], ['id', 'type']]],
        ['content_check_items_lineage_unique' => ['content_check_question_id', 'lineage_id']],
        [
            'content_check_items_order_index' => ['content_check_question_id', 'position'],
            'content_check_items_question_fk_index' => ['content_check_question_id', 'question_type'],
        ],
        ['position', 'type'],
    ],
    'T7' => ['content_check_item_translations',
        ['content_check_item_id' => 'char(26)', 'locale' => 'varchar(8)', 'text' => 'varchar(80) null', 'match_text' => 'varchar(80) null', 'feedback' => 'varchar(200) null', 'created_at' => 'timestamp null', 'updated_at' => 'timestamp null'],
        ['content_check_item_translations_item_fk' => ['content_check_items', ['content_check_item_id'], ['id']]],
        [],
        [],
        ['feedback', 'locale', 'match_text', 'not_empty', 'text'],
    ],
]);

it('keeps question types, positions and number answers in range', function () {
    $insert = fn (array $overrides) => DB::table('content_check_questions')->insert([
        'id' => newUlid(), 'content_version_id' => $this->version->id, 'lineage_id' => newUlid(), 'position' => 1, 'type' => 'choice', ...$overrides,
    ]);

    learningRefused(fn () => $insert(['type' => 'essay']));
    learningRefused(fn () => $insert(['type' => 'fraction']));
    learningRefused(fn () => $insert(['position' => 0]));
    learningRefused(fn () => $insert(['position' => 21]));
    learningRefused(fn () => $insert(['number_answer' => 5]));
    learningRefused(fn () => $insert(['type' => 'number', 'number_answer' => 100000]));
    learningRefused(fn () => $insert(['type' => 'number', 'number_answer' => -100000]));
    learningRefused(fn () => $insert(['content_version_id' => newUlid()]));

    $insert(['position' => 20]);
    $insert(['type' => 'number', 'number_answer' => 99999]);
    $insert(['type' => 'number', 'number_answer' => -99999]);
    $insert(['type' => 'number', 'number_answer' => null]);

    foreach (['match', 'order', 'blank'] as $type) {
        $insert(['type' => $type]);
    }

    $question = checkQuestionFor($this->version);
    learningRefused(fn () => $insert(['lineage_id' => $question->lineage_id]));

    expect(DB::table('content_check_questions')->count())->toBe(8);
});

it('allows at most one correct option, and options only on choice and blank questions', function () {
    $choice = checkQuestionFor($this->version, 'choice', 1, $this->outline['concepts']['first']);
    $blank = checkQuestionFor($this->version, 'blank', 2);

    checkOptionFor($choice, 1, true);
    checkOptionFor($choice, 2);
    learningRefused(fn () => checkOptionFor($choice, 3, true));
    checkOptionFor($blank, 1, true);

    foreach (['number', 'match', 'order'] as $position => $type) {
        $question = checkQuestionFor($this->version, $type, $position + 3);
        learningRefused(fn () => checkOptionFor($question, 1, true));
        learningRefused(fn () => checkOptionFor($question, 1, false, ['question_type' => 'choice']));
    }

    learningRefused(fn () => checkOptionFor($choice, 3, false, ['question_type' => 'blank']));
    learningRefused(fn () => checkOptionFor($choice, 5));
    learningRefused(fn () => checkOptionFor($choice, 0));
    learningRefused(fn () => checkOptionFor($choice, 4, false, ['lineage_id' => DB::table('content_check_options')->where('content_check_question_id', $choice->id)->value('lineage_id')]));

    $correct = DB::table('content_check_options')->whereNotNull('correct_question_id')->pluck('correct_question_id')->sort()->values()->all();

    expect(DB::table('content_check_options')->count())->toBe(3)
        ->and($correct)->toEqualCanonicalizing([$choice->id, $blank->id]);
});

it('swaps the correct option without a unique clash inside one statement order', function () {
    $choice = checkQuestionFor($this->version);
    $first = checkOptionFor($choice, 1, true);
    $second = checkOptionFor($choice, 2);

    DB::table('content_check_options')->where('id', $first->id)->update(['is_correct' => false]);
    DB::table('content_check_options')->where('id', $second->id)->update(['is_correct' => true]);

    expect(DB::table('content_check_options')->where('content_check_question_id', $choice->id)->where('is_correct', true)->value('id'))->toBe($second->id);
});

it('allows items only on match and order questions, at positions 1–5', function () {
    $match = checkQuestionFor($this->version, 'match', 1);
    $order = checkQuestionFor($this->version, 'order', 2);

    foreach (range(1, 5) as $position) {
        checkItemFor($order, $position);
    }

    checkItemFor($match, 1);
    learningRefused(fn () => checkItemFor($order, 6));
    learningRefused(fn () => checkItemFor($order, 0));
    learningRefused(fn () => checkItemFor($match, 2, ['question_type' => 'order']));
    learningRefused(fn () => checkItemFor($match, 2, ['lineage_id' => DB::table('content_check_items')->where('content_check_question_id', $match->id)->value('lineage_id')]));

    foreach (['choice', 'number', 'blank'] as $index => $type) {
        $question = checkQuestionFor($this->version, $type, $index + 3);
        learningRefused(fn () => checkItemFor($question, 1));
        learningRefused(fn () => checkItemFor($question, 1, ['question_type' => 'match']));
    }

    expect(DB::table('content_check_items')->count())->toBe(6);
});

it('links a question only to a concept its own version declares', function () {
    $question = checkQuestionFor($this->version);
    $link = fn (array $overrides) => DB::table('content_check_question_concepts')->insert([
        'content_check_question_id' => $question->id, 'content_version_id' => $this->version->id, 'learning_concept_id' => $this->outline['concepts']['first']->id, ...$overrides,
    ]);

    // A concept of the curriculum version that this lesson does not declare.
    learningRefused(fn () => $link(['learning_concept_id' => $this->outline['concepts']['second']->id]));
    // The other version declares the concept, but the question is not of that version.
    learningRefused(fn () => $link(['content_version_id' => $this->otherVersion->id, 'learning_concept_id' => $this->outline['concepts']['second']->id]));
    learningRefused(fn () => $link(['learning_concept_id' => learningConceptFor('not_in_the_pin', $this->author)->id]));

    $link([]);
    learningRefused(fn () => $link([]));

    expect(DB::table('content_check_question_concepts')->count())->toBe(1);
});

it('keeps question, option and item texts within their lengths and never empty', function () {
    $question = checkQuestionFor($this->version, 'match');
    $choice = checkQuestionFor($this->version, 'choice', 2);
    $option = checkOptionFor($choice, 1, true);
    $item = checkItemFor($question, 1);
    $questionText = fn (array $overrides) => DB::table('content_check_question_translations')->insert(['content_check_question_id' => $question->id, 'locale' => 'en', ...$overrides]);
    $optionText = fn (array $overrides) => DB::table('content_check_option_translations')->insert(['content_check_option_id' => $option->id, 'locale' => 'en', ...$overrides]);
    $itemText = fn (array $overrides) => DB::table('content_check_item_translations')->insert(['content_check_item_id' => $item->id, 'locale' => 'en', ...$overrides]);

    learningRefused(fn () => $questionText([]));
    learningRefused(fn () => $questionText(['prompt' => '']));
    learningRefused(fn () => $questionText(['hint' => '']));
    learningRefused(fn () => $questionText(['explanation' => '']));
    learningRefused(fn () => $questionText(['prompt' => 'Match', 'locale' => 'fr']));
    learningRefused(fn () => $optionText([]));
    learningRefused(fn () => $optionText(['text' => '']));
    learningRefused(fn () => $optionText(['feedback' => '']));
    learningRefused(fn () => $itemText([]));
    learningRefused(fn () => $itemText(['match_text' => '']));
    learningRefused(fn () => $itemText(['text' => str_repeat('a', 81)]));

    $questionText(['prompt' => str_repeat('প', 300), 'explanation' => str_repeat('ব', 500), 'hint' => str_repeat('ই', 200)]);
    $optionText(['feedback' => str_repeat('ফ', 200)]);
    $itemText(['match_text' => str_repeat('ম', 80), 'feedback' => str_repeat('ফ', 200)]);

    expect(DB::table('content_check_question_translations')->where('locale', 'en')->count())->toBe(1)
        ->and(DB::table('content_check_option_translations')->where('locale', 'en')->count())->toBe(1)
        ->and(DB::table('content_check_item_translations')->where('locale', 'en')->count())->toBe(1);
});
