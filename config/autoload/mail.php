<?php
return [
    'default' => [
        'transport' => 'smtp',
        'host' => env('MAIL_HOST', 'mailhog'),
        'port' => env('MAIL_PORT', 1025),
        'encryption' => null,
        'username' => null,
        'password' => null,
        'from' => ['address' => 'noreply@saquepix.com', 'name' => 'Saque PIX']
    ]
];
