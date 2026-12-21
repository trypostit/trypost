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
            'channels' => ['monthly' => '$19'],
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
        'channels_tagline' => 'ادفع فقط مقابل الحسابات التي تربطها.',
        'socials_tagline' => 'مناسب لمنشئي المحتوى والعلامات الصغيرة.',
        'workspaces_tagline' => 'مناسب للوكالات والأعمال الكبيرة.',
        'everything_included' => 'كل شيء مشمول',
        'features' => [
            'networks_all' => 'جميع الشبكات الاجتماعية مشمولة',
            'networks_all_tooltip' => 'انشر عليها كلها من مكان واحد.',
            'channels_included' => ':count حسابات اجتماعية مضمّنة',
            'channels_included_tooltip' => 'تحتاج إلى المزيد؟ يُضاف كل حساب إضافي إلى سعرك الشهري، وترى السعر الجديد قبل التأكيد.',
            'channels_capped' => 'حتى :count حسابات اجتماعية',
            'channels_capped_tooltip' => 'تغطي خطتك حتى :count حسابات. لربط المزيد، تنتقل إلى الخطة التي تُحتسب لكل حساب.',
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
        'payments' => 'المدفوعات',
        'balance' => 'الرصيد',
    ],

    'payments' => [
        'columns' => [
            'date' => 'التاريخ',
            'type' => 'النوع',
            'amount' => 'المبلغ',
            'status' => 'الحالة',
        ],
        'kinds' => [
            'subscription' => 'الاشتراك',
            'wallet' => 'شحن الرصيد',
        ],
        'empty_title' => 'لا توجد مدفوعات بعد',
        'empty_description' => 'ستظهر مدفوعاتك هنا بعد أول دفعة.',
        'paid' => 'مدفوعة',
        'view' => 'عرض الفاتورة',
        'invoice_unavailable' => 'تعذّر فتح هذه الفاتورة. حاول مرة أخرى.',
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
        'subscription_required' => 'ليس لديك خطة بعد. لإضافة رصيد، اشترك أولًا.',
        'subscribe' => 'اشترك الآن',
        'checkout_item' => 'رصيد TryPost: :amount دولار أمريكي',
        'balance' => [
            'title' => 'الرصيد الحالي',
            'description' => 'يدفع تكلفة منشوراتك وInsights على X.',
        ],
        'add_funds' => [
            'button' => 'إضافة رصيد',
            'description' => 'اختر مبلغًا من :min إلى :max.',
            'custom' => 'مبلغ آخر',
            'submit' => 'إضافة :amount',
            'rate_unavailable' => 'تعذّر تحميل السعر بعملتك. حاول مرة أخرى.',
        ],
        'validation' => [
            'amount' => 'اختر مبلغًا من :min إلى :max.',
            'threshold_required' => 'أدخل الرصيد الذي يبدأ عنده الشحن.',
            'threshold' => 'أدخل رصيدًا من :min إلى :max.',
            'monthly_limit' => 'أدخل حدًا شهريًا لا يزيد على :max.',
            'monthly_limit_below_amount' => 'اجعل الحد الشهري مساويًا على الأقل للمبلغ الذي تضيفه.',
        ],
        'auto_top_up' => [
            'needs_card' => 'لم تحفظ بطاقة بعد. لتفعيل الشحن التلقائي، أضف رصيدًا مرة واحدة باستخدام بطاقتك.',
            'title' => 'الشحن التلقائي',
            'description' => 'نخصم من بطاقتك عندما ينخفض رصيدك، حتى تستمر منشوراتك على X في النشر.',
            'enabled' => 'الشحن تلقائيًا',
            'threshold' => 'عندما ينخفض الرصيد عن',
            'amount' => 'إضافة',
            'monthly_limit' => 'الحد الشهري',
            'monthly_limit_help' => 'اتركه فارغًا لعدم وضع حد.',
            'save' => 'حفظ',
            'off' => 'الشحن التلقائي متوقف.',
            'rule' => 'عندما ينخفض رصيدك عن :threshold، نضيف :amount من بطاقتك.',
            'rule_limit' => 'حتى :limit شهريًا.',
            'failed' => 'لم تكتمل آخر عملية شحن تلقائي، لذا أوقفناها. تحقق من بطاقتك أو أضف رصيدًا ببطاقة أخرى ثم احفظ لإعادة تفعيلها.',
        ],
    ],
    'channels' => [
        'dialog' => [
            'add_title' => 'أضف قناة إلى خطتك',
            'move_title' => 'انتقل إلى الخطة التي تُحتسب لكل قناة',
            'add_description' => 'تتضمن خطتك :included قنوات. مع هذه ستصبح لديك :count، مقابل :monthly شهريًا.',
            'move_description' => 'تغطي خطتك حتى :included قناة. لربط المزيد، تنتقل إلى الخطة التي تُحتسب لكل قناة: :count قناة مقابل :monthly شهريًا.',
            'due_now' => 'تدفع :amount اليوم مقابل ما تبقى من هذه الفترة.',
            'load_failed' => 'تعذّر تحميل السعر الجديد. حاول مرة أخرى.',
            'retry' => 'حاول مرة أخرى',
            'add_confirm' => 'أضف وادفع',
            'move_confirm' => 'غيّر الخطة',
        ],
        'errors' => [
            'charge_refused' => 'رُفضت بطاقتك، لذلك لم تُربط القناة. حدّث البطاقة في الفوترة وحاول مرة أخرى.',
            'owner_must_add' => 'لا مكان في خطتك لقناة أخرى. لربط المزيد، يجب أن يربطها :owner.',
            'past_due' => 'فشلت دفعتك الأخيرة، لذلك لا يمكنك إضافة قنوات بعد. حدّث البطاقة في الفوترة وحاول مرة أخرى.',
            'subscribe' => 'لربط القنوات، اشترك في خطة أولًا.',
        ],
    ],
];
