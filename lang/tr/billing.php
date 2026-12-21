<?php

declare(strict_types=1);

return [
    'title' => 'Faturalandırma',

    'past_due_notice' => [
        'title' => 'Ödeme gecikmiş',
        'description' => 'Aboneliğinizi etkin tutmak için ödeme yönteminizi güncelleyin.',
        'cta' => 'Ödemeyi güncelle',
    ],

    'subscribe' => [
        'billed_monthly' => 'Aylık faturalandırılır',
        'prices' => [
            'channels' => ['monthly' => '$19'],
            'socials' => ['monthly' => '$19', 'yearly_per_month' => '$15.83', 'yearly' => '$190'],
            'workspaces' => ['monthly' => '$99', 'yearly_per_month' => '$82.50', 'yearly' => '$990'],
        ],
    ],

    'plans' => [
        'description' => 'İstediğiniz zaman yükseltin veya düşürün.',
        'monthly' => 'Aylık',
        'yearly' => 'Yıllık',
        'save_two_months' => '2 ay ücretsiz',
        'per_month' => '/ay',
        'per_year' => '/yıl',
        'workspaces_one' => 'Bir workspace',
        'workspaces_unlimited' => 'Sınırsız workspace',
        'workspaces_tooltip' => 'Workspace, diğerlerinden ayrı tutulan tek bir marka veya müşteridir: kendi sosyal medya hesapları, imzaları, etiketleri, analizleri, üye izinleri ve MCP bağlantısı vardır.',
        'current' => 'Mevcut plan',
        'switch_to_yearly' => 'Yıllığa geç',
        'switch_to_monthly' => 'Aylığa geç',
        'select' => ':plan seç',
        'upgrade' => ':plan’e yükselt',
        'downgrade' => ':plan’e düşür',
        'billed_yearly_total' => 'Yıllık faturalandırılır · :price (2 ay bedava)',
        'channels_tagline' => 'Yalnızca bağladığınız hesaplar için ödeyin.',
        'socials_tagline' => 'İçerik üreticileri ve küçük markalar için.',
        'workspaces_tagline' => 'Ajanslar ve büyük işletmeler için.',
        'everything_included' => 'Her şey dahil',
        'features' => [
            'networks_all' => 'Tüm sosyal ağlar dahil',
            'networks_all_tooltip' => 'Hepsinde tek bir yerden paylaş.',
            'channels_included' => ':count sosyal hesap dahil',
            'channels_included_tooltip' => 'Daha fazlası mı gerekiyor? Her ek hesap aylık fiyatınıza eklenir ve yeni fiyatı onaylamadan önce görürsünüz.',
            'channels_capped' => ':count sosyal hesaba kadar',
            'channels_capped_tooltip' => 'Planınız :count hesaba kadar kapsar. Daha fazlasını bağlamak için hesap başına ücretlendirilen plana geçersiniz.',
            'calendar' => 'İçerik takvimi',
            'ideas' => 'İçerik planlama',
            'ideas_tooltip' => 'Fikirlerini not al, hepsini tek yerde düzenle ve en iyilerini istediğin zaman içeriğe dönüştür.',
            'calendar_tooltip' => 'Planlanan ve yayınlanan tüm gönderilerini tek yerde, aylık ya da haftalık gör.',
            'ai' => 'Yapay zekâ yazma asistanı',
            'ai_tooltip' => 'Gönderilerini yapay zekâyla yaz, yeniden yaz ve tonunu ayarla; kendi dilinde.',
            'mcp' => 'TryPost’u Claude veya ChatGPT’den kullan',
            'mcp_tooltip' => 'Claude, ChatGPT veya başka bir yapay zekâ bağla. Gönderi oluşturmasını ve planlamasını, sıranı doldurmasını, fikirleri düzenlemesini ve büyümeni göstermesini iste.',
            'repurpose' => 'Otomatik video yeniden paylaşımı',
            'repurpose_tooltip' => 'Instagram’da bir video mu paylaştın? TryPost onu otomatik olarak TikTok, YouTube, Facebook ve diğer ağlarında yeniden paylaşır.',
            'analytics' => 'Gelişmiş analiz',
            'analytics_tooltip' => 'Tüm ağlarını birlikte gör, örneğin toplam takipçini, ya da ağa ve gönderiye göre filtrele. Görüntülenme, erişim, beğeni, yorum ve dahası; neyin işe yaradığını bil.',
            'team' => 'Sınırsız ekip üyesi',
            'team_tooltip' => 'Ekibinize istediğiniz kadar kişi davet edin, ek ücret yok. Her kişinin ne yapabileceğini belirleyin ve gönderileri yayından önce onaylayın.',
        ],
    ],

    'current_plan' => [
        'statuses' => [
            'active' => 'Aktif',
            'trial' => 'Ücretsiz deneme',
            'cancelling' => 'İptal edildi',
            'past_due' => 'Gecikmiş',
        ],
        'change' => 'Planı değiştir',
        'subscribe' => 'Şimdi abone ol',
        'trial_until' => ':date tarihine kadar deneme',
        'cancelled' => 'İptal edildi, :date tarihinde sona erer',
        'discount_until' => ':date tarihine kadar :discount indirim',
        'discount_forever' => 'Her ödemede :discount indirim',
        'discount_once' => 'Sonraki ödemenizde :discount indirim',
    ],

    'subscription' => [
        'title' => 'Ödeme yöntemleri',
        'default' => 'Varsayılan',
        'description' => 'Kartınızı veya fatura bilgilerinizi Stripe’da güncelleyin.',
        'no_payment_method' => 'Henüz kayıtlı ödeme yöntemi yok.',
        'expires_on' => 'Son kullanma: :date',
        'manage_stripe' => 'Stripe\'ta yönet',
    ],

    'tabs' => [
        'plan' => 'Plan',
        'payments' => 'Ödemeler',
        'balance' => 'Bakiye',
    ],

    'payments' => [
        'columns' => [
            'date' => 'Tarih',
            'type' => 'Tür',
            'amount' => 'Tutar',
            'status' => 'Durum',
        ],
        'kinds' => [
            'subscription' => 'Abonelik',
            'wallet' => 'Bakiye yükleme',
        ],
        'empty_title' => 'Henüz ödeme yok',
        'empty_description' => 'Ödemeleriniz ilk ödemenizden sonra burada görünür.',
        'paid' => 'Ödendi',
        'view' => 'Faturayı görüntüle',
        'invoice_unavailable' => 'Bu fatura açılamadı. Tekrar deneyin.',
    ],

    'flash' => [
        'plan_changed' => 'Artık :plan planındasınız.',
        'cannot_manage' => 'Faturalandırmayı yalnızca hesap sahibi yönetebilir.',
        'too_many_workspaces' => ':count workspace\'iniz var. Bu plan :limit içeriyor — geçmeden önce fazlaları silin.',
        'subscription_required' => 'AI özelliklerini kullanmak için etkin bir abonelik gereklidir.',
    ],

    'processing' => [
        'page_title' => 'İşleniyor...',
        'title' => 'Aboneliğiniz işleniyor',
        'description' => 'Hesabınızı ayarlarken lütfen bekleyin. Bu yalnızca bir an sürecek.',
    ],
    'wallet' => [
        'subscription_required' => 'Henüz bir planınız yok. Bakiye yüklemek için önce abone olun.',
        'subscribe' => 'Şimdi abone ol',
        'checkout_item' => 'TryPost bakiyesi: :amount ABD$',
        'balance' => [
            'title' => 'Güncel bakiye',
            'description' => 'X\'teki gönderilerinizin ve Insights\'ın ücretini öder.',
        ],
        'add_funds' => [
            'button' => 'Bakiye yükle',
            'description' => ':min ile :max arasında bir tutar seçin.',
            'custom' => 'Başka tutar',
            'submit' => ':amount yükle',
            'rate_unavailable' => 'Fiyat para biriminizde yüklenemedi. Tekrar deneyin.',
        ],
        'validation' => [
            'amount' => ':min ile :max arasında bir tutar seçin.',
            'threshold_required' => 'Yüklemenin yapılacağı bakiyeyi girin.',
            'threshold' => ':min ile :max arasında bir bakiye girin.',
            'monthly_limit' => 'En fazla :max olan bir aylık limit girin.',
            'monthly_limit_below_amount' => 'Aylık limit, yüklenecek tutardan az olamaz.',
        ],
        'auto_top_up' => [
            'needs_card' => 'Henüz bir kart kaydetmediniz. Otomatik yüklemeyi açmak için kartınızla bir kez bakiye yükleyin.',
            'title' => 'Otomatik yükleme',
            'description' => 'Bakiyeniz azaldığında kartınızdan ödeme alırız, böylece X gönderileriniz yayınlanmaya devam eder.',
            'enabled' => 'Otomatik yükle',
            'threshold' => 'Bakiye şunun altındaysa',
            'amount' => 'Yüklenecek tutar',
            'monthly_limit' => 'Aylık limit',
            'monthly_limit_help' => 'Limit istemiyorsanız boş bırakın.',
            'save' => 'Kaydet',
            'off' => 'Otomatik yükleme kapalı.',
            'rule' => 'Bakiyeniz :threshold altına düştüğünde kartınızdan :amount yükleriz.',
            'rule_limit' => 'Ayda en fazla :limit.',
            'failed' => 'Son otomatik yüklemeniz gerçekleşmedi, bu yüzden kapattık. Kartınızı kontrol edin ya da başka bir kartla bakiye yükleyin, sonra tekrar açmak için kaydedin.',
        ],
    ],
    'channels' => [
        'dialog' => [
            'add_title' => 'Planınıza kanal ekleyin',
            'move_title' => 'Kanal başına ücretlendirilen plana geçin',
            'add_description' => 'Planınız :included kanal içeriyor. Bununla :count kanalınız olur, aylık :monthly.',
            'move_description' => 'Planınız :included kanala kadar kapsar. Daha fazlasını bağlamak için kanal başına ücretlendirilen plana geçersiniz: :count kanal, aylık :monthly.',
            'due_now' => 'Bu dönemin kalanı için bugün :amount ödersiniz.',
            'load_failed' => 'Yeni fiyat yüklenemedi. Tekrar deneyin.',
            'retry' => 'Tekrar dene',
            'add_confirm' => 'Ekle ve öde',
            'move_confirm' => 'Planı değiştir',
        ],
        'errors' => [
            'charge_refused' => 'Kartınız reddedildi, bu yüzden kanal bağlanmadı. Faturalandırma\'da kartınızı güncelleyip tekrar deneyin.',
            'owner_must_add' => 'Planınızda başka bir kanal için yer yok. Daha fazlasını bağlamak için :owner bağlamalı.',
            'past_due' => 'Son ödemeniz başarısız oldu, bu yüzden henüz kanal ekleyemezsiniz. Faturalandırma\'da kartınızı güncelleyip tekrar deneyin.',
            'subscribe' => 'Kanal bağlamak için önce bir plana abone olun.',
        ],
    ],
];
