<?php

declare(strict_types=1);

return [
    'title' => 'التكاملات',
    'description' => 'اربط TryPost بأدوات الذكاء الاصطناعي والأتمتة لديك.',
    'setup' => 'الإعداد',
    'examples' => 'جرّب الآن',
    'examples_prompts' => 'انسخ أحد هذه الأوامر للبدء.',
    'examples_workflows' => 'بعض مسارات العمل التي يمكنك إنشاؤها.',
    'setup_guide' => 'قراءة دليل الإعداد',
    'manage_keys' => 'إدارة المفاتيح',
    'key_admin_only' => 'لربط :name، يجب أن يولّد مسؤول مساحة العمل هذا المفتاح.',
    'connected' => 'متصل بمساحة العمل هذه.',
    'see_connected' => 'عرض التطبيقات المتصلة',
    'show_config' => 'عرض الإعدادات',
    'package' => 'اسم الحزمة',
    'ai' => [
        'tagline' => 'خطّط لمنشوراتك وانشرها من :name.',
        'intro' => 'اطلب من :name كتابة منشوراتك وجدولتها ونشرها، وتابع ما هو قادم وأداء قنواتك.',
    ],
    'prompts' => [
        'week' => 'ما المنشورات المجدولة لهذا الأسبوع؟',
        'draft' => 'اكتب مسودة منشور على LinkedIn عن ميزتنا الجديدة',
    ],
    'steps' => [
        'listed' => [
            'title' => 'افتح TryPost في :name',
            'description' => 'في صفحة TryPost، اضغط «اتصال».',
        ],
        'manual_chatgpt' => [
            'title' => 'أضف TryPost كموصل',
            'description' => 'فعّل Developer mode في ChatGPT، وأنشئ موصلًا والصق هذه القيم. يجب أن يتمكن ChatGPT من الوصول إلى عنوان TryPost لديك عبر HTTPS عام.',
        ],
        'manual_claude' => [
            'title' => 'أضف TryPost كموصل',
            'description' => 'أضف موصلًا مخصصًا في Claude والصق هذه القيم. يجب أن يتمكن Claude من الوصول إلى عنوان TryPost لديك عبر HTTPS عام.',
        ],
        'manual_mcp' => [
            'title' => 'أضف TryPost إلى تطبيقك',
            'description' => 'أضف خادم MCP في تطبيقك والصق الاسم والرابط، أو الإعدادات.',
        ],
        'login' => [
            'title' => 'سجّل الدخول إلى TryPost',
            'description' => 'اختر مساحة العمل التي تريد استخدامها واضغط «تفويض».',
        ],
        'ask' => [
            'title' => 'ابدأ محادثة',
            'description' => 'اطلب ما تحتاجه بكلماتك.',
        ],
        'api_key' => [
            'title' => 'ولّد مفتاح API',
            'description' => 'يستخدمه :name للوصول إلى مساحة العمل هذه. يعمل كل مفتاح مع مساحة عمل واحدة.',
        ],
        'n8n_node' => [
            'title' => 'ابحث عن عقدة TryPost',
            'description' => 'ابحث عن TryPost في لوحة العقد في n8n. إذا كنت تستضيف n8n بنفسك، فثبّت هذه الحزمة من Settings > Community Nodes.',
        ],
        'n8n_credential' => [
            'title' => 'أضف بيانات الاعتماد',
            'description' => 'أنشئ بيانات اعتماد TryPost API والصق مفتاحك.',
        ],
        'n8n_credential_self_hosted' => [
            'title' => 'أضف بيانات الاعتماد',
            'description' => 'أنشئ بيانات اعتماد TryPost API، والصق مفتاحك، وضع هذا العنوان في Base URL.',
        ],
        'n8n_build' => [
            'title' => 'أنشئ مسار العمل',
            'description' => 'أضف عقدة TryPost، واختر Post > Create ثم حدّد قناة.',
        ],
        'zapier_open' => [
            'title' => 'افتح TryPost على Zapier',
            'description' => 'اقبل الدعوة، ثم ابدأ Zap جديدًا مع TryPost.',
        ],
        'zapier_connection' => [
            'title' => 'اربط حسابك',
            'description' => 'عندما يطلبه Zapier، الصق مفتاحك.',
        ],
        'zapier_build' => [
            'title' => 'أنشئ Zap الخاص بك',
            'description' => 'اختر مشغّلًا أو إجراءً من TryPost.',
        ],
    ],
    'n8n' => [
        'tagline' => 'أتمت منشوراتك مع n8n.',
        'intro' => 'أنشئ المنشورات وجدولها وانشرها من أي مسار عمل في n8n باستخدام عقدة TryPost الرسمية. ويمكن لـ AI Agent في n8n استخدامها كأداة أيضًا.',
        'examples' => [
            'sheet' => 'جدولة كل صف من تقويم المحتوى في Google Sheets في تاريخه',
            'rss' => 'إضافة كل مقال جديد من مدونتك إلى قائمة انتظار إحدى القنوات',
            'notion' => 'تحويل كل صفحة جديدة في Notion إلى مسودة منشور',
            'agent' => 'ترك AI Agent يكتب المنشورات ويحفظها كمسودات ليراجعها فريقك',
        ],
    ],
    'zapier' => [
        'tagline' => 'أتمت منشوراتك مع Zapier.',
        'intro' => 'أنشئ منشورات وأفكارًا من التطبيقات التي تستخدمها بالفعل، وشغّل Zap عند نشر منشور أو فشله أو حاجته إلى موافقة.',
        'examples' => [
            'sheet' => 'جدولة كل صف من تقويم المحتوى في Google Sheets في تاريخه',
            'wordpress' => 'إضافة كل مقال جديد في WordPress إلى قائمة انتظار إحدى القنوات',
            'slack' => 'إرسال رسالة على Slack عند فشل نشر منشور',
            'trello' => 'تحويل بطاقة Trello جديدة إلى فكرة في TryPost',
        ],
    ],
    'mcp' => [
        'name' => 'تطبيقات أخرى',
        'tagline' => 'اربط أي تطبيق يدعم MCP.',
        'intro' => 'استخدم TryPost من Cursor وCodex وGrok وأي تطبيق آخر يدعم MCP.',
    ],
    'base_url' => 'Base URL',

    'media_source_popup' => [
        'title_success' => 'تم استلام التصميم',
        'title_error' => 'حدث خطأ ما',
        'closing' => 'ستُغلق هذه النافذة تلقائيًا.',
        'manual_close' => 'يمكنك إغلاق هذه النافذة الآن.',
        'canva_return' => 'تصميمك في طريقه إلى TryPost.',
        'title_connected' => 'تم الاتصال',
        'google_drive_ready' => 'تم ربط Google Drive. اختر ملفك في TryPost.',
        'google_photos_opening' => 'جارٍ فتح Google Photos…',
    ],
];
