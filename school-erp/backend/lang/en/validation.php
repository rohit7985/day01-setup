<?php

declare(strict_types=1);

// Framework messages, with readable names for our fields.
return [
    ...require base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php'),
    'attributes' => [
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
