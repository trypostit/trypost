<?php

declare(strict_types=1);

return [
    'title' => 'الفوترة',

    'past_due_notice' => [
        'title' => 'دفعة متأخرة',
        'description' => 'حدّث طريقة الدفع للحفاظ على اشتراكك نشطًا.',
        'cta' => 'تحديث الدفع',
    ],

    'subscribe' => [
        'billed_monthly' => 'فوترة شهرية',
        'prices' => [
            'socials' => ['monthly' => '$19', 'yearly_per_month' => '$15.83', 'yearly' => '$190'],
            'workspaces' => ['monthly' => '$99', 'yearly_per_month' => '$82.50', 'yearly' => '$990'],
        ],
    ],

    'plans' => [
        'description' => 'يمكنك الترقية أو التخفيض في أي وقت.',
        'monthly' => 'شهري',
        'yearly' => 'سنوي',
        'save_two_months' => 'شهران مجانًا',
        'per_month' => '/شهر',
        'per_year' => '/سنة',
        'workspaces_one' => 'مساحة عمل واحدة',
        'workspaces_unlimited' => 'مساحات عمل غير محدودة',
        'workspaces_tooltip' => 'مساحة العمل هي علامة تجارية أو عميل واحد، منفصلة عن البقية: بحساباتها الاجتماعية وتوقيعاتها وتصنيفاتها وتحليلاتها وصلاحيات أعضائها واتصال MCP الخاص بها.',
        'current' => 'الخطة الحالية',
        'switch_to_yearly' => 'التبديل إلى السنوي',
        'switch_to_monthly' => 'التبديل إلى الشهري',
        'select' => 'اختر :plan',
        'upgrade' => 'الترقية إلى :plan',
        'downgrade' => 'الرجوع إلى :plan',
        'billed_yearly_total' => 'فوترة سنوية · :price (شهران مجانًا)',
        'socials_tagline' => 'مناسب لمنشئي المحتوى والعلامات الصغيرة.',
        'workspaces_tagline' => 'مناسب للوكالات والأعمال الكبيرة.',
        'everything_included' => 'كل شيء مشمول',
        'features' => [
            'networks_all' => 'جميع الشبكات الاجتماعية مشمولة',
            'networks_all_tooltip' => 'انشر عليها كلها من مكان واحد.',
            'accounts_unlimited' => 'حسابات اجتماعية غير محدودة',
            'accounts_unlimited_tooltip' => 'اربط أي عدد من الحسابات، حتى عدة حسابات من الشبكة نفسها. ثلاثة حسابات Instagram مثلًا.',
            'calendar' => 'تقويم المحتوى',
            'ideas' => 'تخطيط المحتوى',
            'ideas_tooltip' => 'دوّن أفكارك ونظّمها في مكان واحد وحوّل أفضلها إلى محتوى متى شئت.',
            'calendar_tooltip' => 'شاهد كل منشوراتك المجدولة والمنشورة في مكان واحد، حسب الشهر أو الأسبوع.',
            'ai' => 'مساعد كتابة بالذكاء الاصطناعي',
            'ai_tooltip' => 'اكتب منشوراتك وأعد صياغتها واضبط نبرتها بالذكاء الاصطناعي، بلغتك.',
            'mcp' => 'استخدم TryPost من Claude أو ChatGPT',
            'mcp_tooltip' => 'اربط Claude أو ChatGPT أو ذكاءً اصطناعيًا آخر. اطلب منه إنشاء المنشورات وجدولتها وملء قائمة الانتظار وتنظيم الأفكار وعرض نموك.',
            'repurpose' => 'إعادة نشر الفيديوهات تلقائيًا',
            'repurpose_tooltip' => 'نشرت فيديو على Instagram؟ يعيد TryPost نشره تلقائيًا على TikTok وYouTube وFacebook وشبكاتك الأخرى.',
            'analytics' => 'تحليلات متقدمة',
            'analytics_tooltip' => 'شاهد كل شبكاتك معًا، مثل إجمالي المتابعين، أو صفِّ حسب الشبكة والمنشور. المشاهدات والوصول والإعجابات والتعليقات وغيرها، لتعرف ما الذي ينجح.',
            'team' => 'أعضاء فريق غير محدودين',
            'team_tooltip' => 'ادعُ أي عدد من الأشخاص إلى فريقك دون تكلفة إضافية. حدّد ما يمكن لكل شخص فعله ووافق على المنشورات قبل نشرها.',
        ],
    ],

    'current_plan' => [
        'statuses' => [
            'active' => 'نشطة',
            'trial' => 'تجربة مجانية',
            'cancelling' => 'ملغاة',
            'past_due' => 'متأخرة',
        ],
        'change' => 'تغيير الخطة',
        'subscribe' => 'اشترك الآن',
        'trial_until' => 'فترة تجريبية حتى :date',
        'cancelled' => 'تم الإلغاء، ينتهي في :date',
        'discount_until' => 'خصم :discount حتى :date',
        'discount_forever' => 'خصم :discount على كل دفعة',
        'discount_once' => 'خصم :discount على دفعتك القادمة',
    ],

    'subscription' => [
        'title' => 'طرق الدفع',
        'default' => 'افتراضية',
        'description' => 'حدّث بطاقتك أو بيانات الفوترة على Stripe.',
        'no_payment_method' => 'لا توجد طريقة دفع مسجّلة بعد.',
        'expires_on' => 'تنتهي في :date',
        'manage_stripe' => 'الإدارة عبر Stripe',
    ],

    'tabs' => [
        'plan' => 'الخطة',
        'invoices' => 'الفواتير',
        'balance' => 'الرصيد',
    ],

    'invoices' => [
        'columns' => [
            'date' => 'التاريخ',
            'amount' => 'المبلغ',
            'status' => 'الحالة',
        ],
        'empty_title' => 'لا توجد فواتير بعد',
        'empty_description' => 'ستظهر فواتيرك هنا بعد أول دفعة.',
        'paid' => 'مدفوعة',
        'download' => 'تنزيل الفاتورة',
    ],

    'flash' => [
        'plan_changed' => 'أنت الآن على خطة :plan.',
        'cannot_manage' => 'يمكن لمالك الحساب فقط إدارة الفوترة.',
        'too_many_workspaces' => 'لديك :count من مساحات العمل. تتضمن هذه الخطة :limit — احذف الزائدة قبل التبديل.',
        'subscription_required' => 'يلزم وجود اشتراك نشط لاستخدام ميزات الذكاء الاصطناعي.',
    ],

    'processing' => [
        'page_title' => 'جارٍ المعالجة...',
        'title' => 'جارٍ معالجة اشتراكك',
        'description' => 'يرجى الانتظار بينما نُعِدّ حسابك. لن يستغرق هذا سوى لحظة.',
    ],
    'wallet' => [
        'subscription_required' => 'ليس لديك اشتراك نشط بعد. لإضافة رصيد لمنشوراتك على X، اشترك في خطتك.',
        'subscribe' => 'اشترك الآن',
        'banner' => [
            'owner_unsubscribed' => 'نفد رصيدك، لذا لا يمكن نشر منشوراتك على X. لإضافة رصيد، اشترك أولًا.',
            'subscribe' => 'اشترك الآن',
            'owner' => 'نفد رصيدك، لذا لا يمكن نشر منشوراتك على X.',
            'member' => 'نفد الرصيد، لذا لا يمكن نشر المنشورات على X. يمكن لـ :owner إضافة رصيد.',
            'add_funds' => 'إضافة رصيد',
        ],
        'checkout_item' => 'رصيد TryPost: :amount دولار أمريكي',
        'balance' => [
            'title' => 'الرصيد الحالي',
            'description' => 'يدفع تكلفة منشوراتك وInsights على X.',
        ],
        'add_funds' => [
            'button' => 'إضافة رصيد',
            'description' => 'اختر مبلغًا من :min إلى :max. ستدفع بالبطاقة عبر Stripe.',
            'custom' => 'مبلغ آخر',
            'submit' => 'إضافة :amount',
            'charge_in_reais' => 'ستدفع :amount.',
            'rate_unavailable' => 'تعذّر الحصول على سعر الصرف للدفع بالريال البرازيلي. حاول مرة أخرى.',
        ],
        'validation' => [
            'amount' => 'اختر مبلغًا من :min إلى :max.',
            'threshold_required' => 'أدخل الرصيد الذي يبدأ عنده الشحن التلقائي.',
            'threshold' => 'أدخل رصيدًا من :min إلى :max.',
            'monthly_limit' => 'أدخل حدًا شهريًا لا يزيد على :max.',
            'monthly_limit_below_amount' => 'اجعل الحد الشهري مساويًا على الأقل للمبلغ الذي تضيفه.',
        ],
        'auto_top_up' => [
            'needs_card' => 'لم تحفظ بطاقة بعد. لتفعيل الشحن التلقائي، أضف رصيدًا مرة واحدة باستخدام بطاقتك.',
            'title' => 'الشحن التلقائي',
            'description' => 'يضيف رصيدًا من بطاقتك عندما يقترب من النفاد، حتى تستمر منشوراتك على X في النشر.',
            'enabled' => 'الشحن تلقائيًا',
            'threshold' => 'عندما ينخفض الرصيد عن',
            'amount' => 'إضافة',
            'monthly_limit' => 'الحد الشهري',
            'monthly_limit_help' => 'اتركه فارغًا لعدم وضع حد.',
            'save' => 'حفظ',
            'rule' => 'عندما ينخفض رصيدك عن :threshold، تُضاف :amount من بطاقتك.',
            'rule_limit' => 'حتى :limit شهريًا.',
            'failed' => 'لم يكتمل آخر شحن تلقائي، لذا تم إيقاف الشحن التلقائي. لإعادة تفعيله، تحقق من بطاقتك أو أضف رصيدًا ببطاقة أخرى ثم احفظ هذه الإعدادات مرة أخرى.',
        ],
        'ledger' => [
            'title' => 'النشاط',
            'columns' => [
                'date' => 'التاريخ',
                'description' => 'الوصف',
                'amount' => 'المبلغ',
                'balance' => 'الرصيد',
            ],
            'empty_title' => 'لا يوجد نشاط بعد',
            'empty_description' => 'يظهر هنا الرصيد الذي تضيفه وما تنفقه على X.',
            'quantity' => ':description × :count',
        ],
        'types' => [
            'top_up' => 'رصيد مُضاف',
            'auto_top_up' => 'شحن تلقائي',
            'charge' => 'خصم',
            'refund' => 'استرداد',
            'refund_of' => 'استرداد: :operation',
            'adjustment' => 'تسوية',
            'card_refund' => 'استرداد إلى البطاقة',
            'refund_canceled' => 'إلغاء الاسترداد',
            'chargeback' => 'اعتراض على الدفع',
        ],
        'operations' => [
            'x_post_create' => 'منشور على X',
            'x_post_create_with_url' => 'منشور برابط على X',
            'x_post_read' => 'Insights المنشورات من X',
            'x_user_read' => 'Insights الملف الشخصي من X',
            'x_media_metadata_create' => 'نص بديل على X',
        ],
    ],
];
