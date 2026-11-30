<?php

declare(strict_types=1);

return [

    'layout' => [
        'tagline' => 'أُرسل بواسطة فريق :brand',
        'manage_notifications' => 'إدارة الإشعارات',
        'signoff' => 'مع التحية،',
        'team' => 'فريق TryPost',
    ],

    'account_disconnected' => [
        'subject' => 'حساب :platform في :workspace يحتاج إلى إعادة ربط',
        'title' => 'حساب :platform يحتاج إلى إعادة ربط',
        'preview' => 'أعد ربط حساب :platform في :workspace لمتابعة جدولة المنشورات.',
        'heading' => 'تم فصل الحساب',
        'intro' => 'تم فصل الحساب التالي عن مساحة العمل :workspace.',
        'reasons_title' => 'قد يكون هذا حدث للأسباب التالية:',
        'reason_expired' => 'انتهت صلاحية رمز الوصول',
        'reason_revoked' => 'قمت بإلغاء وصول TryPost',
        'reason_error' => 'حدث خطأ في المصادقة',
        'reconnect_cta' => 'أعد ربط حسابك لمتابعة الجدولة والنشر.',
        'button' => 'إعادة ربط الحساب',
    ],

    'email_verification' => [
        'subject' => 'أكّد بريدك الإلكتروني',
        'preview' => 'يرجى تأكيد بريدك الإلكتروني.',
        'greeting' => 'مرحبًا :name،',
        'body' => 'أكّد بريدك الإلكتروني بالضغط على الزر أدناه:',
        'button' => 'تأكيد البريد الإلكتروني',
        'ignore' => 'إذا لم تنشئ حسابًا، يمكنك تجاهل هذه الرسالة.',
    ],

    'password_reset' => [
        'subject' => 'أعد تعيين كلمة المرور',
        'preview' => 'أعد تعيين كلمة المرور.',
        'greeting' => 'مرحبًا :name،',
        'body' => 'تلقينا طلبًا لإعادة تعيين كلمة المرور. اضغط على الزر لإنشاء كلمة مرور جديدة:',
        'button' => 'إعادة تعيين كلمة المرور',
        'expiry' => 'تنتهي صلاحية هذا الرابط خلال 60 دقيقة. إذا لم تطلب ذلك، يمكنك تجاهل هذه الرسالة.',
    ],

    'post_at_risk' => [
        'subject' => '{1} منشور واحد معرّض للخطر في :workspace|[0,*] :count منشورات معرّضة للخطر في :workspace',
        'title' => 'قد يفشل نشر المنشورات',
        'heading' => 'قد يفشل نشر المنشورات',
        'intro' => 'يجب إعادة ربط الحسابات التالية في مساحة العمل :workspace قبل أن يمكن نشر هذه المنشورات المجدولة:',
        'posts_label' => '{1} منشور واحد مجدول: :times (:timezone)|[0,*] :count منشورات مجدولة: :times (:timezone)',
        'reconnect_cta' => 'أعد ربط هذه الحسابات الآن حتى لا تفوتك منشوراتك المجدولة.',
        'button' => 'إعادة ربط الحسابات',
    ],

    'post_note_added' => [
        'subject' => 'أضاف :author ملاحظة إلى منشور',
        'title' => 'ملاحظة جديدة من :author',
        'heading' => 'ملاحظة جديدة على منشور',
        'body' => 'أضاف :author ملاحظة إلى منشور في مساحة العمل :workspace.',
        'post_title' => 'المنشور',
        'post_without_text' => 'لا يحتوي هذا المنشور على نص بعد.',
        'button' => 'عرض الملاحظة',
        'mention_everyone' => 'الجميع',
        'mention_unknown' => 'غير معروف',
    ],
    'post_note_mentioned' => [
        'subject' => 'أشار إليك :author في ملاحظة',
        'title' => 'أشار إليك :author',
        'heading' => 'تمت الإشارة إليك في ملاحظة',
        'body' => 'أشار إليك :author في ملاحظة على منشور في مساحة العمل :workspace.',
        'post_title' => 'المنشور',
        'post_without_text' => 'لا يحتوي هذا المنشور على نص بعد.',
        'button' => 'عرض الملاحظة',
        'mention_everyone' => 'الجميع',
        'mention_unknown' => 'غير معروف',
    ],
    'post_approval_requested' => [
        'subject' => ':name طلب منك الموافقة على منشور',
        'title' => 'منشور يحتاج إلى موافقتك',
        'preview' => ':name طلب الموافقة في :workspace.',
        'heading' => 'منشور يحتاج إلى موافقتك',
        'body' => ':name (:email) طلب الموافقة في مساحة العمل :workspace.',
        'channel' => 'القناة',
        'requested_time' => 'الوقت المطلوب',
        'next_queue_slot' => 'الموعد التالي في قائمة الانتظار',
        'as_soon_as_approved' => 'فور الموافقة عليه',
        'post_without_text' => 'لا يحتوي هذا المنشور على نص بعد.',
        'button' => 'عرض المنشورات بانتظار الموافقة',
    ],

    'post_approved' => [
        'subject' => ':name وافق على منشورك',
        'title' => 'تمت الموافقة على منشورك',
        'preview' => ':name وافق على منشورك في :workspace.',
        'heading' => 'تمت الموافقة على منشورك',
        'body' => ':name وافق على منشورك في مساحة العمل :workspace.',
        'channel' => 'القناة',
        'goes_out' => 'موعد النشر',
        'channel_time' => ':channel: :time',
        'publishing_now' => 'يُنشر الآن',
        'button' => 'عرض في قائمة الانتظار',
    ],

    'post_rejected' => [
        'subject' => ':name لم يوافق على منشورك',
        'title' => 'لم تتم الموافقة على منشورك',
        'preview' => ':name أعاد منشورك إلى المسودات.',
        'heading' => 'لم تتم الموافقة على منشورك',
        'body' => ':name أعاد منشورك في مساحة العمل :workspace إلى المسودات.',
        'channel' => 'القناة',
        'button' => 'عرض في المسودات',
    ],

    'post_preview' => [
        'no_text' => 'منشور بدون نص',
        'error' => 'ما الذي حدث',
    ],

    'post_publish_failed' => [
        'subject' => 'فشل نشر منشورك في :workspace',
        'title' => 'فشل نشر منشورك',
        'preview' => 'فشل نشر منشورك',
        'heading' => 'فشل نشر منشورك',
        'body' => 'تعذر نشر منشورك في :workspace.',
        'button' => 'عرض المنشور',
    ],

    'post_published' => [
        'subject' => 'تم نشر منشورك في :workspace',
        'title' => 'تم نشر منشورك',
        'preview' => 'تم نشر منشورك بنجاح.',
        'heading' => 'تم نشر منشورك',
        'body' => 'تم نشر منشورك في مساحة العمل :workspace بنجاح.',
        'button' => 'عرض على الشبكة',
        'open_in_app' => 'فتح في TryPost',
    ],

    'webhook_paused' => [
        'subject' => 'تم إيقاف الويب هوك مؤقتًا: :endpoint',
        'title' => 'أُوقف الويب هوك مؤقتًا بعد إخفاقات متكررة',
        'preview' => 'أوقفنا ويب هوكًا مؤقتًا بعد 5 إخفاقات تسليم متتالية.',
        'heading' => 'أُوقف الويب هوك مؤقتًا بعد إخفاقات متكررة',
        'body' => 'أوقفنا ويب هوكًا مؤقتًا بعد 5 إخفاقات تسليم متتالية.',
        'next_steps' => 'راجع الـ endpoint وأعد تفعيله من صفحة تفاصيل الويب هوك.',
        'button' => 'عرض الويب هوك',
    ],

    'workspace_connections_disconnected' => [
        'subject' => '{1} حساب واحد يحتاج إلى إعادة الربط في :workspace|{2} حسابان يحتاجان إلى إعادة الربط في :workspace|[3,10] :count حسابات تحتاج إلى إعادة الربط في :workspace|[0,*] :count حسابًا يحتاج إلى إعادة الربط في :workspace',
        'title' => 'حسابات تحتاج إلى إعادة الربط',
        'heading' => 'حسابات تحتاج إلى إعادة الربط',
        'intro' => 'تم فصل الحسابات الاجتماعية التالية في مساحة العمل <strong>:workspace</strong> وتحتاج إلى إعادة الربط:',
        'reasons_title' => 'قد يكون هذا قد حدث بسبب:',
        'reason_expired' => 'انتهاء صلاحية رموز الوصول',
        'reason_revoked' => 'قيامك بإلغاء وصول TryPost على المنصة',
        'reason_changed' => 'قيام المنصة بتغيير متطلبات المصادقة الخاصة بها',
        'reconnect_cta' => 'يرجى إعادة ربط هذه الحسابات لمواصلة جدولة المنشورات ونشرها.',
        'button' => 'إعادة ربط الحسابات',
    ],

    'workspace_invite' => [
        'subject' => 'تمت دعوتك للانضمام إلى :workspace',
        'title' => 'تمت دعوتك للانضمام إلى :workspace',
        'preview' => 'تمت دعوتك للانضمام إلى :workspace',
        'heading' => 'تمت دعوتك!',
        'intro' => 'تمت دعوتك للتعاون في مساحة العمل <strong>:workspace</strong>.',
        'role' => 'تمت دعوتك بصفة <strong>:role</strong>.',
        'roles' => ['admin' => 'مشرف', 'member' => 'عضو', 'needs_approval' => 'عضو (منشوراته تحتاج إلى موافقة)'],
        'button' => 'قبول الدعوة',
        'expiry' => 'تنتهي صلاحية هذه الدعوة خلال 7 أيام.',
    ],

    'channel_connection_invite' => [
        'subject' => 'دعاك :workspace إلى ربط قنواتك',
        'title' => 'دعاك :workspace إلى ربط قنواتك',
        'preview' => 'اربط قنواتك على وسائل التواصل بـ :workspace ببضع نقرات.',
        'heading' => 'اربط قنواتك',
        'intro' => 'طلب منك :sender من :workspace ربط قنواتك على وسائل التواصل للنشر نيابةً عنك. لا تحتاج إلى حساب TryPost.',
        'button' => 'ربط قنواتي',
        'expiry' => 'يعمل هذا الرابط حتى :date (:timezone).',
    ],
];
