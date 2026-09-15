<?php

return [

    /*
    |--------------------------------------------------------------------------
    | এপিআই ত্রুটি বার্তা
    |--------------------------------------------------------------------------
    |
    | App\Support\Api\ApiErrorCode-এর প্রতিটি কোডের জন্য একটি বার্তা।
    | ক্লায়েন্ট সবসময় "code" ফিল্ড দেখে সিদ্ধান্ত নেবে, এই লেখা দেখে নয়।
    |
    */

    'errors' => [
        'validation_failed' => 'দেওয়া তথ্যে ভুল আছে। অনুগ্রহ করে দেখে আবার চেষ্টা করুন।',
        'auth_unauthenticated' => 'চালিয়ে যেতে অনুগ্রহ করে লগইন করুন।',
        'auth_forbidden' => 'এই কাজটি করার অনুমতি আপনার নেই।',
        'auth_csrf_token_mismatch' => 'সেশনের মেয়াদ শেষ হয়ে গেছে। পেজটি রিফ্রেশ করে আবার চেষ্টা করুন।',
        'auth_invalid_credentials' => 'পরিচয় বা পাসওয়ার্ড সঠিক নয়। আবার চেষ্টা করুন।',
        'auth_too_many_attempts' => 'অনেকবার ভুল চেষ্টা হয়েছে। কিছুক্ষণ অপেক্ষা করে আবার চেষ্টা করুন।',
        'auth_account_pending' => 'আপনার অ্যাকাউন্টটি এখনো অনুমোদনের অপেক্ষায় আছে।',
        'auth_account_suspended' => 'আপনার অ্যাকাউন্টটি সাময়িকভাবে বন্ধ আছে। আপনার প্রতিষ্ঠানের সঙ্গে যোগাযোগ করুন।',
        'auth_temporary_password_expired' => 'অস্থায়ী পাসওয়ার্ডের মেয়াদ শেষ হয়েছে। নতুন পাসওয়ার্ডের জন্য আপনার প্রতিষ্ঠানের সঙ্গে যোগাযোগ করুন।',
        'auth_password_change_required' => 'চালিয়ে যাওয়ার আগে আপনার পাসওয়ার্ড পরিবর্তন করুন।',
        'auth_current_password_incorrect' => 'বর্তমান পাসওয়ার্ডটি সঠিক নয়।',
        'auth_token_required' => 'এই কাজটি শুধু অ্যাপের টোকেন দিয়ে করা যায়।',
        'auth_session_required' => 'এই কাজটি শুধু ওয়েবসাইটের সেশন থেকে করা যায়।',
        'auth_already_authenticated' => 'আপনি ইতিমধ্যে লগইন করে আছেন।',
        'resource_not_found' => 'যা খুঁজছেন তা পাওয়া যায়নি।',
        'resource_conflict' => 'এর মধ্যে তথ্যটি বদলে গেছে। পাতাটি নতুন করে লোড করে আবার চেষ্টা করুন।',
        'institute_application_invalid_transition' => 'আবেদনের বর্তমান অবস্থায় এই কাজটি করা যায় না।',
        'institute_application_limit_reached' => 'চলমান আবেদনের সর্বোচ্চ সীমায় পৌঁছে গেছেন। আগের কোনো আবেদনের সিদ্ধান্ত হলে বা সেটি প্রত্যাহার করলে নতুন আবেদন করতে পারবেন।',
        'institute_application_duplicate_open' => 'এই EIIN দিয়ে আপনার আরেকটি আবেদন ইতিমধ্যে পর্যালোচনায় আছে।',
        'institute_application_applicant_ineligible' => 'আবেদনকারীর অ্যাকাউন্ট চালু নেই, তাই আবেদনটি অনুমোদন করা যাচ্ছে না।',
        'institute_application_self_review_forbidden' => 'নিজের জমা দেওয়া আবেদন নিজে পর্যালোচনা করা যায় না।',
        'institute_application_upload_in_progress' => 'একটি ফাইল এখনো আপলোড হচ্ছে। আপলোড শেষ হলে আবার চেষ্টা করুন।',
        'institute_eiin_unavailable' => 'এই EIIN দিয়ে একটি প্রতিষ্ঠান ইতিমধ্যে নিবন্ধিত আছে।',
        'institute_membership_inactive' => 'এই প্রতিষ্ঠানে আপনার সদস্যপদ বা প্রতিষ্ঠানটি এখন চালু নেই।',
        'institute_feature_disabled' => 'এই প্রতিষ্ঠানে সুবিধাটি এখন বন্ধ আছে, তাই কাজটি আপাতত স্থগিত।',
        'permission_grant_not_delegable' => 'এই অনুমতি শিক্ষককে দেওয়া যায় না।',
        'permission_grant_target_ineligible' => 'শুধু এই প্রতিষ্ঠানের চালু শিক্ষককে অনুমতি দেওয়া যায়।',
        'permission_grant_self_forbidden' => 'নিজের অনুমতি নিজে বদলানো যায় না।',
        'instructor_application_invalid_transition' => 'আবেদনের বর্তমান অবস্থায় এই কাজটি করা যায় না।',
        'instructor_application_limit_reached' => 'শিক্ষক হিসেবে চলমান আবেদনের সর্বোচ্চ সীমায় পৌঁছে গেছেন। আগের কোনো আবেদনের সিদ্ধান্ত হলে বা সেটি প্রত্যাহার করলে আবার আবেদন করতে পারবেন।',
        'instructor_application_duplicate_open' => 'এই প্রতিষ্ঠানে আপনার একটি আবেদন ইতিমধ্যে চলমান আছে।',
        'instructor_application_already_instructor' => 'এই অ্যাকাউন্টটি ইতিমধ্যে এই প্রতিষ্ঠানের শিক্ষক।',
        'instructor_application_membership_unavailable' => 'এই প্রতিষ্ঠানে অ্যাকাউন্টটির সদস্যপদ স্থগিত বা বাতিল, তাই শিক্ষকের ভূমিকা যোগ করা যাচ্ছে না।',
        'instructor_application_applicant_ineligible' => 'আবেদনকারীর অ্যাকাউন্ট চালু নেই, তাই আবেদনটি অনুমোদন করা যাচ্ছে না।',
        'instructor_application_self_review_forbidden' => 'নিজের শিক্ষক-আবেদন নিজে পর্যালোচনা করা যায় না।',
        'instructor_application_institute_unavailable' => 'প্রতিষ্ঠানটি চালু নেই বা এর সেটআপ সম্পন্ন হয়নি, তাই শিক্ষক যোগ করা যাচ্ছে না।',
        'instructor_account_temporary_password_unavailable' => 'এই অ্যাকাউন্টের জন্য নতুন অস্থায়ী পাসওয়ার্ড দেওয়া যাচ্ছে না। ব্যক্তিটি হয়তো নিজের পাসওয়ার্ড ঠিক করে ফেলেছেন, অথবা অ্যাকাউন্টটি অন্য কোথাও যুক্ত।',
        'student_application_invalid_transition' => 'আবেদনের বর্তমান অবস্থায় এই কাজটি করা যায় না।',
        'student_application_limit_reached' => 'শিক্ষার্থী ভর্তির চলমান আবেদনের সর্বোচ্চ সীমায় পৌঁছে গেছেন। আগের কোনো আবেদনের সিদ্ধান্ত হলে বা সেটি প্রত্যাহার করলে আবার আবেদন করতে পারবেন।',
        'student_application_self_review_forbidden' => 'নিজের করা আবেদন নিজে পর্যালোচনা করা যায় না।',
        'student_application_applicant_ineligible' => 'অভিভাবকের অ্যাকাউন্ট চালু নেই, তাই আবেদনটি অনুমোদন করা যাচ্ছে না।',
        'student_application_institute_unavailable' => 'প্রতিষ্ঠানটি চালু নেই বা এর সেটআপ সম্পন্ন হয়নি।',
        'student_account_password_unavailable' => 'শিশুর প্রথম পাসওয়ার্ড ইতিমধ্যে ঠিক করা হয়েছে, তাই এখানে আর বদলানো যাবে না।',
        'student_account_temporary_password_unavailable' => 'এই শিক্ষার্থী অ্যাকাউন্টের জন্য নতুন অস্থায়ী পাসওয়ার্ড দেওয়া যাচ্ছে না। অ্যাকাউন্টটি হয়তো ব্যবহার হয়ে গেছে, অথবা অন্য কোথাও যুক্ত।',
        'guardian_account_ineligible' => 'এই অ্যাকাউন্টটি অভিভাবক হিসেবে যুক্ত হতে পারে না।',
        'guardian_link_invalid_transition' => 'সংযোগের বর্তমান অবস্থায় এই কাজটি করা যায় না।',
        'guardian_link_duplicate_request' => 'এই প্রতিষ্ঠান ও ইউজারনেমের জন্য আপনার একটি অনুরোধ ইতিমধ্যে অপেক্ষায় আছে।',
        'guardian_link_limit_reached' => 'অপেক্ষমাণ সংযোগ-অনুরোধের সর্বোচ্চ সীমায় পৌঁছে গেছেন।',
        'guardian_link_guardian_limit_reached' => 'এই শিক্ষার্থীর যাচাই করা অভিভাবকের সংখ্যা সর্বোচ্চ সীমায় পৌঁছেছে।',
        'guardian_link_student_unavailable' => 'এই প্রতিষ্ঠানে এই তথ্যের সঙ্গে মেলে এমন কোনো চালু শিক্ষার্থী নেই।',
        'guardian_link_already_linked' => 'এই অভিভাবক ইতিমধ্যে এই শিক্ষার্থীর সঙ্গে যুক্ত বা যুক্ত হওয়ার অপেক্ষায়।',
        'guardian_link_self_review_forbidden' => 'নিজের অভিভাবক-সংযোগ নিজে সিদ্ধান্ত দেওয়া যায় না।',
        'guardian_link_inactive' => 'শিক্ষার্থীর অ্যাকাউন্ট, সদস্যপদ বা প্রতিষ্ঠান এখন চালু নেই।',
        'document_limit_reached' => 'এই আবেদনে আর কোনো ফাইল যোগ করা যাবে না।',
        'document_storage_failed' => 'ফাইলটি সংরক্ষণ করা যায়নি। কিছুক্ষণ পর আবার চেষ্টা করুন।',
        'http_method_not_allowed' => 'এখানে এই অনুরোধটি গ্রহণ করা হয় না।',
        'http_rate_limited' => 'খুব বেশি অনুরোধ পাঠানো হয়েছে। একটু অপেক্ষা করে আবার চেষ্টা করুন।',
        'http_error' => 'অনুরোধটি সম্পন্ন করা যায়নি।',
        'server_unavailable' => 'সেবাটি সাময়িকভাবে বন্ধ আছে। কিছুক্ষণ পর আবার চেষ্টা করুন।',
        'server_error' => 'আমাদের দিকে একটি সমস্যা হয়েছে। কিছুক্ষণ পর আবার চেষ্টা করুন।',
    ],

];
