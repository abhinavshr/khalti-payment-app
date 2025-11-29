<?php

return [
    'secret_key' => env('KHALTI_SECRET_KEY'),
    'public_key' => env('KHALTI_PUBLIC_KEY'),
    'base_url' => env('KHALTI_BASE_URL', 'https://khalti.com/api/v2'),
    'verification_url' => env('KHALTI_VERIFICATION_URL', 'https://khalti.com/api/v2/payment/verify/'),
];
