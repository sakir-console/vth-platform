<?php

namespace App\Modules\Learning\Support;

/**
 * What the foundation walker asks about a concept (spec §6.8). The walk's
 * Action implements it over the student's mastery states and the material
 * lookups of the walk's pinned curriculum version (WalkOracle, one snapshot
 * per transaction); tests supply stubs.
 */
interface Oracle
{
    public function mastered(string $conceptId): bool;

    public function probeMaterial(string $conceptId): bool;

    public function learnMaterial(string $conceptId): bool;

    public function relearnMaterial(string $conceptId): bool;
}
