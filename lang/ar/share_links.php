<?php

declare(strict_types=1);

return [
    'page' => [
        'title' => 'اربط قنواتك',
        'heading' => 'دعاك :workspace إلى ربط قنواتك',
        'description' => 'اختر قناة وسجّل الدخول إليها. لا تحتاج إلى حساب TryPost.',
        'expires' => 'تنتهي صلاحية هذا الرابط :time.',
        'connected' => 'مرتبطة',
        'choose' => 'اختر قناة',
        'connect_another' => 'ربط قناة أخرى',
        'connect_network' => 'ربط :network',
        'back' => 'رجوع',
        'states' => [
            'expired' => ['title' => 'انتهت صلاحية هذا الرابط'],
            'revoked' => ['title' => 'تمت إزالة هذا الرابط'],
            'unavailable' => ['title' => 'هذا الرابط غير متاح'],
            'ask_again' => 'اطلب رابطًا جديدًا من الشخص الذي أرسله.',
        ],
    ],
];
