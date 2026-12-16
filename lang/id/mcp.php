<?php

declare(strict_types=1);

return [
    'title' => 'MCP',
    'subtitle' => 'Hubungkan asisten AI ke workspace kamu.',
    'copy' => 'Salin',
    'name_label' => 'Nama',
    'url_label' => 'URL server',
    'config_label' => 'Konfigurasi',
    'connect_app' => 'Hubungkan aplikasi',
    'connected_description' => 'Asisten yang sudah kamu hubungkan dengan akunmu. Kamu bisa memutus yang tidak lagi kamu pakai.',
    'connected_empty_title' => 'Belum ada aplikasi terhubung',
    'connected_empty' => 'Hubungkan Claude, ChatGPT, atau aplikasi lain untuk melihatnya di sini.',
    'disconnect' => 'Putuskan koneksi',
    'disconnect_title' => 'Putuskan koneksi aplikasi',
    'disconnect_confirm' => 'Aplikasi ini akan dikeluarkan dari TryPost. Aplikasi perlu dihubungkan lagi sebelum bisa memakai MCP.',
    'disconnected' => 'Koneksi aplikasi diputus.',
    'copied' => 'Tersalin',
    'last_used' => 'Terakhir dipakai',
    'never' => 'Belum pernah',
    'connector_name' => 'TryPost',

    'authorize' => [
        'page_title' => 'Otorisasi Aplikasi - TryPost',
        'app_title' => 'Otorisasi MCP',
        'heading' => 'Otorisasi :client',
        'intro' => 'Aplikasi ini akan bisa:',
        'intro_capability' => 'Memakai fungsi MCP yang tersedia.',
        'logged_in_as' => 'Masuk sebagai:',
        'workspace' => 'Workspace:',
        'workspace_scope' => 'Koneksi ini hanya akan mengakses workspace yang dipilih.',
        'permissions' => 'Izin:',
        'cancel' => 'Batal',
        'approve' => 'Otorisasi',
        'approving' => 'Mengotorisasi...',
        'select_workspace' => 'Pilih workspace',
        'search_workspace' => 'Cari workspace...',
        'no_workspace_found' => 'Workspace tidak ditemukan',
        'scope_mcp_use' => 'Memakai server MCP',
        'error_page_title' => 'Otorisasi gagal - TryPost',
        'error_title' => 'Tidak bisa terhubung',
        'error_body' => 'Permintaan otorisasi ini tidak valid atau sudah kedaluwarsa. Tutup jendela ini dan coba hubungkan lagi dari klien MCP-mu.',
        'error_code' => 'Kesalahan: :error',
    ],

    'dialog' => [
        'title' => 'Hubungkan TryPost ke :client',
        'description' => 'Hanya butuh sekitar satu menit. Halaman ini langsung diperbarui begitu kamu terhubung.',
        'open' => 'Buka :client',
        'steps' => [
            'open' => 'Buka TryPost di :client dan klik Connect',
            'login' => 'Masuk ke TryPost dan pilih workspace kamu',
        ],
        'waiting' => 'Menunggu AI kamu terhubung…',
    ],
];
