<?php

namespace App\Modules\Assessment\Http\Requests\Concerns;

use Illuminate\Validation\Validator;

/**
 * The per-GET query allow-list of spec §7.4 (D-213): a Phase 5 GET accepts
 * exactly the query keys its Form Request lists, and any other key (`sort`,
 * `order`, `institute_id`, `student_user_id`, `enrollment_id`, an unknown
 * key …) answers 422 validation.failed with the `prohibited` message at that
 * key. A request lists its keys in allowedQueryKeys() (an empty list for the
 * GETs that take none) and returns queryKeyChecks() from its after() hook:
 *
 *     public function after(): array
 *     {
 *         return [...$this->queryKeyChecks(), …];
 *     }
 *
 * Only the query string is checked, never a body, so the check is the same
 * for every client.
 */
trait AllowsQueryKeys
{
    /**
     * The query keys this GET accepts.
     *
     * @return list<string>
     */
    abstract protected function allowedQueryKeys(): array;

    /**
     * @return list<callable(Validator): void>
     */
    protected function queryKeyChecks(): array
    {
        return [function (Validator $validator): void {
            foreach ($this->unlistedQueryKeys() as $key) {
                $validator->errors()->add($key, (string) __('validation.prohibited', ['attribute' => $validator->getDisplayableAttribute($key)]));
            }
        }];
    }

    /**
     * The query keys of this request that are not on its allow-list, in
     * request order.
     *
     * @return list<string>
     */
    protected function unlistedQueryKeys(): array
    {
        $allowed = $this->allowedQueryKeys();

        return array_values(array_filter(
            array_map(fn (int|string $key): string => (string) $key, array_keys($this->query->all())),
            fn (string $key): bool => ! in_array($key, $allowed, true),
        ));
    }
}
