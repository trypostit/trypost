<?php

declare(strict_types=1);

return [

    'layout' => [
        'tagline' => ':brand ekibi tarafından gönderildi',
        'manage_notifications' => 'Bildirimleri yönet',
        'signoff' => 'Saygılarımızla,',
        'team' => 'TryPost Ekibi',
    ],

    'account_disconnected' => [
        'subject' => ':workspace çalışma alanındaki :platform hesabının yeniden bağlanması gerekiyor',
        'title' => ':platform hesabının yeniden bağlanması gerekiyor',
        'preview' => 'Gönderi planlamaya devam etmek için :workspace çalışma alanındaki :platform hesabını yeniden bağla.',
        'heading' => 'Hesap bağlantısı kesildi',
        'intro' => 'Aşağıdaki hesabın :workspace çalışma alanıyla bağlantısı kesildi.',
        'reasons_title' => 'Bunun nedeni şunlar olabilir:',
        'reason_expired' => 'Erişim jetonunun süresi doldu',
        'reason_revoked' => 'TryPost erişimini iptal ettin',
        'reason_error' => 'Bir kimlik doğrulama hatası oluştu',
        'reconnect_cta' => 'Planlamaya ve paylaşmaya devam etmek için hesabını yeniden bağla.',
        'button' => 'Hesabı yeniden bağla',
    ],

    'email_verification' => [
        'subject' => 'E-posta adresini doğrula',
        'preview' => 'Lütfen e-posta adresini doğrula.',
        'greeting' => 'Merhaba :name,',
        'body' => 'Aşağıdaki düğmeye tıklayarak e-posta adresini onayla:',
        'button' => 'E-postayı doğrula',
        'ignore' => 'Bir hesap oluşturmadıysan bu e-postayı yok sayabilirsin.',
    ],

    'inbox_activity' => [
        'subject' => '{1} :count kişi :network gönderine yorum yaptı|[0,*] :count kişi :network gönderine yorum yaptı',
        'title' => 'Gönderine yeni yorumlar var',
        'heading' => '{1} :count kişi gönderine yorum yaptı|[0,*] :count kişi gönderine yorum yaptı',
        'subtitle' => 'Sohbet sürsün diye konu tazeyken yanıtla.',
        'published_at' => 'Paylaşıldı: :time (:timezone)',
        'post_without_text' => 'Metinsiz gönderi',
        'button' => 'Yorumları gör',
        'review_subject_rated' => ':channel için yeni :stars değerlendirme',
        'review_subject' => ':channel için yeni değerlendirme',
        'review_title' => 'Yeni değerlendirme',
        'review_heading_rated' => 'Yeni değerlendirme :stars',
        'review_heading' => 'Yeni değerlendirme',
        'review_subtitle' => 'Değerlendirme yeniyken teşekkür et ya da yanıtla.',
        'reviewed_at' => 'Değerlendirildi: :time (:timezone)',
        'review_without_text' => 'Yazısız puan',
        'review_button' => 'Değerlendirmeyi gör',
    ],

    'password_reset' => [
        'subject' => 'Parolanı sıfırla',
        'preview' => 'Parolanı sıfırla.',
        'greeting' => 'Merhaba :name,',
        'body' => 'Parola sıfırlama isteği aldık. Yeni bir parola oluşturmak için aşağıdaki düğmeye tıkla:',
        'button' => 'Parolayı sıfırla',
        'expiry' => 'Bu bağlantı 60 dakika içinde geçersiz olur. İsteği sen göndermediysen bu e-postayı yok sayabilirsin.',
    ],

    'post_at_risk' => [
        'subject' => '{1} :workspace çalışma alanında :count gönderi risk altında|[0,*] :workspace çalışma alanında :count gönderi risk altında',
        'title' => 'Gönderiler paylaşılamayabilir',
        'heading' => 'Gönderiler paylaşılamayabilir',
        'intro' => 'Planlanan bu gönderilerin paylaşılabilmesi için :workspace çalışma alanındaki şu hesapların yeniden bağlanması gerekiyor:',
        'posts_label' => '{1} :count gönderi planlandı: :times (:timezone)|[0,*] :count gönderi planlandı: :times (:timezone)',
        'reconnect_cta' => 'Planladığın gönderileri kaçırmamak için bu hesapları hemen yeniden bağla.',
        'button' => 'Hesapları yeniden bağla',
    ],

    'post_note_added' => [
        'subject' => ':author bir gönderiye not ekledi',
        'title' => ':author kişisinden yeni not',
        'heading' => 'Bir gönderide yeni not',
        'body' => ':author, :workspace çalışma alanındaki bir gönderiye not ekledi.',
        'post_title' => 'Gönderi',
        'post_without_text' => 'Bu gönderinin henüz metni yok.',
        'button' => 'Notu görüntüle',
        'mention_everyone' => 'herkes',
        'mention_unknown' => 'bilinmeyen',
    ],
    'post_note_mentioned' => [
        'subject' => ':author bir notta senden bahsetti',
        'title' => ':author senden bahsetti',
        'heading' => 'Bir notta senden bahsedildi',
        'body' => ':author, :workspace çalışma alanındaki bir gönderinin notunda senden bahsetti.',
        'post_title' => 'Gönderi',
        'post_without_text' => 'Bu gönderinin henüz metni yok.',
        'button' => 'Notu görüntüle',
        'mention_everyone' => 'herkes',
        'mention_unknown' => 'bilinmeyen',
    ],
    'post_approval_requested' => [
        'subject' => ':name bir gönderi için onayınızı istedi',
        'title' => 'Bir gönderi onayınızı bekliyor',
        'preview' => ':name, :workspace içinde onay istedi.',
        'heading' => 'Bir gönderi onayınızı bekliyor',
        'body' => ':name (:email), :workspace çalışma alanında onay istedi.',
        'channel' => 'Kanal',
        'requested_time' => 'İstenen saat',
        'next_queue_slot' => 'Kuyruktaki bir sonraki zaman',
        'as_soon_as_approved' => 'Onaylanır onaylanmaz',
        'post_without_text' => 'Bu gönderide henüz metin yok.',
        'button' => 'Onay bekleyen gönderileri görüntüle',
    ],

    'post_approved' => [
        'subject' => ':name gönderinizi onayladı',
        'title' => 'Gönderiniz onaylandı',
        'preview' => ':name, :workspace içindeki gönderinizi onayladı.',
        'heading' => 'Gönderiniz onaylandı',
        'body' => ':name, :workspace çalışma alanındaki gönderinizi onayladı.',
        'channel' => 'Kanal',
        'goes_out' => 'Yayınlanacağı zaman',
        'channel_time' => ':channel: :time',
        'publishing_now' => 'Şimdi yayınlanıyor',
        'button' => 'Kuyrukta görüntüle',
    ],

    'post_rejected' => [
        'subject' => ':name gönderinizi onaylamadı',
        'title' => 'Gönderiniz onaylanmadı',
        'preview' => ':name gönderinizi taslaklara geri taşıdı.',
        'heading' => 'Gönderiniz onaylanmadı',
        'body' => ':name, :workspace çalışma alanındaki gönderinizi taslaklara geri taşıdı.',
        'channel' => 'Kanal',
        'button' => 'Taslaklarda görüntüle',
    ],

    'post_preview' => [
        'no_text' => 'Metinsiz gönderi',
        'error' => 'Ne oldu',
    ],

    'post_publish_failed' => [
        'subject' => ':workspace çalışma alanında gönderin paylaşılamadı',
        'title' => 'Gönderin paylaşılamadı',
        'preview' => 'Gönderin paylaşılamadı',
        'heading' => 'Gönderin paylaşılamadı',
        'body' => ':workspace içindeki gönderiniz yayınlanamadı.',
        'button' => 'Gönderiyi gör',
    ],

    'post_published' => [
        'subject' => ':workspace çalışma alanında gönderin paylaşıldı',
        'title' => 'Gönderin paylaşıldı',
        'preview' => 'Gönderin başarıyla paylaşıldı.',
        'heading' => 'Gönderin paylaşıldı',
        'body' => ':workspace çalışma alanındaki gönderin başarıyla paylaşıldı.',
        'button' => 'Sosyal ağda görüntüle',
        'open_in_app' => 'TryPost’ta aç',
    ],

    'webhook_paused' => [
        'subject' => 'Webhook duraklatıldı: :endpoint',
        'title' => 'Webhook tekrarlanan hatalardan sonra duraklatıldı',
        'preview' => 'Üst üste 5 teslim hatasından sonra bir webhooku duraklattık.',
        'heading' => 'Webhook tekrarlanan hatalardan sonra duraklatıldı',
        'body' => 'Üst üste 5 teslim hatasından sonra bir webhooku duraklattık.',
        'next_steps' => 'Endpointi gözden geçirin ve webhook ayrıntı sayfasından yeniden etkinleştirin.',
        'button' => 'Webhooku gör',
    ],

    'workspace_connections_disconnected' => [
        'subject' => '{1} :workspace çalışma alanında :count hesabın yeniden bağlanması gerekiyor|[0,*] :workspace çalışma alanında :count hesabın yeniden bağlanması gerekiyor',
        'title' => 'Hesapların Yeniden Bağlanması Gerekiyor',
        'heading' => 'Hesapların Yeniden Bağlanması Gerekiyor',
        'intro' => '<strong>:workspace</strong> çalışma alanınızdaki aşağıdaki sosyal hesapların bağlantısı kesildi ve yeniden bağlanması gerekiyor:',
        'reasons_title' => 'Bu şu nedenlerle olmuş olabilir:',
        'reason_expired' => 'Erişim tokenlarının süresi doldu',
        'reason_revoked' => 'Platformda TryPost erişimini iptal ettiniz',
        'reason_changed' => 'Platform kimlik doğrulama gereksinimlerini değiştirdi',
        'reconnect_cta' => 'Gönderi zamanlamaya ve yayınlamaya devam etmek için lütfen bu hesapları yeniden bağlayın.',
        'button' => 'Hesapları Yeniden Bağla',
    ],

    'workspace_invite' => [
        'subject' => ':workspace hesabına katılmaya davet edildin',
        'title' => ':workspace hesabına katılmaya davet edildin',
        'preview' => ':workspace hesabına katılmaya davet edildin',
        'heading' => 'Davet edildin!',
        'intro' => '<strong>:workspace</strong> çalışma alanında birlikte çalışmaya davet edildin.',
        'role' => '<strong>:role</strong> olarak davet edildin.',
        'roles' => ['admin' => 'Yönetici', 'member' => 'Üye', 'needs_approval' => 'Üye (gönderileri onay gerektirir)'],
        'button' => 'Daveti kabul et',
        'expiry' => 'Bu davet 7 gün içinde sona erer.',
    ],

    'wallet_topped_up' => [
        'subject' => 'Bakiyenize :amount ekledik',
        'title' => 'Bakiye eklendi',
        'heading' => 'Bakiye eklendi',
        'intro' => 'Bakiyenize :amount ekledik. Bakiyeniz şimdi :balance.',
        'usage' => 'X\'teki gönderileriniz ve Insights bu bakiyeden ödenir. Her kesinti bakiye geçmişinde görünür.',
        'button' => 'Bakiyeyi gör',
    ],

    'wallet_auto_topped_up' => [
        'subject' => 'Bakiyenize otomatik olarak :amount ekledik',
        'title' => 'Bakiye otomatik yüklendi',
        'heading' => 'Bakiye otomatik yüklendi',
        'intro' => 'Bakiyeniz azaldığı için :card kartınızdan ödeme alıp :amount ekledik. Bakiyeniz şimdi :balance.',
        'month_total_with_limit' => 'Bu ay otomatik yüklemeler: :total / :limit.',
        'month_total' => 'Bu ay otomatik yüklemeler: :total.',
        'manage' => 'Otomatik yüklemeyi istediğiniz zaman değiştirebilir veya kapatabilirsiniz.',
        'button' => 'Otomatik yüklemeyi değiştir',
    ],

    'wallet_auto_top_up_failed' => [
        'subject' => 'Otomatik yükleme başarısız: bakiye ekleyin',
        'title' => 'Otomatik yükleme başarısız',
        'heading' => 'Otomatik yükleme başarısız',
        'intro' => 'Bakiyenizi yüklemek için kartınızdan ödeme alamadık, bu yüzden otomatik yükleme kapatıldı.',
        'balance' => 'Bakiyeniz :balance. Bittiğinde X\'teki gönderileriniz ve Insights durur.',
        'cta' => 'Çalışmaya devam etmeleri için bakiye ekleyin, sonra otomatik yüklemeyi yeniden açın.',
        'button' => 'Bakiye ekle',
    ],

    'wallet_auto_top_up_limit_reached' => [
        'subject' => 'Otomatik yükleme duraklatıldı: aylık sınıra ulaşıldı',
        'title' => 'Aylık otomatik yükleme sınırına ulaşıldı',
        'heading' => 'Aylık otomatik yükleme sınırına ulaşıldı',
        'intro' => 'Bu ayki otomatik yüklemeler :limit sınırının :total kadarına ulaştı; bir sonraki :amount yükleme sınırı aşardı. Kartınızdan gelecek aya kadar yeniden ödeme almayacağız.',
        'balance' => 'Bakiyeniz :balance. Bittiğinde X\'teki gönderileriniz ve Insights durur.',
        'cta' => 'Şimdi bakiye ekleyin veya faturalandırma ayarlarından aylık sınırı yükseltin.',
        'button' => 'Bakiye ekle',
    ],

    'wallet_low_balance' => [
        'subject' => 'Bakiyeniz düşük: :balance',
        'title' => 'Bakiye düşük',
        'heading' => 'Bakiye düşük',
        'intro' => 'Bakiyeniz :balance. X\'teki gönderileriniz ve Insights bundan ödenir.',
        'cta' => 'X\'teki gönderilerinizin ve Insights\'ın devam etmesi için bakiye bitmeden önce ekleyin.',
        'button' => 'Bakiye ekle',
    ],

    'wallet_posts_at_risk' => [
        'subject' => '{1} :count planlı X gönderisi yayınlanmayabilir|[0,*] :count planlı X gönderisi yayınlanmayabilir',
        'title' => 'Planlı X gönderileri yayınlanmayabilir',
        'heading' => 'Planlı X gönderileri yayınlanmayabilir',
        'intro' => 'Önümüzdeki 24 saat için planladığınız X gönderilerini yayınlamak :cost tutarında ve bakiyeniz :balance.',
        'posts_label' => '{1} :count gönderi planlı: :times (:timezone)|[0,*] :count gönderi planlı: :times (:timezone)',
        'cta' => 'Zamanında yayınlanmaları için bakiye ekleyin.',
        'button' => 'Bakiye ekle',
    ],

    'wallet_posts_blocked' => [
        'subject' => '{1} :count X gönderisi yayınlanmadı: bakiye yetersiz|[0,*] :count X gönderisi yayınlanmadı: bakiye yetersiz',
        'title' => 'X gönderileri yayınlanmadı',
        'heading' => 'X gönderileri yayınlanmadı',
        'intro' => '{1} Bakiyeniz :balance ve bu X gönderisini yayınlamak :cost tutarında; bu yüzden yayınlanmadı.|[0,*] Bakiyeniz :balance ve bu X gönderilerini yayınlamak :cost tutarında; bu yüzden yayınlanmadı.',
        'cta' => 'Bakiye ekleyin, sonra her gönderiyi açıp Yeniden dene\'yi seçin.',
        'button' => 'Bakiye ekle',
    ],

];
