<?php

declare(strict_types=1);

return [
    'title' => 'MCP',
    'subtitle' => 'Yapay zekâ asistanlarını bağlayın.',
    'copy' => 'Kopyala',
    'name_label' => 'Ad',
    'url_label' => 'Sunucu URL’si',
    'config_label' => 'Config',
    'connect_app' => 'Uygulama bağla',
    'connected_description' => 'Giriş yaptığınız asistanlar. Artık kullanmadıklarınızın bağlantısını kesebilirsiniz.',
    'connected_empty_title' => 'Bağlı uygulama yok',
    'connected_empty' => 'Burada görmek için Claude, ChatGPT veya başka bir uygulama bağla.',
    'disconnect' => 'Bağlantıyı kes',
    'disconnect_title' => 'Uygulama bağlantısını kes',
    'disconnect_confirm' => 'Bu, uygulamayı TryPost’tan çıkarır. MCP’yi yeniden kullanmak için tekrar bağlanması gerekir.',
    'disconnected' => 'Uygulama bağlantısı kesildi.',
    'copied' => 'Kopyalandı',
    'last_used' => 'Son kullanım',
    'never' => 'Hiç',
    'connector_name' => 'TryPost',

    'authorize' => [
        'page_title' => 'Uygulamayı yetkilendir - TryPost',
        'app_title' => 'MCP\'yi yetkilendir',
        'heading' => ':client uygulamasını yetkilendir',
        'intro' => 'Bu uygulama şunları yapabilecek:',
        'intro_capability' => 'Kullanılabilir MCP işlevlerini kullanma.',
        'logged_in_as' => 'Giriş yapan hesap:',
        'workspace' => 'Çalışma alanı:',
        'workspace_scope' => 'Bu bağlantı yalnızca seçilen çalışma alanına erişir.',
        'permissions' => 'İzinler:',
        'cancel' => 'İptal',
        'approve' => 'Yetkilendir',
        'approving' => 'Yetkilendiriliyor...',
        'select_workspace' => 'Çalışma alanı seçin',
        'search_workspace' => 'Çalışma alanı ara...',
        'no_workspace_found' => 'Çalışma alanı bulunamadı',
        'scope_mcp_use' => 'MCP sunucusunu kullan',
        'error_page_title' => 'Yetkilendirme başarısız - TryPost',
        'error_title' => 'Bağlanılamadı',
        'error_body' => 'Bu yetkilendirme isteği geçersiz veya süresi dolmuş. Bu pencereyi kapatıp MCP istemcinizden yeniden bağlanmayı deneyin.',
        'error_code' => 'Hata: :error',
    ],

    'dialog' => [
        'title' => ':client ile TryPost’u bağla',
        'description' => 'Yaklaşık bir dakika sürer. Bağlandığınız anda bu sayfa güncellenir.',
        'open' => ':client uygulamasını aç',
        'steps' => [
            'open' => 'TryPost’u :client içinde aç ve Bağlan’a tıkla',
            'login' => 'TryPost’a giriş yap ve workspace’i seç',
        ],
        'waiting' => 'Yapay zekânın bağlanması bekleniyor…',
    ],
];
