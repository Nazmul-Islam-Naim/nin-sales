<?php

return [
    'required' => ':attribute ঘরটি পূরণ করা আবশ্যক।',
    'email' => ':attribute একটি সঠিক ইমেইল ঠিকানা হতে হবে।',
    'numeric' => ':attribute একটি সংখ্যা হতে হবে।',
    'integer' => ':attribute একটি পূর্ণসংখ্যা হতে হবে।',
    'min' => ['string' => ':attribute কমপক্ষে :min অক্ষরের হতে হবে।', 'numeric' => ':attribute কমপক্ষে :min হতে হবে।'],
    'max' => ['string' => ':attribute সর্বোচ্চ :max অক্ষরের হতে পারবে।', 'numeric' => ':attribute সর্বোচ্চ :max হতে পারবে।'],
    'unique' => ':attribute আগেই ব্যবহৃত হয়েছে।',
    'confirmed' => ':attribute নিশ্চিতকরণ মিলছে না।',
    'in' => 'নির্বাচিত :attribute সঠিক নয়।',
    'date' => ':attribute একটি সঠিক তারিখ নয়।',
    'current_password' => 'বর্তমান পাসওয়ার্ড সঠিক নয়।',
    'attributes' => [
        'identifier' => 'ইমেইল বা ফোন',
        'name' => 'নাম',
        'password' => 'পাসওয়ার্ড',
        'current_password' => 'বর্তমান পাসওয়ার্ড',
        'password_confirmation' => 'পাসওয়ার্ড নিশ্চিতকরণ',
        'language' => 'ভাষা',
        'density' => 'সারির ঘনত্ব',
    ],
];
