<?php

return [
    'bank_id'      => env('MB_BANK_ID', 'MB'),
    'account_no'   => env('MB_BANK_ACCOUNT', '06468111'),
    'account_name' => env('MB_ACCOUNT_NAME', 'VO MINH THUAN'),
    'template'     => env('VIETQR_TEMPLATE', 'compact2'),
    'username'     => env('MB_BANK_USERNAME', env('MB_BANK_ACCOUNT', '06468111')),
    'password'     => env('MB_BANK_PASSWORD', 'Vominhthuan1107@@@'),
];
