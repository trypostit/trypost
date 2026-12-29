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

    'failed' => 'Bu kimlik bilgileri kayıtlarımızla eşleşmiyor.',
    'password' => 'Girilen parola yanlış.',
    'throttle' => 'Çok fazla giriş denemesi. Lütfen :seconds saniye sonra tekrar deneyin.',
    'blocked' => 'Bu hesap askıya alındı. Bunun bir hata olduğunu düşünüyorsan destekle iletişime geç.',
    'blocked_title' => 'Hesabın askıya alındı',
    'blocked_help' => 'Bunun bir hata olduğunu düşünüyorsan destekle iletişime geç.',
    'blocked_contact' => 'Destekle iletişime geç',

    'flash' => [
        'welcome' => 'TryPost\'a hoş geldiniz!',
        'welcome_trial' => 'TryPost\'a hoş geldiniz! Deneme süreniz başladı.',
    ],

    'legal' => 'Devam ederek <a href=":terms_url" target="_blank">Hizmet Şartları</a> ve <a href=":privacy_url" target="_blank">Gizlilik Politikası</a>\'nı kabul etmiş olursunuz.',

    'reviews' => [
        'eyebrow' => 'G2\'de 5/5',
        'heading' => 'Her gün paylaşanların favorisi',
        'paulo_dantas' => [
            'role' => 'Kurucu, chatadv.com.br',
            'quote' => 'İçeriği tüm sosyal ağlar için oluşturmanın, düzenlemenin ve dağıtmanın basitliği. MCP ile içerik üretmek ve oradan planlamak için Claude ya da ChatGPT gibi istediğimiz yapay zekâyı kullanabiliyoruz.',
        ],
        'diego' => [
            'role' => 'CEO, Globalfy.com',
            'quote' => 'TryPost\'un ne kadar kolay olduğunu seviyorum. Gönderiyi doğrudan Claude içinde hazırlayıp MCP ile yayımlıyor ve ileri bir tarihe planlıyorum. Kurulumu beş dakika sürdü.',
        ],
        'luiz' => [
            'role' => 'İçerik üreticisi',
            'quote' => 'Yapay zekâ araçlarımı ve ajanlarımı bağlamanın ve gönderilerimi 9 sosyal medya platformunda birkaç dakikada planlamanın ne kadar kolay olduğunu çok seviyorum.',
        ],
        'pedro' => [
            'role' => 'Kurucu, templated.io',
            'quote' => 'Kullanması ve entegre etmesi gerçekten kolay. MCP sayesinde arayüze yalnızca sosyal medya hesaplarını bağlamak için giriyorum.',
        ],
        'paulo_castellano' => [
            'role' => 'Kurucu, changelogfy.com',
            'quote' => 'MCP entegrasyonunu çok seviyorum; tüm sosyal medya hesaplarımı Claude ya da ChatGPT üzerinden yönetmemi sağlıyor.',
        ],
    ],

    'or_continue_with' => 'Veya şununla devam et',
    'or_continue_with_email' => 'Veya e-posta ile devam et',
    'google_login' => 'Google ile giriş yap',
    'google_signup' => 'Google ile kayıt ol',
    'github_login' => 'GitHub ile giriş yap',
    'github_signup' => 'GitHub ile kayıt ol',
    'oidc_login' => ':provider ile giriş yap',
    'oidc_signup' => ':provider ile kayıt ol',
    'oidc_group_denied' => 'Hesabınız bu uygulamayı kullanabilecek bir grupta değil.',
    'oidc_email_missing' => 'Kimlik sağlayıcınız bir e-posta adresi döndürmedi.',
    'oidc_email_unverified' => 'E-posta adresiniz kimlik sağlayıcınızda doğrulanmamış.',
    'oidc_failed' => 'Çoklu oturum açma başarısız oldu. Lütfen tekrar deneyin.',
    'github_email_unavailable' => 'GitHub\'dan e-postanız alınamadı. GitHub e-postanızı herkese açık yapın veya e-posta iznini verin, ardından tekrar deneyin.',

    'login' => [
        'title' => 'TryPost\'a giriş yapın',
        'page_title' => 'Giriş yap',
        'email' => 'E-posta adresi',
        'password' => 'Parola',
        'show_password' => 'Parolayı göster',
        'hide_password' => 'Parolayı gizle',
        'forgot_password' => 'Parolanızı mı unuttunuz?',
        'remember_me' => 'Beni hatırla',
        'submit' => 'Giriş yap',
        'no_account' => 'Hesabınız yok mu?',
        'sign_up' => 'Kayıt ol',
    ],

    'register' => [
        'title' => 'TryPost hesabı oluşturun',
        'page_title' => 'Kayıt ol',
        'name' => 'Ad',
        'name_placeholder' => 'Ad soyad',
        'email' => 'E-posta adresi',
        'password' => 'Parola',
        'show_password' => 'Parolayı göster',
        'hide_password' => 'Parolayı gizle',
        'submit' => 'Hesap oluştur',
        'has_account' => 'Zaten bir hesabınız var mı?',
        'log_in' => 'Giriş yap',
        'password_requirements' => [
            'min' => 'En az :count karakter',
            'mixed_case' => 'Büyük ve küçük harfler',
            'number' => 'En az 1 rakam',
            'symbol' => 'En az 1 sembol',
        ],
    ],

    'forgot_password' => [
        'title' => 'Parolamı unuttum',
        'description' => 'Parola sıfırlama bağlantısı almak için e-postanızı girin',
        'page_title' => 'Parolamı unuttum',
        'email' => 'E-posta adresi',
        'submit' => 'Parola sıfırlama bağlantısını e-postayla gönder',
        'return_to' => 'Ya da şuraya dönün:',
        'log_in' => 'giriş yap',
    ],

    'reset_password' => [
        'title' => 'Parolayı sıfırla',
        'description' => 'Lütfen yeni parolanızı aşağıya girin',
        'page_title' => 'Parolayı sıfırla',
        'email' => 'E-posta',
        'password' => 'Parola',
        'confirm_password' => 'Parolayı Onayla',
        'confirm_placeholder' => 'Parolayı onayla',
        'submit' => 'Parolayı sıfırla',
    ],

    'verify_email' => [
        'title' => 'E-postayı doğrula',
        'description' => 'Lütfen size e-postayla gönderdiğimiz bağlantıya tıklayarak e-posta adresinizi doğrulayın.',
        'page_title' => 'E-posta doğrulama',
        'link_sent' => 'Kayıt sırasında verdiğiniz e-posta adresine yeni bir doğrulama bağlantısı gönderildi.',
        'resend' => 'Doğrulama e-postasını yeniden gönder',
        'log_out' => 'Çıkış yap',
    ],

    'accept_invite' => [
        'page_title' => 'Daveti Kabul Et',
        'title' => 'Davet edildiniz!',
        'description' => ':workspace çalışma alanına katılmaya davet edildiniz.',
        'workspace' => 'Çalışma alanı',
        'your_role' => 'Rolünüz',
        'email' => 'E-posta',
        'accept' => 'Daveti Kabul Et',
        'decline' => 'Daveti Reddet',
        'login_prompt' => 'Bu daveti kabul etmek için giriş yapın veya bir hesap oluşturun.',
        'log_in' => 'Giriş yap',
        'create_account' => 'Hesap Oluştur',
        'expired_title' => 'Bu davet artık geçerli değil',
        'expired_description' => 'Bu davetin çalışma alanı silindi. Hâlâ erişime ihtiyacınız varsa hesap sahibinden yeni bir davet isteyin.',
        'expired_action' => 'Ana sayfaya git',
    ],

];
