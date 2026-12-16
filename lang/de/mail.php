<?php

declare(strict_types=1);

return [

    'layout' => [
        'tagline' => 'Gesendet vom :brand-Team',
        'manage_notifications' => 'Benachrichtigungen verwalten',
        'signoff' => 'Viele Grüße,',
        'team' => 'Das TryPost-Team',
    ],

    'account_disconnected' => [
        'subject' => 'Dein :platform-Konto in :workspace muss neu verbunden werden',
        'title' => 'Dein :platform-Konto muss neu verbunden werden',
        'preview' => 'Verbinde dein :platform-Konto in :workspace neu, um weiter Beiträge zu planen.',
        'heading' => 'Konto getrennt',
        'intro' => 'Das folgende Konto wurde vom Workspace :workspace getrennt.',
        'reasons_title' => 'Mögliche Gründe:',
        'reason_expired' => 'Dein Zugriffstoken ist abgelaufen',
        'reason_revoked' => 'Du hast den Zugriff von TryPost widerrufen',
        'reason_error' => 'Es gab einen Authentifizierungsfehler',
        'reconnect_cta' => 'Verbinde dein Konto neu, um weiter zu planen und zu veröffentlichen.',
        'button' => 'Konto neu verbinden',
    ],

    'email_verification' => [
        'subject' => 'Bestätige deine E-Mail-Adresse',
        'preview' => 'Bitte bestätige deine E-Mail-Adresse.',
        'greeting' => 'Hallo :name,',
        'body' => 'Bestätige deine E-Mail-Adresse über den Button unten:',
        'button' => 'E-Mail bestätigen',
        'ignore' => 'Wenn du kein Konto erstellt hast, kannst du diese E-Mail ignorieren.',
    ],

    'inbox_activity' => [
        'subject' => '{1} :count Person hat deinen :network-Beitrag kommentiert|[0,*] :count Personen haben deinen :network-Beitrag kommentiert',
        'title' => 'Neue Kommentare zu deinem Beitrag',
        'heading' => '{1} :count Person hat deinen Beitrag kommentiert|[0,*] :count Personen haben deinen Beitrag kommentiert',
        'subtitle' => 'Antworte, solange es frisch ist, damit das Gespräch weitergeht.',
        'published_at' => 'Veröffentlicht am :time (:timezone)',
        'post_without_text' => 'Beitrag ohne Text',
        'button' => 'Kommentare ansehen',
        'review_subject_rated' => 'Neue Bewertung :stars für :channel',
        'review_subject' => 'Neue Bewertung für :channel',
        'review_title' => 'Neue Bewertung',
        'review_heading_rated' => 'Neue Bewertung :stars',
        'review_heading' => 'Neue Bewertung',
        'review_subtitle' => 'Bedanke dich oder antworte, solange die Bewertung frisch ist.',
        'reviewed_at' => 'Bewertet am :time (:timezone)',
        'review_without_text' => 'Sterne ohne geschriebene Bewertung',
        'review_button' => 'Bewertung ansehen',
    ],

    'password_reset' => [
        'subject' => 'Setze dein Passwort zurück',
        'preview' => 'Setze dein Passwort zurück.',
        'greeting' => 'Hallo :name,',
        'body' => 'Wir haben eine Anfrage zum Zurücksetzen deines Passworts erhalten. Klicke auf den Button, um ein neues zu erstellen:',
        'button' => 'Passwort zurücksetzen',
        'expiry' => 'Dieser Link läuft in 60 Minuten ab. Wenn du die Anfrage nicht gestellt hast, kannst du diese E-Mail ignorieren.',
    ],

    'post_at_risk' => [
        'subject' => '{1} :count Beitrag in :workspace ist gefährdet|[0,*] :count Beiträge in :workspace sind gefährdet',
        'title' => 'Beiträge könnten fehlschlagen',
        'heading' => 'Beiträge könnten fehlschlagen',
        'intro' => 'Die folgenden Konten im Workspace :workspace müssen neu verbunden werden, damit diese geplanten Beiträge veröffentlicht werden können:',
        'posts_label' => '{1} :count Beitrag geplant: :times (:timezone)|[0,*] :count Beiträge geplant: :times (:timezone)',
        'reconnect_cta' => 'Verbinde diese Konten jetzt neu, damit deine geplanten Beiträge nicht ausfallen.',
        'button' => 'Konten neu verbinden',
    ],

    'post_note_added' => [
        'subject' => ':author hat eine Notiz zu einem Beitrag hinzugefügt',
        'title' => 'Neue Notiz von :author',
        'heading' => 'Neue Notiz zu einem Beitrag',
        'body' => ':author hat im Workspace :workspace eine Notiz zu einem Beitrag hinzugefügt.',
        'post_title' => 'Beitrag',
        'post_without_text' => 'Dieser Beitrag hat noch keinen Text.',
        'button' => 'Notiz ansehen',
        'mention_everyone' => 'alle',
        'mention_unknown' => 'unbekannt',
    ],
    'post_note_mentioned' => [
        'subject' => ':author hat dich in einer Notiz erwähnt',
        'title' => ':author hat dich erwähnt',
        'heading' => 'Du wurdest in einer Notiz erwähnt',
        'body' => ':author hat dich in einer Notiz zu einem Beitrag im Workspace :workspace erwähnt.',
        'post_title' => 'Beitrag',
        'post_without_text' => 'Dieser Beitrag hat noch keinen Text.',
        'button' => 'Notiz ansehen',
        'mention_everyone' => 'alle',
        'mention_unknown' => 'unbekannt',
    ],
    'post_approval_requested' => [
        'subject' => ':name bittet dich um Freigabe eines Beitrags',
        'title' => 'Ein Beitrag braucht deine Freigabe',
        'preview' => ':name bittet in :workspace um Freigabe.',
        'heading' => 'Ein Beitrag braucht deine Freigabe',
        'body' => ':name (:email) bittet im Workspace :workspace um Freigabe.',
        'channel' => 'Kanal',
        'requested_time' => 'Gewünschter Zeitpunkt',
        'next_queue_slot' => 'Nächster Platz in der Warteschlange',
        'as_soon_as_approved' => 'Sobald er freigegeben ist',
        'post_without_text' => 'Dieser Beitrag hat noch keinen Text.',
        'button' => 'Beiträge zur Freigabe ansehen',
    ],

    'post_approved' => [
        'subject' => ':name hat deinen Beitrag freigegeben',
        'title' => 'Dein Beitrag wurde freigegeben',
        'preview' => ':name hat deinen Beitrag in :workspace freigegeben.',
        'heading' => 'Dein Beitrag wurde freigegeben',
        'body' => ':name hat deinen Beitrag im Workspace :workspace freigegeben.',
        'channel' => 'Kanal',
        'goes_out' => 'Wird veröffentlicht',
        'channel_time' => ':channel: :time',
        'publishing_now' => 'Wird jetzt veröffentlicht',
        'button' => 'In der Warteschlange ansehen',
    ],

    'post_rejected' => [
        'subject' => ':name hat deinen Beitrag nicht freigegeben',
        'title' => 'Dein Beitrag wurde nicht freigegeben',
        'preview' => ':name hat deinen Beitrag zurück in die Entwürfe verschoben.',
        'heading' => 'Dein Beitrag wurde nicht freigegeben',
        'body' => ':name hat deinen Beitrag im Workspace :workspace zurück in die Entwürfe verschoben.',
        'channel' => 'Kanal',
        'button' => 'In den Entwürfen ansehen',
    ],

    'post_preview' => [
        'no_text' => 'Beitrag ohne Text',
        'error' => 'Was passiert ist',
    ],

    'post_publish_failed' => [
        'subject' => 'Dein Beitrag in :workspace konnte nicht veröffentlicht werden',
        'title' => 'Dein Beitrag konnte nicht veröffentlicht werden',
        'preview' => 'Dein Beitrag konnte nicht veröffentlicht werden',
        'heading' => 'Dein Beitrag konnte nicht veröffentlicht werden',
        'body' => 'Dein Beitrag in :workspace konnte nicht veröffentlicht werden.',
        'button' => 'Beitrag ansehen',
    ],

    'post_published' => [
        'subject' => 'Dein Beitrag in :workspace wurde veröffentlicht',
        'title' => 'Dein Beitrag wurde veröffentlicht',
        'preview' => 'Dein Beitrag wurde erfolgreich veröffentlicht.',
        'heading' => 'Dein Beitrag wurde veröffentlicht',
        'body' => 'Dein Beitrag im Workspace :workspace wurde erfolgreich veröffentlicht.',
        'button' => 'Im Netzwerk ansehen',
        'open_in_app' => 'In TryPost öffnen',
    ],

    'webhook_paused' => [
        'subject' => 'Webhook pausiert: :endpoint',
        'title' => 'Webhook nach wiederholten Fehlern pausiert',
        'preview' => 'Wir haben einen Webhook nach 5 aufeinanderfolgenden Zustellfehlern pausiert.',
        'heading' => 'Webhook nach wiederholten Fehlern pausiert',
        'body' => 'Wir haben einen Webhook nach 5 aufeinanderfolgenden Zustellfehlern pausiert.',
        'next_steps' => 'Prüfe den Endpoint und aktiviere ihn wieder auf der Webhook-Detailseite.',
        'button' => 'Webhook anzeigen',
    ],

    'workspace_connections_disconnected' => [
        'subject' => '{1} :count Konto muss in :workspace erneut verbunden werden|[0,*] :count Konten müssen in :workspace erneut verbunden werden',
        'title' => 'Konten müssen erneut verbunden werden',
        'heading' => 'Konten müssen erneut verbunden werden',
        'intro' => 'Die folgenden Social-Media-Konten in deinem Workspace <strong>:workspace</strong> wurden getrennt und müssen erneut verbunden werden:',
        'reasons_title' => 'Das kann folgende Gründe haben:',
        'reason_expired' => 'Zugriffstokens sind abgelaufen',
        'reason_revoked' => 'Du hast den Zugriff von TryPost auf der Plattform widerrufen',
        'reason_changed' => 'Die Plattform hat ihre Authentifizierungsanforderungen geändert',
        'reconnect_cta' => 'Bitte verbinde diese Konten erneut, um weiterhin Beiträge zu planen und zu veröffentlichen.',
        'button' => 'Konten erneut verbinden',
    ],

    'workspace_invite' => [
        'subject' => 'Du wurdest zu :workspace eingeladen',
        'title' => 'Du wurdest zu :workspace eingeladen',
        'preview' => 'Du wurdest zu :workspace eingeladen',
        'heading' => 'Du wurdest eingeladen!',
        'intro' => 'Du wurdest eingeladen, im Workspace <strong>:workspace</strong> mitzuarbeiten.',
        'role' => 'Du wurdest als <strong>:role</strong> eingeladen.',
        'roles' => ['admin' => 'Admin', 'member' => 'Mitglied', 'needs_approval' => 'Mitglied (Beiträge brauchen Freigabe)'],
        'button' => 'Einladung annehmen',
        'expiry' => 'Diese Einladung läuft in 7 Tagen ab.',
    ],

    'wallet_topped_up' => [
        'subject' => 'Wir haben :amount zu deinem Guthaben hinzugefügt',
        'title' => 'Guthaben aufgeladen',
        'heading' => 'Guthaben aufgeladen',
        'intro' => 'Wir haben :amount zu deinem Guthaben hinzugefügt. Dein Guthaben beträgt jetzt :balance.',
        'usage' => 'Deine Beiträge und Insights auf X werden von diesem Guthaben bezahlt. Jede Abbuchung steht in deinem Guthabenverlauf.',
        'button' => 'Guthaben ansehen',
    ],

    'wallet_auto_topped_up' => [
        'subject' => 'Wir haben :amount automatisch aufgeladen',
        'title' => 'Guthaben automatisch aufgeladen',
        'heading' => 'Guthaben automatisch aufgeladen',
        'intro' => 'Dein Guthaben war niedrig, deshalb haben wir deine Karte :card belastet und :amount aufgeladen. Dein Guthaben beträgt jetzt :balance.',
        'month_total_with_limit' => 'Automatische Aufladungen diesen Monat: :total von :limit.',
        'month_total' => 'Automatische Aufladungen diesen Monat: :total.',
        'manage' => 'Du kannst die automatische Aufladung jederzeit ändern oder ausschalten.',
        'button' => 'Aufladung ändern',
    ],

    'wallet_auto_top_up_failed' => [
        'subject' => 'Automatische Aufladung fehlgeschlagen: Guthaben aufladen',
        'title' => 'Automatische Aufladung fehlgeschlagen',
        'heading' => 'Automatische Aufladung fehlgeschlagen',
        'intro' => 'Wir konnten deine Karte nicht belasten, um dein Guthaben aufzuladen. Die automatische Aufladung ist jetzt aus.',
        'balance' => 'Dein Guthaben beträgt :balance. Ist es aufgebraucht, stoppen deine Beiträge und Insights auf X.',
        'cta' => 'Lade Guthaben auf, damit sie weiterlaufen, und schalte die automatische Aufladung dann wieder ein.',
        'button' => 'Guthaben aufladen',
    ],

    'wallet_auto_top_up_limit_reached' => [
        'subject' => 'Automatische Aufladung pausiert: Monatslimit erreicht',
        'title' => 'Monatslimit für automatische Aufladung erreicht',
        'heading' => 'Monatslimit für automatische Aufladung erreicht',
        'intro' => 'Deine automatischen Aufladungen ergeben diesen Monat :total von deinem Limit von :limit, die nächste Aufladung über :amount würde es überschreiten. Wir belasten deine Karte erst nächsten Monat wieder.',
        'balance' => 'Dein Guthaben beträgt :balance. Ist es aufgebraucht, stoppen deine Beiträge und Insights auf X.',
        'cta' => 'Lade jetzt Guthaben auf oder erhöhe das Monatslimit in den Abrechnungseinstellungen.',
        'button' => 'Guthaben aufladen',
    ],

    'wallet_low_balance' => [
        'subject' => 'Dein Guthaben ist niedrig: :balance',
        'title' => 'Niedriges Guthaben',
        'heading' => 'Niedriges Guthaben',
        'intro' => 'Dein Guthaben beträgt :balance. Deine Beiträge und Insights auf X werden davon bezahlt.',
        'cta' => 'Lade Guthaben auf, bevor es aufgebraucht ist, damit deine Beiträge und Insights auf X weiterlaufen.',
        'button' => 'Guthaben aufladen',
    ],

    'wallet_posts_at_risk' => [
        'subject' => '{1} :count geplanter X-Beitrag wird möglicherweise nicht veröffentlicht|[0,*] :count geplante X-Beiträge werden möglicherweise nicht veröffentlicht',
        'title' => 'Geplante X-Beiträge könnten ausfallen',
        'heading' => 'Geplante X-Beiträge könnten ausfallen',
        'intro' => 'Die X-Beiträge, die du für die nächsten 24 Stunden geplant hast, kosten :cost. Dein Guthaben beträgt :balance.',
        'posts_label' => '{1} :count Beitrag geplant: :times (:timezone)|[0,*] :count Beiträge geplant: :times (:timezone)',
        'cta' => 'Lade Guthaben auf, damit sie pünktlich erscheinen.',
        'button' => 'Guthaben aufladen',
    ],

    'wallet_posts_blocked' => [
        'subject' => '{1} :count X-Beitrag wurde nicht veröffentlicht: zu wenig Guthaben|[0,*] :count X-Beiträge wurden nicht veröffentlicht: zu wenig Guthaben',
        'title' => 'X-Beiträge nicht veröffentlicht',
        'heading' => 'X-Beiträge nicht veröffentlicht',
        'intro' => '{1} Dein Guthaben beträgt :balance, die Veröffentlichung dieses X-Beitrags kostet :cost. Er wurde nicht veröffentlicht.|[0,*] Dein Guthaben beträgt :balance, die Veröffentlichung dieser X-Beiträge kostet :cost. Sie wurden nicht veröffentlicht.',
        'cta' => 'Lade Guthaben auf, öffne dann jeden Beitrag und wähle Erneut versuchen.',
        'button' => 'Guthaben aufladen',
    ],

];
