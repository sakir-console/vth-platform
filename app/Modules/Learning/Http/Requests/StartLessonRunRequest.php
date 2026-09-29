<?php

namespace App\Modules\Learning\Http\Requests;

/**
 * L4: start or resume a lesson run of a placed lesson. The class subject and
 * the lesson come from the path; the body carries only `request_key`.
 */
final class StartLessonRunRequest extends LearnerWriteRequest {}
