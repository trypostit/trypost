<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Language Lines
    |--------------------------------------------------------------------------
    |
    | The following language lines are used during authentication for various
    | messages that we need to display to the user. You are free to modify
    | these language lines according to your application's requirements.
    |
    */

    'failed' => 'بيانات الاعتماد هذه لا تطابق سجلاتنا.',
    'password' => 'كلمة المرور المُدخلة غير صحيحة.',
    'throttle' => 'عدد كبير جدًا من محاولات تسجيل الدخول. يرجى المحاولة مرة أخرى بعد :seconds ثانية.',
    'blocked' => 'تم تعليق هذا الحساب. تواصل مع الدعم إذا كنت تعتقد أن هذا خطأ.',
    'blocked_title' => 'تم تعليق حسابك',
    'blocked_help' => 'تواصل مع الدعم إذا كنت تعتقد أن هذا خطأ.',
    'blocked_contact' => 'تواصل مع الدعم',

    'flash' => [
        'welcome' => 'مرحبًا بك في TryPost!',
        'welcome_trial' => 'مرحبًا بك في TryPost! لقد بدأت فترتك التجريبية.',
    ],

    'legal' => 'بمتابعتك، فإنك توافق على <a href=":terms_url" target="_blank">شروط الخدمة</a> و<a href=":privacy_url" target="_blank">سياسة الخصوصية</a>.',

    'reviews' => [
        'eyebrow' => '5/5 على G2',
        'heading' => 'محبوب لدى من ينشرون كل يوم',
        'paulo_dantas' => [
            'role' => 'المؤسس، chatadv.com.br',
            'quote' => 'بساطة إنشاء المحتوى وتنظيمه وتوزيعه على جميع الشبكات الاجتماعية. مع MCP يمكننا استخدام الذكاء الاصطناعي الذي نفضله، مثل Claude أو ChatGPT، لإنشاء المحتوى وجدولته من هناك.',
        ],
        'diego' => [
            'role' => 'الرئيس التنفيذي، Globalfy.com',
            'quote' => 'أحب سهولة استخدام TryPost. يمكنني إنشاء منشور مباشرة في Claude ثم استخدام MCP لنشره وجدولته لاحقًا. أعددت كل شيء في خمس دقائق.',
        ],
        'luiz' => [
            'role' => 'صانع محتوى',
            'quote' => 'أحب كم هو سهل ربط أدوات ووكلاء الذكاء الاصطناعي لدي وجدولة منشوراتي على 9 منصات تواصل اجتماعي في دقائق.',
        ],
        'pedro' => [
            'role' => 'المؤسس، templated.io',
            'quote' => 'سهل الاستخدام والدمج فعلاً. مع MCP أحتاج الواجهة فقط لربط حسابات التواصل الاجتماعي.',
        ],
        'paulo_castellano' => [
            'role' => 'المؤسس، changelogfy.com',
            'quote' => 'أحب تكامل MCP لأنه يتيح لي تنظيم جميع حسابات التواصل الاجتماعي من Claude أو ChatGPT.',
        ],
    ],

    'or_continue_with' => 'أو تابع باستخدام',
    'or_continue_with_email' => 'أو تابع باستخدام البريد الإلكتروني',
    'google_login' => 'تسجيل الدخول عبر Google',
    'google_signup' => 'التسجيل عبر Google',
    'github_login' => 'تسجيل الدخول عبر GitHub',
    'github_signup' => 'التسجيل عبر GitHub',
    'oidc_login' => 'تسجيل الدخول عبر :provider',
    'oidc_signup' => 'التسجيل عبر :provider',
    'oidc_group_denied' => 'حسابك ليس ضمن أي مجموعة مسموح لها باستخدام هذا التطبيق.',
    'oidc_email_missing' => 'لم يرسل مزوّد الهوية الخاص بك أي عنوان بريد إلكتروني.',
    'oidc_email_unverified' => 'عنوان بريدك الإلكتروني غير موثّق لدى مزوّد الهوية الخاص بك.',
    'oidc_failed' => 'فشل تسجيل الدخول الموحّد. يرجى المحاولة مرة أخرى.',
    'github_email_unavailable' => 'تعذر جلب بريدك الإلكتروني من GitHub. اجعل بريدك على GitHub عامًا أو امنح نطاق الوصول إلى البريد، ثم حاول مرة أخرى.',

    'login' => [
        'title' => 'تسجيل الدخول إلى TryPost',
        'page_title' => 'تسجيل الدخول',
        'email' => 'البريد الإلكتروني',
        'password' => 'كلمة المرور',
        'show_password' => 'إظهار كلمة المرور',
        'hide_password' => 'إخفاء كلمة المرور',
        'forgot_password' => 'نسيت كلمة المرور؟',
        'remember_me' => 'تذكّرني',
        'submit' => 'تسجيل الدخول',
        'no_account' => 'ليس لديك حساب؟',
        'sign_up' => 'إنشاء حساب',
    ],

    'register' => [
        'title' => 'أنشئ حساب TryPost',
        'page_title' => 'التسجيل',
        'name' => 'الاسم',
        'name_placeholder' => 'الاسم الكامل',
        'email' => 'البريد الإلكتروني',
        'password' => 'كلمة المرور',
        'show_password' => 'إظهار كلمة المرور',
        'hide_password' => 'إخفاء كلمة المرور',
        'submit' => 'إنشاء حساب',
        'has_account' => 'هل لديك حساب بالفعل؟',
        'log_in' => 'تسجيل الدخول',
        'password_requirements' => [
            'min' => ':count أحرف على الأقل',
            'mixed_case' => 'أحرف كبيرة وصغيرة',
            'number' => 'رقم واحد على الأقل',
            'symbol' => 'رمز واحد على الأقل',
        ],
    ],

    'forgot_password' => [
        'title' => 'نسيت كلمة المرور',
        'description' => 'أدخل بريدك الإلكتروني لاستلام رابط إعادة تعيين كلمة المرور',
        'page_title' => 'نسيت كلمة المرور',
        'email' => 'البريد الإلكتروني',
        'submit' => 'إرسال رابط إعادة تعيين كلمة المرور',
        'return_to' => 'أو، العودة إلى',
        'log_in' => 'تسجيل الدخول',
    ],

    'reset_password' => [
        'title' => 'إعادة تعيين كلمة المرور',
        'description' => 'يرجى إدخال كلمة المرور الجديدة أدناه',
        'page_title' => 'إعادة تعيين كلمة المرور',
        'email' => 'البريد الإلكتروني',
        'password' => 'كلمة المرور',
        'confirm_password' => 'تأكيد كلمة المرور',
        'confirm_placeholder' => 'تأكيد كلمة المرور',
        'submit' => 'إعادة تعيين كلمة المرور',
    ],

    'verify_email' => [
        'title' => 'تأكيد البريد الإلكتروني',
        'description' => 'يرجى تأكيد بريدك الإلكتروني بالنقر على الرابط الذي أرسلناه إليك للتو.',
        'page_title' => 'تأكيد البريد الإلكتروني',
        'link_sent' => 'تم إرسال رابط تأكيد جديد إلى البريد الإلكتروني الذي قدّمته أثناء التسجيل.',
        'resend' => 'إعادة إرسال بريد التأكيد',
        'log_out' => 'تسجيل الخروج',
    ],

    'accept_invite' => [
        'page_title' => 'قبول الدعوة',
        'title' => 'لقد تمت دعوتك!',
        'description' => 'لقد تمت دعوتك للانضمام إلى مساحة العمل :workspace.',
        'workspace' => 'مساحة العمل',
        'your_role' => 'دورك',
        'email' => 'البريد الإلكتروني',
        'accept' => 'قبول الدعوة',
        'decline' => 'رفض الدعوة',
        'login_prompt' => 'سجّل الدخول أو أنشئ حسابًا لقبول هذه الدعوة.',
        'log_in' => 'تسجيل الدخول',
        'create_account' => 'إنشاء حساب',
        'expired_title' => 'هذه الدعوة لم تعد صالحة',
        'expired_description' => 'تم حذف مساحة العمل المرتبطة بهذه الدعوة. اطلب دعوة جديدة من مالك الحساب إذا كنت لا تزال بحاجة إلى الوصول.',
        'expired_action' => 'الانتقال إلى الصفحة الرئيسية',
    ],

];
