<?php

namespace App\Modules\Curriculum\Models;

use App\Modules\Curriculum\Enums\CurriculumVersionStatus;
use App\Modules\Curriculum\Enums\SectionTerm;
use App\Modules\IdentityAccess\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A textbook edition of a curriculum. Only drafts are written, only by their
 * author; published versions are immutable.
 *
 * @property string $id
 * @property string $curriculum_id
 * @property string $subject_id
 * @property int $version_number
 * @property CurriculumVersionStatus $status
 * @property string $textbook_edition
 * @property SectionTerm $section_term
 * @property int|null $page_count
 * @property string $author_user_id
 * @property string|null $source_version_id
 * @property Carbon|null $submitted_at
 * @property string|null $document_sha256
 * @property Carbon|null $published_at
 * @property string|null $published_by_user_id
 * @property Carbon|null $superseded_at
 * @property Carbon|null $discarded_at
 * @property string|null $discarded_by_user_id
 * @property int $version
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class CurriculumVersion extends Model
{
    use HasUlids;

    /**
     * Generated columns are computed by the database and never written.
     *
     * @var list<string>
     */
    protected $guarded = ['open_curriculum_id', 'current_curriculum_id'];

    protected function casts(): array
    {
        return [
            'status' => CurriculumVersionStatus::class,
            'section_term' => SectionTerm::class,
            'version_number' => 'integer',
            'page_count' => 'integer',
            'submitted_at' => 'datetime',
            'published_at' => 'datetime',
            'superseded_at' => 'datetime',
            'discarded_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    /** @return BelongsTo<Curriculum, $this> */
    public function curriculum(): BelongsTo
    {
        return $this->belongsTo(Curriculum::class);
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

    /** @return HasMany<CurriculumVersionTranslation, $this> */
    public function translations(): HasMany
    {
        return $this->hasMany(CurriculumVersionTranslation::class);
    }

    /** @return HasMany<CurriculumChapter, $this> */
    public function chapters(): HasMany
    {
        return $this->hasMany(CurriculumChapter::class)->orderBy('number')->orderBy('id');
    }

    /** @return HasMany<CurriculumTopic, $this> */
    public function topics(): HasMany
    {
        return $this->hasMany(CurriculumTopic::class);
    }

    /** @return HasMany<CurriculumExercise, $this> */
    public function exercises(): HasMany
    {
        return $this->hasMany(CurriculumExercise::class);
    }

    /** @return HasMany<CurriculumVersionConcept, $this> */
    public function concepts(): HasMany
    {
        return $this->hasMany(CurriculumVersionConcept::class)->orderBy('position');
    }

    /** @return HasMany<CurriculumTopicConcept, $this> */
    public function topicConcepts(): HasMany
    {
        return $this->hasMany(CurriculumTopicConcept::class);
    }

    /** @return HasMany<CurriculumConceptPrerequisite, $this> */
    public function prerequisites(): HasMany
    {
        return $this->hasMany(CurriculumConceptPrerequisite::class);
    }

    /** @return HasMany<CurriculumVersionEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(CurriculumVersionEvent::class);
    }
}
