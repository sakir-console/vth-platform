<?php

namespace App\Modules\Content\Models;

use App\Modules\Content\Enums\ContentAnchor;
use App\Modules\Content\Enums\ContentVersionStatus;
use App\Modules\Curriculum\Models\CurriculumExercise;
use App\Modules\Curriculum\Models\CurriculumTopic;
use App\Modules\Curriculum\Models\CurriculumVersion;
use App\Modules\IdentityAccess\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A version of a lesson, pinned to a published curriculum version. Only
 * drafts are written, only by their author.
 *
 * @property string $id
 * @property string $content_id
 * @property string $curriculum_id
 * @property ContentAnchor $anchor
 * @property string $curriculum_version_id
 * @property string|null $curriculum_topic_id
 * @property string|null $curriculum_exercise_id
 * @property int $version_number
 * @property ContentVersionStatus $status
 * @property int|null $page_start
 * @property int|null $page_end
 * @property int|null $estimated_minutes
 * @property string $author_user_id
 * @property string|null $source_version_id
 * @property Carbon|null $submitted_at
 * @property string|null $document_sha256
 * @property Carbon|null $published_at
 * @property string|null $published_by_user_id
 * @property Carbon|null $superseded_at
 * @property Carbon|null $withdrawn_at
 * @property string|null $withdrawn_by_user_id
 * @property Carbon|null $discarded_at
 * @property string|null $discarded_by_user_id
 * @property int $version
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class ContentVersion extends Model
{
    use HasUlids;

    protected function casts(): array
    {
        return [
            'anchor' => ContentAnchor::class,
            'status' => ContentVersionStatus::class,
            'version_number' => 'integer',
            'page_start' => 'integer',
            'page_end' => 'integer',
            'estimated_minutes' => 'integer',
            'submitted_at' => 'datetime',
            'published_at' => 'datetime',
            'superseded_at' => 'datetime',
            'withdrawn_at' => 'datetime',
            'discarded_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    /** @return BelongsTo<Content, $this> */
    public function content(): BelongsTo
    {
        return $this->belongsTo(Content::class);
    }

    /** @return BelongsTo<CurriculumVersion, $this> */
    public function curriculumVersion(): BelongsTo
    {
        return $this->belongsTo(CurriculumVersion::class);
    }

    /** @return BelongsTo<CurriculumTopic, $this> */
    public function topic(): BelongsTo
    {
        return $this->belongsTo(CurriculumTopic::class, 'curriculum_topic_id');
    }

    /** @return BelongsTo<CurriculumExercise, $this> */
    public function exercise(): BelongsTo
    {
        return $this->belongsTo(CurriculumExercise::class, 'curriculum_exercise_id');
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function publishedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by_user_id');
    }

    /** @return HasMany<ContentVersionTranslation, $this> */
    public function translations(): HasMany
    {
        return $this->hasMany(ContentVersionTranslation::class);
    }

    /** @return HasMany<ContentVersionConcept, $this> */
    public function concepts(): HasMany
    {
        return $this->hasMany(ContentVersionConcept::class);
    }

    /** @return HasMany<ContentBlock, $this> */
    public function blocks(): HasMany
    {
        return $this->hasMany(ContentBlock::class)->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<ContentVersionEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(ContentVersionEvent::class);
    }
}
