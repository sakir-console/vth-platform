<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Supported Locales
    |--------------------------------------------------------------------------
    |
    | Locales the API and web client can serve, in order of preference. The
    | first entry is the platform default. Adding a language means adding it
    | here and providing its translation files; missing keys fall back to
    | the application fallback locale (Bangla).
    |
    */

    'locales' => [
        'bn' => ['name' => 'Bangla', 'native' => 'বাংলা', 'dir' => 'ltr'],
        'en' => ['name' => 'English', 'native' => 'English', 'dir' => 'ltr'],
    ],

    'default_locale' => env('APP_LOCALE', 'bn'),

    /*
    |--------------------------------------------------------------------------
    | API
    |--------------------------------------------------------------------------
    */

    'api' => [
        'version' => 'v1',
    ],

    /*
    |--------------------------------------------------------------------------
    | Authentication (Phase 1C)
    |--------------------------------------------------------------------------
    |
    | bcrypt only uses the first 72 bytes of a password, so longer passwords
    | are rejected instead of being silently truncated.
    |
    */

    'auth' => [
        'password_min_length' => 8,
        'password_max_bytes' => 72,
        'token_ttl_days' => (int) env('VTH_TOKEN_TTL_DAYS', 90),
        'token_max_per_user' => (int) env('VTH_TOKEN_MAX_PER_USER', 10),
        'login_history_retention_days' => (int) env('VTH_LOGIN_HISTORY_RETENTION_DAYS', 180),
    ],

    /*
    |--------------------------------------------------------------------------
    | Platform administration (Phase 1D-A)
    |--------------------------------------------------------------------------
    |
    | The first Global Admin is created by a server console command with a
    | temporary password that must be changed within this many hours.
    |
    */

    'platform' => [
        'bootstrap_password_ttl_hours' => 24,
    ],

    /*
    |--------------------------------------------------------------------------
    | Institute registration (Phase 1D-A)
    |--------------------------------------------------------------------------
    |
    | Documents: PDF, JPG/JPEG and PNG up to 5 MB each and 5 per application
    | (uploads in progress count). max_rows also bounds removed documents
    | that are kept for reviewers. Cleanup removes abandoned upload
    | reservations, unreferenced files and never-submitted files of
    | withdrawn drafts.
    |
    */

    'institutes' => [
        'max_open_applications' => 3,
        'registrations_per_hour' => (int) env('VTH_INSTITUTE_REGISTRATIONS_PER_HOUR', 5),
        'documents' => [
            'disk' => 'institute_documents',
            'max_files' => 5,
            'max_rows' => 15,
            'max_bytes' => 5 * 1024 * 1024,
            'stale_upload_minutes' => 60,
            'orphan_file_hours' => 24,
            'withdrawn_draft_retention_days' => 30,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Instructors (Phase 1D-B)
    |--------------------------------------------------------------------------
    |
    | A person may have a limited number of open instructor applications (one
    | per institute). Accounts created by an Institute Admin get a temporary
    | password that must be changed at first sign-in within this many hours.
    |
    */

    'instructors' => [
        'max_open_applications' => 3,
        'registrations_per_hour' => (int) env('VTH_INSTRUCTOR_REGISTRATIONS_PER_HOUR', 5),
        'temporary_password_ttl_hours' => 72,
        'directory_results' => 20,
    ],

    /*
    |--------------------------------------------------------------------------
    | Guardians and students (Phase 1D-C)
    |--------------------------------------------------------------------------
    |
    | Student accounts are created only through a guardian's approved
    | application or by an Institute Admin. A child has at most this many
    | verified guardians; limits apply to open applications and to unresolved
    | link requests per guardian.
    |
    */

    'guardians' => [
        'registrations_per_hour' => (int) env('VTH_GUARDIAN_REGISTRATIONS_PER_HOUR', 5),
        'max_open_student_applications' => 5,
        'max_open_link_requests' => 5,
        'max_verified_guardians_per_student' => 4,
        'temporary_password_ttl_hours' => 72,
    ],

    /*
    |--------------------------------------------------------------------------
    | Curriculum and content (Phase 3)
    |--------------------------------------------------------------------------
    |
    | Limits of the whole-document saves (checked before validation rules are
    | built), of the private media library and of the Studio endpoints. Every
    | limiter is keyed by the user id. The two env() overrides exist only so
    | that repeated local browser-test runs do not hit 429.
    |
    */

    'curriculum' => ['max_chapters' => 30, 'max_topics_per_chapter' => 50, 'max_topics' => 400, 'max_exercises_per_topic' => 60,
        'max_exercises' => 1000, 'max_concepts' => 200, 'max_topic_concepts' => 20, 'max_prerequisites' => 400,
        'max_document_bytes' => 4 * 1024 * 1024],
    'content' => ['max_blocks_per_variant' => 40, 'max_blocks' => 120, 'max_concepts' => 10, 'refresher_max_blocks' => 12,
        'refresher_max_minutes' => 5, 'max_document_bytes' => 4 * 1024 * 1024,
        'media' => ['disk' => 'content_media', 'image_max_bytes' => 5 * 1024 * 1024, 'image_max_side' => 4096,
            'image_min_side' => 16, 'image_max_pixels' => 16777216, 'image_output_max_side' => 1600, 'image_output_max_bytes' => 3 * 1024 * 1024,
            'jpeg_quality' => 82, 'audio_max_bytes' => 4 * 1024 * 1024, 'audio_min_frames' => 10,
            // Phase 4 (D-189): was 60, then 300; a PDF deck uploads one picture per page. O-16: 600, so a PowerPoint
            // scene deck (up to 150 distinct pictures, in Bangla and in English) can be imported twice an hour.
            'uploads_per_hour' => (int) env('VTH_CONTENT_MEDIA_UPLOADS_PER_HOUR', 600), 'streams_per_minute' => 600,
            'max_total_bytes' => 20 * 1024 * 1024 * 1024,
            'stale_upload_minutes' => 60, 'orphan_file_hours' => 24,
            // Phase 4 (D-188): Lottie animations (.json), checked by LottieValidator.
            'lottie_max_bytes' => 1024 * 1024, 'lottie_max_depth' => 48, 'lottie_max_nodes' => 200000,
            'lottie_max_layers' => 150, 'lottie_max_precomps' => 50, 'lottie_max_precomp_depth' => 8, 'lottie_max_masks' => 20,
            'lottie_max_layer_instances' => 300, 'lottie_max_parent_depth' => 16,
            'lottie_min_side' => 16, 'lottie_max_side' => 2048, 'lottie_max_frame_rate' => 60, 'lottie_max_seconds' => 60,
            'lottie_max_string' => 256, 'lottie_max_number' => 1000000],
        // Phase 4 (D-150, D-152, D-191): check questions and mini-games of a version.
        'checks' => [
            'max_per_version' => 8, 'lesson_min_when_present' => 2, 'refresher_max' => 3,
            'options_min' => 2, 'options_max' => 4,
            'match_pairs_min' => 3, 'match_pairs_max' => 4, 'order_items_min' => 3, 'order_items_max' => 5,
            'prompt_max' => 300, 'explanation_max' => 500, 'hint_max' => 200, 'option_text_max' => 150, 'feedback_max' => 200,
            'item_text_max' => 80, 'item_feedback_max' => 200, 'blank_marker' => '___',
            'number_min' => -99999, 'number_max' => 99999,
            'required_for_lessons' => (bool) env('VTH_CONTENT_REQUIRE_CHECKS', false),
        ],
        // Phase 4 (D-185, D-186, D-187): pre-made slides per variant and the generated-deck rule.
        'slides' => [
            'max_per_variant' => 30, 'max_per_version' => 60, 'refresher_max' => 12, 'small_steps_min' => 2,
            'alt_max' => 600, 'caption_max' => 250, 'transcript_max' => 3000,
            'hold_min_seconds' => 3, 'hold_max_seconds' => 60,
            'generated' => ['max_content_blocks' => 3, 'hold_base_seconds' => 5, 'chars_per_second' => 6,
                'image_seconds' => 4, 'hold_min_seconds' => 6, 'hold_max_seconds' => 60],
        ],
    ],
    'studio' => ['document_max_depth' => 10, 'document_max_entries' => 50000, 'document_max_other_entries' => 20,
        'documents_per_minute' => 60, 'transitions_per_minute' => 30],

    /*
    |--------------------------------------------------------------------------
    | Content staff (Phase 3)
    |--------------------------------------------------------------------------
    |
    | Dedicated platform staff accounts created by a Global Admin with a
    | temporary password that must be changed at first sign-in within this
    | many hours.
    |
    */

    'content_staff' => ['temporary_password_ttl_hours' => 72,
        'accounts_per_hour' => (int) env('VTH_CONTENT_STAFF_ACCOUNTS_PER_HOUR', 20)],

    /*
    |--------------------------------------------------------------------------
    | Learning (Phase 4)
    |--------------------------------------------------------------------------
    |
    | Rule thresholds of runs, rounds, mastery, refreshers, the foundation
    | walk and rewards (spec §6.12). Every change is an owner decision; values
    | held by a CHECK or a pinned TS literal type change only with a
    | fix-forward migration and a contract change. Learning dates are
    | Asia/Dhaka dates. The three env() overrides exist only so that browser
    | test runs do not hit 429.
    |
    */

    'learning' => [
        'timezone' => 'Asia/Dhaka',
        'round_size' => 3,
        'probe_size' => 2,
        'lesson_max_rounds' => 2,
        'refresher_max_rounds' => 1,
        'pass_numerator' => 2,            // a concept passes when correct × 3 ≥ answered × 2
        'pass_denominator' => 3,
        'struggle_after_failed_rounds' => 2,
        'review_delay_days' => 1,
        'review_default_minutes' => 3,
        'due_refreshers_shown' => 3,
        'foundation_offers_shown' => 3,
        'run_idle_hours' => 24,
        'read_min_seconds' => 60,             // cap of a question-less lesson's minimum reading time (§6.4)
        'remediation_max_depth' => 3,
        'remediation_max_probes' => 8,
        'remediation_learn_attempts' => 2,
        'remediation_steps_shown' => 30,
        'guardian_days' => 7,
        'guardian_names_shown' => 3,
        'guardian_badges_shown' => 3,
        'rewards' => [                        // stars per award (D-193)
            'correct_answer' => 1, 'lesson_finished' => 3, 'review_passed' => 2,
            'concept_mastered' => 5, 'foundation_fixed' => 3,
        ],
        'rewards_recent_shown' => 20,
        'streak_rest_weekdays' => [5],        // ISO-8601 weekday numbers (5 = Friday); [] for no rest day (D-195)
        'writes_per_minute' => (int) env('VTH_LEARNING_WRITES_PER_MINUTE', 120),
        'writes_per_day' => (int) env('VTH_LEARNING_WRITES_PER_DAY', 3000),
        'reads_per_minute' => (int) env('VTH_LEARNING_READS_PER_MINUTE', 240),
    ],

    // Phase 5 (D-201…D-219). A value bounded by a CHECK can grow beyond its bound only with a
    // fix-forward CHECK migration (D-169); changing any value is an owner decision.
    'misconceptions' => [
        'per_concept_max' => 6,
        'per_version_max' => 150,             // ≤ 300: curriculum_version_misconceptions_position_check
        'title_max' => 120, 'learner_title_max' => 80, 'teacher_tip_max' => 400, 'guardian_tip_max' => 240, // ≤ column sizes
        'wrong_numbers_max' => 3,
        'window_days' => 28,
        'recurring_min_dates' => 2,
        'recurring_min_lineages' => 2,
        'fading_min_clean' => 3,
        'fading_min_clean_dates' => 2,
    ],

    'practice' => [
        'round_size' => 5,                    // ≤ 5: learning_run_questions_position_check, evidence counts
        'set_questions_min' => 3,
        'set_questions_max' => 8,             // ≤ vth.content.checks.max_per_version
        'set_linked_questions_min' => 2,
        'set_max_blocks' => 12,
        'set_max_slides' => 12,
        'set_minutes_max' => 5,               // ≤ 30: content_versions_minutes_check
        'per_misconception_per_day' => 1,
        'per_day' => 3,
        'offers_shown' => 3,
    ],

    'assessment' => [
        'question_set_questions_max' => 20,   // ≤ 20: content_check_questions_position_check
        'items_min' => 3,                     // ≥ 3: assessments_items_check
        'items_max' => 20,                    // ≤ 20: assessments_items_check, assessment_items_position_check
        'window_max_days' => 14,              // ≤ 30: assessments_window_check
        'title_max' => 80,                    // ≤ 80: assessments_title_check
        'open_per_class_max' => 5,
        'drafts_per_class_max' => 20,         // drafts per section × class subject (422 assessment.draft_limit)
        'student_ended_days' => 30,
        'result_practice_offers' => 3,
        'bank_per_page' => 20,
        'writes_per_minute' => (int) env('VTH_ASSESSMENT_WRITES_PER_MINUTE', 60),
    ],

    'analytics' => [
        'min_group_size' => 5,                // ≥ 3 (Phase5ConfigTest): suppression can be tightened, never removed
        'activity_days' => 14,
        'admin_active_days' => 7,
        'stuck_spot_days' => 28,
        'stuck_spot_min_students' => 3,       // ≥ 2 (Phase5ConfigTest): a stuck spot never points at one child
        'stuck_spots_shown' => 5,
        'names_shown' => 3,
        'overview_items_shown' => 5,
        'week_start_iso' => 6,                // Saturday; weeks run Saturday–Friday
        'guardian_weeks' => 4,
        'guardian_names_shown' => 3,
        'guardian_mistakes_shown' => 2,
        'reads_per_minute' => (int) env('VTH_ANALYTICS_READS_PER_MINUTE', 60),
    ],

    // Owner decision O-12 (2026-09-30): a child's learning and assessment history at an
    // institute is erased one year after the child left that institute
    // (`vth:learning:erase-departed`, docs/database-safety.md → Learner-data retention).
    // Changing a value is an owner decision.
    'retention' => [
        'learner_history_months' => 12,
        'erasure_batch_size' => 500,          // rows per delete statement (and per short transaction)
        // Approval gate: erasure is irreversible, so it stays off until the owner has
        // reviewed a dry run (`php artisan vth:learning:erase-departed --dry-run`) on the
        // real database and enabled it. While off, scheduled and manual runs erase and
        // audit nothing; the dry run always works and writes nothing.
        'erasure_enabled' => (bool) env('VTH_LEARNER_ERASURE_ENABLED', false),
    ],

];
