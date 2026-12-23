<?php

declare(strict_types=1);

// Framework messages, with readable names for our fields.
return [
    ...require base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php'),
    'distinct' => 'The :attribute is there twice.',
    'attributes' => [
        'dob' => 'date of birth',
        'section_id' => 'section',
        'roll_no' => 'roll number',
        'admitted_on' => 'admission date',
        'left_on' => 'leaving date',
        'academic_session_id' => 'year',
        'session_id' => 'year',
        'to_session_id' => 'new year',
        'class_id' => 'class',
        'class_level' => 'class',
        'follow_up_on' => 'follow-up date',
        'from_level' => 'from class',
        'to_level' => 'to class',
        'remarks' => 'reason',
        'note' => 'reason',
        'marks.*.status' => 'attendance',
        'guardians.*.name' => 'guardian name',
        'guardians.*.mobile' => 'guardian mobile',
        'guardians.*.relation' => 'relation',
        'sections.*' => 'section name',
        'levels.*' => 'class',
        'role_ids' => 'role',
        'display_name' => 'role name',
        'plan_id' => 'plan',
        'pin_code' => 'PIN code',
        'udise_code' => 'UDISE code',
        'owner.name' => 'owner name',
        'owner.email' => 'owner email',
        'owner.phone' => 'owner phone',
    ],
];
