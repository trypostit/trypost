<?php

declare(strict_types=1);

return [
    'title' => 'MCP',
    'subtitle' => 'اربط مساعدي الذكاء الاصطناعي بمساحتك.',
    'copy' => 'نسخ',
    'name_label' => 'الاسم',
    'url_label' => 'رابط الخادم',
    'config_label' => 'الإعداد',
    'connect_app' => 'ربط تطبيق',
    'connected_description' => 'المساعدون الذين سجّلت الدخول إليهم. يمكنك قطع اتصال ما لم تعد تستخدمه.',
    'connected_empty_title' => 'لا توجد تطبيقات متصلة',
    'connected_empty' => 'اربط Claude أو ChatGPT أو تطبيقًا آخر لتراه هنا.',
    'disconnect' => 'قطع الاتصال',
    'disconnect_title' => 'قطع اتصال التطبيق',
    'disconnect_confirm' => 'يؤدي هذا إلى تسجيل خروج التطبيق من TryPost. سيحتاج إلى إعادة الاتصال قبل استخدام MCP مجددًا.',
    'disconnected' => 'تم قطع اتصال التطبيق.',
    'copied' => 'تم النسخ',
    'last_used' => 'آخر استخدام',
    'never' => 'أبدًا',
    'connector_name' => 'TryPost',

    'authorize' => [
        'page_title' => 'تفويض التطبيق - TryPost',
        'app_title' => 'تفويض MCP',
        'heading' => 'تفويض :client',
        'intro' => 'سيتمكن هذا التطبيق من:',
        'intro_capability' => 'استخدام وظائف MCP المتاحة.',
        'logged_in_as' => 'تم تسجيل الدخول باسم:',
        'workspace' => 'مساحة العمل:',
        'workspace_scope' => 'سيصل هذا الاتصال إلى مساحة العمل المحددة فقط.',
        'permissions' => 'الأذونات:',
        'cancel' => 'إلغاء',
        'approve' => 'تفويض',
        'approving' => 'جارٍ التفويض...',
        'select_workspace' => 'اختر مساحة عمل',
        'search_workspace' => 'ابحث في مساحات العمل...',
        'no_workspace_found' => 'لم يتم العثور على مساحة عمل',
        'scope_mcp_use' => 'استخدام خادم MCP',
        'error_page_title' => 'فشل التفويض - TryPost',
        'error_title' => 'تعذّر الاتصال',
        'error_body' => 'طلب التفويض هذا غير صالح أو منتهي الصلاحية. أغلق هذه النافذة وحاول الاتصال مجددًا من عميل MCP.',
        'error_code' => 'خطأ: :error',
    ],

    'dialog' => [
        'title' => 'اربط TryPost بـ :client',
        'description' => 'يستغرق الأمر دقيقة تقريبًا. ستتحدّث هذه الصفحة فور اتصالك.',
        'open' => 'افتح :client',
        'steps' => [
            'open' => 'افتح TryPost في :client واضغط «اتصال»',
            'login' => 'سجّل الدخول إلى TryPost واختر مساحة العمل',
        ],
        'waiting' => 'بانتظار اتصال الذكاء الاصطناعي…',
    ],
];
