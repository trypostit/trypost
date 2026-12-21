<?php

declare(strict_types=1);

return [
    'title' => 'Tagihan',

    'past_due_notice' => [
        'title' => 'Pembayaran terlambat',
        'description' => 'Perbarui metode pembayaranmu agar langganan tetap aktif.',
        'cta' => 'Perbarui pembayaran',
    ],

    'subscribe' => [
        'billed_monthly' => 'Ditagih bulanan',
        'prices' => [
            'channels' => ['monthly' => '$19'],
            'socials' => ['monthly' => '$19', 'yearly_per_month' => '$15.83', 'yearly' => '$190'],
            'workspaces' => ['monthly' => '$99', 'yearly_per_month' => '$82.50', 'yearly' => '$990'],
        ],
    ],

    'plans' => [
        'description' => 'Upgrade atau downgrade kapan saja.',
        'monthly' => 'Bulanan',
        'yearly' => 'Tahunan',
        'save_two_months' => 'Gratis 2 bulan',
        'per_month' => '/bulan',
        'per_year' => '/tahun',
        'workspaces_one' => 'Satu workspace',
        'workspaces_unlimited' => 'Workspace tanpa batas',
        'workspaces_tooltip' => 'Workspace adalah satu brand atau klien yang terpisah dari yang lain, dengan akun media sosial, tanda tangan, label, analitik, izin anggota, dan koneksi MCP-nya sendiri.',
        'current' => 'Paket saat ini',
        'switch_to_yearly' => 'Beralih ke tahunan',
        'switch_to_monthly' => 'Beralih ke bulanan',
        'select' => 'Pilih :plan',
        'upgrade' => 'Upgrade ke :plan',
        'downgrade' => 'Downgrade ke :plan',
        'billed_yearly_total' => 'Ditagih tahunan · :price (gratis 2 bulan)',
        'channels_tagline' => 'Bayar hanya untuk akun yang kamu hubungkan.',
        'socials_tagline' => 'Paling cocok untuk kreator dan brand kecil.',
        'workspaces_tagline' => 'Paling cocok untuk agensi dan bisnis yang lebih besar.',
        'everything_included' => 'Semua sudah termasuk',
        'features' => [
            'networks_all' => 'Termasuk semua media sosial',
            'networks_all_tooltip' => 'Posting ke semuanya dari satu tempat.',
            'channels_included' => ':count akun media sosial termasuk',
            'channels_included_tooltip' => 'Butuh lebih? Setiap akun tambahan masuk ke harga bulananmu, dan kamu melihat harga barunya sebelum mengonfirmasi.',
            'channels_capped' => 'Hingga :count akun media sosial',
            'channels_capped_tooltip' => 'Paketmu mencakup hingga :count akun. Untuk menghubungkan lebih banyak, kamu pindah ke paket yang dihitung per akun.',
            'calendar' => 'Kalender konten',
            'ideas' => 'Perencanaan konten',
            'ideas_tooltip' => 'Catat idemu, simpan rapi di satu tempat, dan ubah yang terbaik jadi konten kapan pun kamu mau.',
            'calendar_tooltip' => 'Lihat semua postingan yang terjadwal dan sudah terbit di satu tempat, per bulan atau per minggu.',
            'ai' => 'Asisten menulis AI',
            'ai_tooltip' => 'Tulis, tulis ulang, dan sesuaikan gaya bahasa postinganmu dengan AI, dalam bahasamu sendiri.',
            'mcp' => 'Jalankan TryPost dari Claude atau ChatGPT',
            'mcp_tooltip' => 'Hubungkan Claude, ChatGPT, atau AI lain. Minta AI membuat dan menjadwalkan postingan, mengisi antreanmu, merapikan ide, dan menunjukkan pertumbuhan akunmu.',
            'repurpose' => 'Posting ulang video otomatis',
            'repurpose_tooltip' => 'Baru posting video di Instagram? TryPost otomatis memposting ulang video itu ke TikTok, YouTube, Facebook, dan platform media sosialmu yang lain.',
            'analytics' => 'Analitik lanjutan',
            'analytics_tooltip' => 'Lihat semua platform kamu sekaligus, seperti total pengikut, atau filter per platform dan per postingan. Tayangan, jangkauan, suka, komentar, dan lainnya, supaya kamu tahu apa yang berhasil.',
            'team' => 'Anggota tim tanpa batas',
            'team_tooltip' => 'Undang orang sebanyak yang kamu mau ke timmu tanpa biaya tambahan. Atur apa yang bisa dilakukan setiap orang dan setujui postingan sebelum diterbitkan.',
        ],
    ],

    'current_plan' => [
        'statuses' => [
            'active' => 'Aktif',
            'trial' => 'Uji coba gratis',
            'cancelling' => 'Dibatalkan',
            'past_due' => 'Terlambat',
        ],
        'change' => 'Ganti paket',
        'subscribe' => 'Berlangganan',
        'trial_until' => 'Uji coba sampai :date',
        'cancelled' => 'Dibatalkan, berakhir pada :date',
        'discount_until' => 'Diskon :discount sampai :date',
        'discount_forever' => 'Diskon :discount untuk setiap pembayaran',
        'discount_once' => 'Diskon :discount untuk pembayaran berikutnya',
    ],

    'subscription' => [
        'title' => 'Metode pembayaran',
        'default' => 'Utama',
        'description' => 'Perbarui kartu atau detail tagihanmu di Stripe.',
        'no_payment_method' => 'Belum ada metode pembayaran tersimpan.',
        'expires_on' => 'Berlaku sampai :date',
        'manage_stripe' => 'Kelola di Stripe',
    ],

    'tabs' => [
        'plan' => 'Paket',
        'payments' => 'Pembayaran',
        'balance' => 'Saldo',
    ],

    'payments' => [
        'columns' => [
            'date' => 'Tanggal',
            'type' => 'Jenis',
            'amount' => 'Jumlah',
            'status' => 'Status',
        ],
        'kinds' => [
            'subscription' => 'Langganan',
            'wallet' => 'Isi ulang saldo',
        ],
        'empty_title' => 'Belum ada pembayaran',
        'empty_description' => 'Pembayaranmu akan muncul di sini setelah yang pertama.',
        'paid' => 'Lunas',
        'view' => 'Lihat faktur',
        'invoice_unavailable' => 'Tidak dapat membuka faktur ini. Coba lagi.',
    ],

    'flash' => [
        'plan_changed' => 'Kamu sekarang memakai paket :plan.',
        'cannot_manage' => 'Hanya pemilik akun yang bisa mengelola tagihan.',
        'too_many_workspaces' => 'Kamu punya :count workspace. Paket ini mencakup :limit — hapus kelebihannya sebelum beralih.',
        'subscription_required' => 'Kamu perlu langganan aktif untuk memakai fitur AI.',
    ],

    'processing' => [
        'page_title' => 'Memproses...',
        'title' => 'Memproses langgananmu',
        'description' => 'Tunggu sebentar, kami sedang menyiapkan akunmu. Ini hanya butuh beberapa saat.',
    ],
    'wallet' => [
        'subscription_required' => 'Kamu belum punya paket. Untuk menambah saldo, berlangganan dulu.',
        'subscribe' => 'Berlangganan',
        'checkout_item' => 'Saldo TryPost: US$ :amount',
        'balance' => [
            'title' => 'Saldo saat ini',
            'description' => 'Membayar postingan dan Insight kamu di X.',
        ],
        'add_funds' => [
            'button' => 'Tambah saldo',
            'description' => 'Pilih jumlah dari :min sampai :max.',
            'custom' => 'Jumlah lain',
            'submit' => 'Tambah :amount',
            'rate_unavailable' => 'Harga dalam mata uang Anda tidak bisa dimuat. Coba lagi.',
        ],
        'validation' => [
            'amount' => 'Pilih jumlah dari :min sampai :max.',
            'threshold_required' => 'Masukkan saldo untuk isi ulang.',
            'threshold' => 'Masukkan saldo dari :min sampai :max.',
            'monthly_limit' => 'Masukkan batas bulanan hingga :max.',
            'monthly_limit_below_amount' => 'Batas bulanan minimal harus sama dengan jumlah yang kamu tambahkan.',
        ],
        'auto_top_up' => [
            'needs_card' => 'Kamu belum menyimpan kartu. Untuk menyalakan isi ulang otomatis, tambahkan saldo sekali dengan kartumu.',
            'title' => 'Isi ulang otomatis',
            'description' => 'Kami menagih kartumu saat saldo hampir habis, agar postingan kamu di X tetap terbit.',
            'enabled' => 'Isi ulang otomatis',
            'threshold' => 'Saat saldo di bawah',
            'amount' => 'Tambah',
            'monthly_limit' => 'Batas bulanan',
            'monthly_limit_help' => 'Kosongkan jika tanpa batas.',
            'save' => 'Simpan',
            'off' => 'Isi ulang otomatis nonaktif.',
            'rule' => 'Saat saldomu di bawah :threshold, kami menambah :amount dari kartumu.',
            'rule_limit' => 'Hingga :limit per bulan.',
            'failed' => 'Isi ulang otomatis terakhirmu tidak berhasil, jadi kami mematikannya. Periksa kartumu atau tambah saldo dengan kartu lain, lalu simpan untuk menyalakannya lagi.',
        ],
    ],
    'channels' => [
        'dialog' => [
            'add_title' => 'Tambahkan kanal ke paketmu',
            'move_title' => 'Pindah ke paket yang dihitung per kanal',
            'add_description' => 'Paketmu mencakup :included kanal. Dengan ini kamu punya :count, seharga :monthly per bulan.',
            'move_description' => 'Paketmu mencakup hingga :included kanal. Untuk menghubungkan lebih banyak, kamu pindah ke paket yang dihitung per kanal: :count kanal seharga :monthly per bulan.',
            'due_now' => 'Kamu membayar :amount hari ini untuk sisa periode ini.',
            'load_failed' => 'Harga baru tidak bisa dimuat. Coba lagi.',
            'retry' => 'Coba lagi',
            'add_confirm' => 'Tambah dan bayar',
            'move_confirm' => 'Ganti paket',
        ],
        'errors' => [
            'charge_refused' => 'Kartumu ditolak, jadi kanal tidak terhubung. Perbarui kartu di Penagihan lalu coba lagi.',
            'owner_must_add' => 'Paketmu tidak punya ruang untuk kanal lain. Untuk menghubungkan lebih banyak, :owner yang harus menghubungkannya.',
            'past_due' => 'Pembayaran terakhirmu gagal, jadi kamu belum bisa menambah kanal. Perbarui kartu di Penagihan lalu coba lagi.',
            'subscribe' => 'Untuk menghubungkan kanal, berlangganan paket dulu.',
        ],
    ],
];
