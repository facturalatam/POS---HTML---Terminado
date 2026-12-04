<?php

return [

    // API DIAN: solo lo usa el servidor, el token nunca llega al navegador
    'apidian' => [
        'url' => env('APIDIAN_URL'),
        'token' => env('APIDIAN_TOKEN'),
        'timeout' => (int) env('APIDIAN_TIMEOUT', 90),
    ],

];
