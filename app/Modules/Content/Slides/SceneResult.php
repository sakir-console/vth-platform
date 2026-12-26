<?php

namespace App\Modules\Content\Slides;

/**
 * The outcome of SceneValidator::validate(): the normalised scene when the
 * input is valid, otherwise the problems found. A problem is the path of the
 * offending field inside the scene (`slides.2.hotspots.1.steps.0.layer`, ''
 * for the scene itself), a short machine code that names a
 * `content.validation.scene_<code>` message, and the values that message
 * mentions (`min`, `max`).
 */
final readonly class SceneResult
{
    /**
     * @param  array<string, mixed>|null  $scene  the normalised scene, null when there are problems
     * @param  list<array{path: string, code: string, replace: array<string, int|float|string>}>  $errors
     */
    public function __construct(
        public ?array $scene,
        public array $errors,
    ) {}

    public function ok(): bool
    {
        return $this->errors === [];
    }

    /**
     * The code of the first problem, or null when the scene is valid.
     */
    public function firstCode(): ?string
    {
        return $this->errors[0]['code'] ?? null;
    }
}
