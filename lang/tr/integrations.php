<?php

declare(strict_types=1);

return [
    'title' => 'Entegrasyonlar',
    'description' => 'TryPost’u yapay zekâlarına ve otomasyonlarına bağla.',
    'setup' => 'Kurulum',
    'examples' => 'Dene',
    'examples_prompts' => 'Başlamak için bu prompt’lardan birini kopyala.',
    'examples_workflows' => 'Oluşturabileceğin birkaç iş akışı.',
    'setup_guide' => 'Kurulum rehberini oku',
    'manage_keys' => 'Anahtarları yönet',
    'key_admin_only' => ':name bağlantısı için bir workspace yöneticisinin bu anahtarı üretmesi gerekiyor.',
    'connected' => 'Bu workspace’e bağlı.',
    'see_connected' => 'Bağlı uygulamaları gör',
    'show_config' => 'Yapılandırmayı göster',
    'package' => 'Paket adı',
    'ai' => [
        'tagline' => ':name ile gönderi planla ve yayınla.',
        'intro' => ':name ile gönderilerini yaz, planla ve yayınla, sırada ne olduğuna ve kanallarının nasıl gittiğine bak.',
    ],
    'prompts' => [
        'week' => 'Bu hafta için hangi gönderilerim planlandı?',
        'draft' => 'Yeni özelliğimiz hakkında bir LinkedIn gönderisi taslağı yaz',
    ],
    'steps' => [
        'listed' => [
            'title' => 'TryPost’u :name içinde aç',
            'description' => 'TryPost sayfasında Bağlan’a tıkla.',
        ],
        'manual_chatgpt' => [
            'title' => 'TryPost’u bağlayıcı olarak ekle',
            'description' => 'ChatGPT’de Developer mode’u aç, bir bağlayıcı oluştur ve bu değerleri yapıştır. ChatGPT’nin TryPost adresine herkese açık HTTPS üzerinden erişebilmesi gerekir.',
        ],
        'manual_claude' => [
            'title' => 'TryPost’u bağlayıcı olarak ekle',
            'description' => 'Claude’da özel bir bağlayıcı ekle ve bu değerleri yapıştır. Claude’un TryPost adresine herkese açık HTTPS üzerinden erişebilmesi gerekir.',
        ],
        'manual_mcp' => [
            'title' => 'TryPost’u uygulamana ekle',
            'description' => 'Uygulamana bir MCP sunucusu ekle ve adı ve URL’yi ya da yapılandırmayı yapıştır.',
        ],
        'login' => [
            'title' => 'TryPost’a giriş yap',
            'description' => 'Kullanmak istediğin workspace’i seç ve Yetkilendir’e tıkla.',
        ],
        'ask' => [
            'title' => 'Sohbet başlat',
            'description' => 'İhtiyacın olanı kendi sözlerinle iste.',
        ],
        'api_key' => [
            'title' => 'API anahtarı üret',
            'description' => ':name bu workspace’e bu anahtarla erişir. Her anahtar tek bir workspace ile çalışır.',
        ],
        'n8n_node' => [
            'title' => 'TryPost node’unu bul',
            'description' => 'n8n node panelinde TryPost’u ara. n8n’i kendin barındırıyorsan bu paketi Settings > Community Nodes bölümünden kur.',
        ],
        'n8n_credential' => [
            'title' => 'Kimlik bilgini ekle',
            'description' => 'Bir TryPost API kimlik bilgisi oluştur ve anahtarını yapıştır.',
        ],
        'n8n_credential_self_hosted' => [
            'title' => 'Kimlik bilgini ekle',
            'description' => 'Bir TryPost API kimlik bilgisi oluştur, anahtarını yapıştır ve Base URL alanına bu adresi gir.',
        ],
        'n8n_build' => [
            'title' => 'İş akışını oluştur',
            'description' => 'TryPost node’unu ekle, Post > Create’i seç ve bir kanal belirle.',
        ],
        'zapier_open' => [
            'title' => 'TryPost’u Zapier’de aç',
            'description' => 'Daveti kabul et, ardından TryPost ile yeni bir Zap başlat.',
        ],
        'zapier_connection' => [
            'title' => 'Hesabını bağla',
            'description' => 'Zapier istediğinde anahtarını yapıştır.',
        ],
        'zapier_build' => [
            'title' => 'Zap’ini oluştur',
            'description' => 'Bir TryPost tetikleyicisi veya eylemi seç.',
        ],
    ],
    'n8n' => [
        'tagline' => 'Gönderilerini n8n ile otomatikleştir.',
        'intro' => 'Resmi TryPost node’u ile herhangi bir n8n iş akışından gönderi oluştur, planla ve yayınla. n8n AI Agent da onu araç olarak kullanabilir.',
        'examples' => [
            'sheet' => 'Google E-Tablolar’daki içerik takviminin her satırını kendi tarihine planlamak',
            'rss' => 'Blogundaki her yeni yazıyı bir kanalın kuyruğuna eklemek',
            'notion' => 'Her yeni Notion sayfasını bir gönderi taslağına dönüştürmek',
            'agent' => 'Bir AI Agent’ın gönderi yazıp ekibinin incelemesi için taslak olarak kaydetmesi',
        ],
    ],
    'zapier' => [
        'tagline' => 'Gönderilerini Zapier ile otomatikleştir.',
        'intro' => 'Zaten kullandığın uygulamalardan gönderi ve fikir oluştur, bir gönderi yayınlandığında, başarısız olduğunda veya onay beklediğinde Zap başlat.',
        'examples' => [
            'sheet' => 'Google E-Tablolar’daki içerik takviminin her satırını kendi tarihine planlamak',
            'wordpress' => 'Her yeni WordPress yazısını bir kanalın kuyruğuna eklemek',
            'slack' => 'Bir gönderi yayınlanamadığında Slack mesajı göndermek',
            'trello' => 'Yeni bir Trello kartını TryPost’ta bir fikre dönüştürmek',
        ],
    ],
    'mcp' => [
        'name' => 'Diğer uygulamalar',
        'tagline' => 'MCP destekleyen herhangi bir uygulamayı bağla.',
        'intro' => 'TryPost’u Cursor, Codex, Grok ve MCP destekleyen diğer tüm uygulamalarda kullan.',
    ],
    'base_url' => 'Base URL',

    'media_source_popup' => [
        'title_success' => 'Tasarım alındı',
        'title_error' => 'Bir şeyler ters gitti',
        'closing' => 'Bu pencere otomatik olarak kapanacak.',
        'manual_close' => 'Bu pencereyi artık kapatabilirsiniz.',
        'canva_return' => 'Tasarımınız TryPost\'a geliyor.',
        'title_connected' => 'Bağlandı',
        'google_drive_ready' => 'Google Drive bağlandı. Dosyanızı TryPost\'ta seçin.',
        'google_photos_opening' => 'Google Photos açılıyor…',
    ],
];
