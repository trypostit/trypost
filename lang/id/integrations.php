<?php

declare(strict_types=1);

return [
    'title' => 'Integrasi',
    'description' => 'Hubungkan TryPost ke asisten AI dan otomatisasi kamu.',
    'setup' => 'Penyiapan',
    'examples' => 'Coba sekarang',
    'examples_prompts' => 'Salin salah satu prompt ini untuk memulai.',
    'examples_workflows' => 'Beberapa alur kerja yang bisa kamu buat.',
    'setup_guide' => 'Baca panduan penyiapan',
    'manage_keys' => 'Kelola key',
    'key_admin_only' => 'Untuk menghubungkan :name, admin workspace perlu membuat key ini.',
    'connected' => 'Terhubung ke workspace ini.',
    'see_connected' => 'Lihat aplikasi terhubung',
    'show_config' => 'Lihat konfigurasi',
    'package' => 'Nama paket',
    'ai' => [
        'tagline' => 'Rencanakan dan terbitkan postingan dari :name.',
        'intro' => 'Minta :name membuat draf, menjadwalkan, dan menerbitkan postinganmu, lalu cek jadwal berikutnya dan performa channel kamu.',
    ],
    'prompts' => [
        'week' => 'Postingan apa saja yang dijadwalkan untuk minggu ini?',
        'draft' => 'Buat draf postingan LinkedIn tentang fitur baru kami',
    ],
    'steps' => [
        'listed' => [
            'title' => 'Buka TryPost di :name',
            'description' => 'Di halaman TryPost, klik Connect.',
        ],
        'manual_chatgpt' => [
            'title' => 'Tambahkan TryPost sebagai connector',
            'description' => 'Aktifkan Developer mode di ChatGPT, buat connector, lalu tempel nilai berikut. ChatGPT harus bisa mengakses alamat TryPost kamu lewat HTTPS publik.',
        ],
        'manual_claude' => [
            'title' => 'Tambahkan TryPost sebagai connector',
            'description' => 'Tambahkan connector kustom di Claude, lalu tempel nilai berikut. Claude harus bisa mengakses alamat TryPost kamu lewat HTTPS publik.',
        ],
        'manual_mcp' => [
            'title' => 'Tambahkan TryPost ke aplikasi kamu',
            'description' => 'Tambahkan server MCP di aplikasi kamu, lalu tempel nama dan URL, atau konfigurasinya.',
        ],
        'login' => [
            'title' => 'Masuk ke TryPost',
            'description' => 'Pilih workspace yang ingin kamu pakai, lalu klik Otorisasi.',
        ],
        'ask' => [
            'title' => 'Mulai obrolan',
            'description' => 'Minta apa yang kamu butuhkan dengan kata-katamu sendiri.',
        ],
        'api_key' => [
            'title' => 'Buat API Key',
            'description' => ':name memakainya untuk mengakses workspace ini. Setiap key hanya berlaku untuk satu workspace.',
        ],
        'n8n_node' => [
            'title' => 'Temukan node TryPost',
            'description' => 'Cari TryPost di panel node n8n. Kalau kamu meng-host n8n sendiri, instal paket ini di Settings > Community Nodes.',
        ],
        'n8n_credential' => [
            'title' => 'Tambahkan kredensial kamu',
            'description' => 'Buat kredensial TryPost API, lalu tempel key kamu.',
        ],
        'n8n_credential_self_hosted' => [
            'title' => 'Tambahkan kredensial kamu',
            'description' => 'Buat kredensial TryPost API, tempel key kamu, lalu isi Base URL dengan alamat ini.',
        ],
        'n8n_build' => [
            'title' => 'Buat alur kerja kamu',
            'description' => 'Tambahkan node TryPost, pilih Post > Create, lalu pilih channel.',
        ],
        'zapier_open' => [
            'title' => 'Buka TryPost di Zapier',
            'description' => 'Terima undangannya, lalu mulai Zap baru dengan TryPost.',
        ],
        'zapier_connection' => [
            'title' => 'Hubungkan akun kamu',
            'description' => 'Saat Zapier meminta, tempel key kamu.',
        ],
        'zapier_build' => [
            'title' => 'Buat Zap kamu',
            'description' => 'Pilih trigger atau action TryPost.',
        ],
    ],
    'n8n' => [
        'tagline' => 'Otomatiskan postinganmu dengan n8n.',
        'intro' => 'Buat, jadwalkan, dan terbitkan postingan dari alur kerja n8n mana pun dengan node resmi TryPost. AI Agent n8n juga bisa memakainya sebagai alat.',
        'examples' => [
            'sheet' => 'Menjadwalkan setiap baris kalender konten Google Sheets sesuai tanggalnya',
            'rss' => 'Menambahkan setiap artikel baru dari blog kamu ke antrean channel',
            'notion' => 'Mengubah setiap halaman Notion baru menjadi draf postingan',
            'agent' => 'Membiarkan AI Agent menulis postingan dan menyimpannya sebagai draf untuk ditinjau tim kamu',
        ],
    ],
    'zapier' => [
        'tagline' => 'Otomatiskan postinganmu dengan Zapier.',
        'intro' => 'Buat postingan dan ide dari aplikasi yang sudah kamu pakai, dan mulai Zap saat postingan terbit, gagal, atau perlu persetujuan.',
        'examples' => [
            'sheet' => 'Menjadwalkan setiap baris kalender konten Google Sheets sesuai tanggalnya',
            'wordpress' => 'Menambahkan setiap artikel WordPress baru ke antrean channel',
            'slack' => 'Mengirim pesan Slack saat postingan gagal terbit',
            'trello' => 'Mengubah kartu Trello baru menjadi ide di TryPost',
        ],
    ],
    'mcp' => [
        'name' => 'Aplikasi lain',
        'tagline' => 'Hubungkan aplikasi apa pun yang mendukung MCP.',
        'intro' => 'Gunakan TryPost dari Cursor, Codex, Grok, dan aplikasi lain apa pun yang mendukung MCP.',
    ],
    'base_url' => 'Base URL',

    'media_source_popup' => [
        'title_success' => 'Desain diterima',
        'title_error' => 'Terjadi kesalahan',
        'closing' => 'Jendela ini akan tertutup otomatis.',
        'manual_close' => 'Kamu bisa menutup jendela ini sekarang.',
        'canva_return' => 'Desainmu sedang dikirim ke TryPost.',
        'title_connected' => 'Terhubung',
        'google_drive_ready' => 'Google Drive terhubung. Pilih file-mu di TryPost.',
        'google_photos_opening' => 'Membuka Google Photos…',
    ],
];
