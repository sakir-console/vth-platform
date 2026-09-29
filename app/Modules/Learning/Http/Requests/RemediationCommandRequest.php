<?php

namespace App\Modules\Learning\Http\Requests;

/**
 * L13 and L14: open the walk's current step, or leave the walk. The walk
 * comes from the path; the body carries only `request_key` (the run's start
 * key on L13; validated only on L14, which is state-idempotent).
 */
final class RemediationCommandRequest extends LearnerWriteRequest {}
