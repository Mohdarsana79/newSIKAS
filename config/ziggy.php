<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Ziggy Route Groups
    |--------------------------------------------------------------------------
    | Membatasi peta route yang disuntikkan ke HTML untuk pengunjung sebelum login
    | agar endpoint internal/admin/backup tidak terekspos di halaman publik.
    */
    'groups' => [
        'guest' => [
            'login',
            'register',
            'password.request',
            'password.otp.send',
            'password.otp.verify',
            'password.otp.reset',
            'transparansi.index',
            'api.public.transparansi.data',
            'api.public.transparansi.rka-tahapan',
            'license.invalid',
        ],
    ],
];
