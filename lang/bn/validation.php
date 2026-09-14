<?php

return [

    /*
    |--------------------------------------------------------------------------
    | যাচাইকরণ বার্তা
    |--------------------------------------------------------------------------
    |
    | Laravel ভ্যালিডেটরের ডিফল্ট ত্রুটি বার্তার বাংলা রূপ। প্রতিটি কী
    | lang/en/validation.php-এর সঙ্গে মিলে থাকতে হবে (TranslationParityTest)।
    | :attribute, :other, :value ইত্যাদি প্লেসহোল্ডার অপরিবর্তিত রাখুন।
    |
    */

    'accepted' => ':attribute অবশ্যই গ্রহণ করতে হবে।',
    'accepted_if' => ':other যখন :value, তখন :attribute অবশ্যই গ্রহণ করতে হবে।',
    'active_url' => ':attribute একটি সঠিক URL হতে হবে।',
    'after' => ':attribute অবশ্যই :date-এর পরের তারিখ হতে হবে।',
    'after_or_equal' => ':attribute অবশ্যই :date বা তার পরের তারিখ হতে হবে।',
    'alpha' => ':attribute-এ শুধু অক্ষর থাকতে পারবে।',
    'alpha_dash' => ':attribute-এ শুধু অক্ষর, সংখ্যা, ড্যাশ (-) ও আন্ডারস্কোর (_) থাকতে পারবে।',
    'alpha_num' => ':attribute-এ শুধু অক্ষর ও সংখ্যা থাকতে পারবে।',
    'any_of' => ':attribute সঠিক নয়।',
    'array' => ':attribute একটি তালিকা (array) হতে হবে।',
    'array_keys' => ':attribute-এ শুধু এই কীগুলো থাকতে পারবে: :values।',
    'ascii' => ':attribute-এ শুধু একক-বাইট অক্ষর, সংখ্যা ও চিহ্ন থাকতে পারবে।',
    'base64' => ':attribute একটি সঠিক Base64 স্ট্রিং হতে হবে।',
    'before' => ':attribute অবশ্যই :date-এর আগের তারিখ হতে হবে।',
    'before_or_equal' => ':attribute অবশ্যই :date বা তার আগের তারিখ হতে হবে।',
    'between' => [
        'array' => ':attribute-এ :min থেকে :max টি আইটেম থাকতে হবে।',
        'file' => ':attribute-এর আকার :min থেকে :max কিলোবাইটের মধ্যে হতে হবে।',
        'numeric' => ':attribute :min থেকে :max-এর মধ্যে হতে হবে।',
        'string' => ':attribute :min থেকে :max অক্ষরের মধ্যে হতে হবে।',
    ],
    'boolean' => ':attribute শুধু হ্যাঁ (true) বা না (false) হতে পারে।',
    'can' => ':attribute-এ অননুমোদিত মান রয়েছে।',
    'confirmed' => ':attribute-এর নিশ্চিতকরণ মিলছে না।',
    'contains' => ':attribute-এ একটি প্রয়োজনীয় মান নেই।',
    'current_password' => 'পাসওয়ার্ডটি সঠিক নয়।',
    'date' => ':attribute একটি সঠিক তারিখ হতে হবে।',
    'date_equals' => ':attribute অবশ্যই :date তারিখের সমান হতে হবে।',
    'date_format' => ':attribute অবশ্যই :format ফরম্যাটে হতে হবে।',
    'decimal' => ':attribute-এ দশমিকের পর :decimal ঘর থাকতে হবে।',
    'declined' => ':attribute অবশ্যই প্রত্যাখ্যান করতে হবে।',
    'declined_if' => ':other যখন :value, তখন :attribute অবশ্যই প্রত্যাখ্যান করতে হবে।',
    'different' => ':attribute এবং :other অবশ্যই ভিন্ন হতে হবে।',
    'digits' => ':attribute অবশ্যই :digits অঙ্কের হতে হবে।',
    'digits_between' => ':attribute :min থেকে :max অঙ্কের মধ্যে হতে হবে।',
    'dimensions' => ':attribute ছবির মাপ সঠিক নয়।',
    'distinct' => ':attribute-এ একই মান একাধিকবার আছে।',
    'doesnt_contain' => ':attribute-এ এগুলোর কোনোটি থাকতে পারবে না: :values।',
    'doesnt_end_with' => ':attribute এগুলোর কোনোটি দিয়ে শেষ হতে পারবে না: :values।',
    'doesnt_start_with' => ':attribute এগুলোর কোনোটি দিয়ে শুরু হতে পারবে না: :values।',
    'email' => ':attribute একটি সঠিক ইমেইল ঠিকানা হতে হবে।',
    'encoding' => ':attribute অবশ্যই :encoding এনকোডিংয়ে হতে হবে।',
    'ends_with' => ':attribute অবশ্যই এগুলোর যেকোনো একটি দিয়ে শেষ হতে হবে: :values।',
    'enum' => 'নির্বাচিত :attribute সঠিক নয়।',
    'exists' => 'নির্বাচিত :attribute সঠিক নয়।',
    'extensions' => ':attribute-এর এক্সটেনশন অবশ্যই এগুলোর একটি হতে হবে: :values।',
    'file' => ':attribute একটি ফাইল হতে হবে।',
    'filled' => ':attribute-এ একটি মান থাকতে হবে।',
    'gt' => [
        'array' => ':attribute-এ :value টির বেশি আইটেম থাকতে হবে।',
        'file' => ':attribute-এর আকার :value কিলোবাইটের বেশি হতে হবে।',
        'numeric' => ':attribute অবশ্যই :value-এর বেশি হতে হবে।',
        'string' => ':attribute অবশ্যই :value অক্ষরের বেশি হতে হবে।',
    ],
    'gte' => [
        'array' => ':attribute-এ কমপক্ষে :value টি আইটেম থাকতে হবে।',
        'file' => ':attribute-এর আকার কমপক্ষে :value কিলোবাইট হতে হবে।',
        'numeric' => ':attribute অবশ্যই :value বা তার বেশি হতে হবে।',
        'string' => ':attribute অবশ্যই :value বা তার বেশি অক্ষরের হতে হবে।',
    ],
    'hex_color' => ':attribute একটি সঠিক হেক্সাডেসিমাল রং হতে হবে।',
    'image' => ':attribute একটি ছবি হতে হবে।',
    'in' => 'নির্বাচিত :attribute সঠিক নয়।',
    'in_array' => ':attribute অবশ্যই :other-এর মধ্যে থাকতে হবে।',
    'in_array_keys' => ':attribute-এ এই কীগুলোর অন্তত একটি থাকতে হবে: :values।',
    'integer' => ':attribute একটি পূর্ণসংখ্যা হতে হবে।',
    'ip' => ':attribute একটি সঠিক IP ঠিকানা হতে হবে।',
    'ipv4' => ':attribute একটি সঠিক IPv4 ঠিকানা হতে হবে।',
    'ipv6' => ':attribute একটি সঠিক IPv6 ঠিকানা হতে হবে।',
    'json' => ':attribute একটি সঠিক JSON স্ট্রিং হতে হবে।',
    'list' => ':attribute একটি ক্রমিক তালিকা হতে হবে।',
    'lowercase' => ':attribute অবশ্যই ছোট হাতের অক্ষরে হতে হবে।',
    'lt' => [
        'array' => ':attribute-এ :value টির কম আইটেম থাকতে হবে।',
        'file' => ':attribute-এর আকার :value কিলোবাইটের কম হতে হবে।',
        'numeric' => ':attribute অবশ্যই :value-এর কম হতে হবে।',
        'string' => ':attribute অবশ্যই :value অক্ষরের কম হতে হবে।',
    ],
    'lte' => [
        'array' => ':attribute-এ :value টির বেশি আইটেম থাকতে পারবে না।',
        'file' => ':attribute-এর আকার :value কিলোবাইট বা তার কম হতে হবে।',
        'numeric' => ':attribute অবশ্যই :value বা তার কম হতে হবে।',
        'string' => ':attribute অবশ্যই :value বা তার কম অক্ষরের হতে হবে।',
    ],
    'mac_address' => ':attribute একটি সঠিক MAC ঠিকানা হতে হবে।',
    'max' => [
        'array' => ':attribute-এ :max টির বেশি আইটেম থাকতে পারবে না।',
        'file' => ':attribute-এর আকার :max কিলোবাইটের বেশি হতে পারবে না।',
        'numeric' => ':attribute :max-এর বেশি হতে পারবে না।',
        'string' => ':attribute :max অক্ষরের বেশি হতে পারবে না।',
    ],
    'max_digits' => ':attribute-এ :max টির বেশি অঙ্ক থাকতে পারবে না।',
    'mimes' => ':attribute অবশ্যই এই ধরনের ফাইল হতে হবে: :values।',
    'mimetypes' => ':attribute অবশ্যই এই ধরনের ফাইল হতে হবে: :values।',
    'min' => [
        'array' => ':attribute-এ কমপক্ষে :min টি আইটেম থাকতে হবে।',
        'file' => ':attribute-এর আকার কমপক্ষে :min কিলোবাইট হতে হবে।',
        'numeric' => ':attribute কমপক্ষে :min হতে হবে।',
        'string' => ':attribute কমপক্ষে :min অক্ষরের হতে হবে।',
    ],
    'min_digits' => ':attribute-এ কমপক্ষে :min টি অঙ্ক থাকতে হবে।',
    'missing' => ':attribute থাকা যাবে না।',
    'missing_if' => ':other যখন :value, তখন :attribute থাকা যাবে না।',
    'missing_unless' => ':other যদি :value না হয়, তবে :attribute থাকা যাবে না।',
    'missing_with' => ':values থাকলে :attribute থাকা যাবে না।',
    'missing_with_all' => ':values সবগুলো থাকলে :attribute থাকা যাবে না।',
    'multiple_of' => ':attribute অবশ্যই :value-এর গুণিতক হতে হবে।',
    'not_in' => 'নির্বাচিত :attribute সঠিক নয়।',
    'not_regex' => ':attribute-এর ফরম্যাট সঠিক নয়।',
    'numeric' => ':attribute একটি সংখ্যা হতে হবে।',
    'password' => [
        'letters' => ':attribute-এ অন্তত একটি অক্ষর থাকতে হবে।',
        'mixed' => ':attribute-এ অন্তত একটি বড় হাতের ও একটি ছোট হাতের অক্ষর থাকতে হবে।',
        'numbers' => ':attribute-এ অন্তত একটি সংখ্যা থাকতে হবে।',
        'symbols' => ':attribute-এ অন্তত একটি চিহ্ন থাকতে হবে।',
        'uncompromised' => 'এই :attribute একটি তথ্য ফাঁসের ঘটনায় পাওয়া গেছে। অনুগ্রহ করে অন্য :attribute বেছে নিন।',
    ],
    'present' => ':attribute অবশ্যই থাকতে হবে।',
    'present_if' => ':other যখন :value, তখন :attribute অবশ্যই থাকতে হবে।',
    'present_unless' => ':other যদি :value না হয়, তবে :attribute অবশ্যই থাকতে হবে।',
    'present_with' => ':values থাকলে :attribute অবশ্যই থাকতে হবে।',
    'present_with_all' => ':values সবগুলো থাকলে :attribute অবশ্যই থাকতে হবে।',
    'prohibited' => ':attribute দেওয়া নিষেধ।',
    'prohibited_if' => ':other যখন :value, তখন :attribute দেওয়া নিষেধ।',
    'prohibited_if_accepted' => ':other গ্রহণ করা হলে :attribute দেওয়া নিষেধ।',
    'prohibited_if_declined' => ':other প্রত্যাখ্যান করা হলে :attribute দেওয়া নিষেধ।',
    'prohibited_unless' => ':other যদি :values-এর মধ্যে না থাকে, তবে :attribute দেওয়া নিষেধ।',
    'prohibits' => ':attribute থাকলে :other দেওয়া যাবে না।',
    'regex' => ':attribute-এর ফরম্যাট সঠিক নয়।',
    'required' => ':attribute দিতে হবে।',
    'required_array_keys' => ':attribute-এ এগুলোর তথ্য থাকতে হবে: :values।',
    'required_if' => ':other যখন :value, তখন :attribute দিতে হবে।',
    'required_if_accepted' => ':other গ্রহণ করা হলে :attribute দিতে হবে।',
    'required_if_declined' => ':other প্রত্যাখ্যান করা হলে :attribute দিতে হবে।',
    'required_unless' => ':other যদি :values-এর মধ্যে না থাকে, তবে :attribute দিতে হবে।',
    'required_with' => ':values থাকলে :attribute দিতে হবে।',
    'required_with_all' => ':values সবগুলো থাকলে :attribute দিতে হবে।',
    'required_without' => ':values না থাকলে :attribute দিতে হবে।',
    'required_without_all' => ':values-এর কোনোটি না থাকলে :attribute দিতে হবে।',
    'same' => ':attribute এবং :other অবশ্যই মিলতে হবে।',
    'size' => [
        'array' => ':attribute-এ ঠিক :size টি আইটেম থাকতে হবে।',
        'file' => ':attribute-এর আকার :size কিলোবাইট হতে হবে।',
        'numeric' => ':attribute অবশ্যই :size হতে হবে।',
        'string' => ':attribute অবশ্যই :size অক্ষরের হতে হবে।',
    ],
    'starts_with' => ':attribute অবশ্যই এগুলোর যেকোনো একটি দিয়ে শুরু হতে হবে: :values।',
    'string' => ':attribute একটি লেখা (string) হতে হবে।',
    'timezone' => ':attribute একটি সঠিক টাইমজোন হতে হবে।',
    'unique' => 'এই :attribute আগেই ব্যবহার করা হয়েছে।',
    'uploaded' => ':attribute আপলোড করা যায়নি।',
    'uppercase' => ':attribute অবশ্যই বড় হাতের অক্ষরে হতে হবে।',
    'url' => ':attribute একটি সঠিক URL হতে হবে।',
    'ulid' => ':attribute একটি সঠিক ULID হতে হবে।',
    'uuid' => ':attribute একটি সঠিক UUID হতে হবে।',

    /*
    |--------------------------------------------------------------------------
    | নির্দিষ্ট ফিল্ডের জন্য বার্তা
    |--------------------------------------------------------------------------
    */

    'custom' => [
        'attribute-name' => [
            'rule-name' => 'custom-message',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | ফিল্ডের পাঠযোগ্য নাম
    |--------------------------------------------------------------------------
    |
    | মডিউল যোগ হলে এখানে ফিল্ডের বাংলা নাম যোগ করুন, যেমন
    | 'phone' => 'মোবাইল নম্বর'।
    |
    */

    'attributes' => [],

];
