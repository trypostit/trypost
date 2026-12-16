<?php

declare(strict_types=1);

return [

    'layout' => [
        'tagline' => 'Verzonden door het :brand-team',
        'manage_notifications' => 'Meldingen beheren',
        'signoff' => 'Met vriendelijke groet,',
        'team' => 'Het TryPost-team',
    ],

    'account_disconnected' => [
        'subject' => 'Je :platform-account in :workspace moet opnieuw worden verbonden',
        'title' => 'Je :platform-account moet opnieuw worden verbonden',
        'preview' => 'Verbind je :platform-account in :workspace opnieuw om posts te blijven inplannen.',
        'heading' => 'Account losgekoppeld',
        'intro' => 'Het onderstaande account is losgekoppeld van de werkruimte :workspace.',
        'reasons_title' => 'Dit kan zijn gebeurd omdat:',
        'reason_expired' => 'Je toegangstoken is verlopen',
        'reason_revoked' => 'Je hebt de toegang van TryPost ingetrokken',
        'reason_error' => 'Er was een authenticatiefout',
        'reconnect_cta' => 'Verbind je account opnieuw om te blijven inplannen en publiceren.',
        'button' => 'Account opnieuw verbinden',
    ],

    'email_verification' => [
        'subject' => 'Bevestig je e-mailadres',
        'preview' => 'Bevestig je e-mailadres.',
        'greeting' => 'Hallo :name,',
        'body' => 'Bevestig je e-mailadres via de knop hieronder:',
        'button' => 'E-mailadres bevestigen',
        'ignore' => 'Als je geen account hebt aangemaakt, kun je deze e-mail negeren.',
    ],

    'inbox_activity' => [
        'subject' => '{1} :count persoon reageerde op je :network-post|[0,*] :count mensen reageerden op je :network-post',
        'title' => 'Nieuwe reacties op je post',
        'heading' => '{1} :count persoon reageerde op je post|[0,*] :count mensen reageerden op je post',
        'subtitle' => 'Reageer nu het nog vers is, zodat het gesprek doorgaat.',
        'published_at' => 'Gepubliceerd op :time (:timezone)',
        'post_without_text' => 'Post zonder tekst',
        'button' => 'Reacties bekijken',
        'review_subject_rated' => 'Nieuwe review :stars voor :channel',
        'review_subject' => 'Nieuwe review voor :channel',
        'review_title' => 'Nieuwe review',
        'review_heading_rated' => 'Nieuwe review :stars',
        'review_heading' => 'Nieuwe review',
        'review_subtitle' => 'Bedank de reviewer of geef antwoord nu de review nog vers is.',
        'reviewed_at' => 'Beoordeeld op :time (:timezone)',
        'review_without_text' => 'Sterren zonder geschreven review',
        'review_button' => 'Review bekijken',
    ],

    'password_reset' => [
        'subject' => 'Stel je wachtwoord opnieuw in',
        'preview' => 'Stel je wachtwoord opnieuw in.',
        'greeting' => 'Hallo :name,',
        'body' => 'We hebben een verzoek ontvangen om je wachtwoord opnieuw in te stellen. Klik op de knop om een nieuw wachtwoord te maken:',
        'button' => 'Wachtwoord opnieuw instellen',
        'expiry' => 'Deze link verloopt over 60 minuten. Als je hier niet om hebt gevraagd, kun je deze e-mail negeren.',
    ],

    'post_at_risk' => [
        'subject' => '{1} :count post loopt risico in :workspace|[0,*] :count posts lopen risico in :workspace',
        'title' => 'Posts kunnen mislukken',
        'heading' => 'Posts kunnen mislukken',
        'intro' => 'De volgende accounts in de werkruimte :workspace moeten opnieuw worden verbonden voordat deze ingeplande posts kunnen worden gepubliceerd:',
        'posts_label' => '{1} :count post ingepland: :times (:timezone)|[0,*] :count posts ingepland: :times (:timezone)',
        'reconnect_cta' => 'Verbind deze accounts nu opnieuw zodat je ingeplande posts niet worden gemist.',
        'button' => 'Accounts opnieuw verbinden',
    ],

    'post_note_added' => [
        'subject' => ':author heeft een notitie aan een bericht toegevoegd',
        'title' => 'Nieuwe notitie van :author',
        'heading' => 'Nieuwe notitie bij een bericht',
        'body' => ':author heeft een notitie toegevoegd aan een bericht in de workspace :workspace.',
        'post_title' => 'Bericht',
        'post_without_text' => 'Dit bericht heeft nog geen tekst.',
        'button' => 'Notitie bekijken',
        'mention_everyone' => 'iedereen',
        'mention_unknown' => 'onbekend',
    ],
    'post_note_mentioned' => [
        'subject' => ':author heeft je genoemd in een notitie',
        'title' => ':author heeft je genoemd',
        'heading' => 'Je bent genoemd in een notitie',
        'body' => ':author heeft je genoemd in een notitie bij een bericht in de workspace :workspace.',
        'post_title' => 'Bericht',
        'post_without_text' => 'Dit bericht heeft nog geen tekst.',
        'button' => 'Notitie bekijken',
        'mention_everyone' => 'iedereen',
        'mention_unknown' => 'onbekend',
    ],
    'post_approval_requested' => [
        'subject' => ':name vraagt je een bericht goed te keuren',
        'title' => 'Een bericht wacht op je goedkeuring',
        'preview' => ':name vraagt om goedkeuring in :workspace.',
        'heading' => 'Een bericht wacht op je goedkeuring',
        'body' => ':name (:email) vraagt om goedkeuring in de workspace :workspace.',
        'channel' => 'Kanaal',
        'requested_time' => 'Gevraagd tijdstip',
        'next_queue_slot' => 'Volgende plek in de wachtrij',
        'as_soon_as_approved' => 'Zodra het is goedgekeurd',
        'post_without_text' => 'Dit bericht heeft nog geen tekst.',
        'button' => 'Berichten bekijken die op goedkeuring wachten',
    ],

    'post_approved' => [
        'subject' => ':name heeft je bericht goedgekeurd',
        'title' => 'Je bericht is goedgekeurd',
        'preview' => ':name heeft je bericht in :workspace goedgekeurd.',
        'heading' => 'Je bericht is goedgekeurd',
        'body' => ':name heeft je bericht in de workspace :workspace goedgekeurd.',
        'channel' => 'Kanaal',
        'goes_out' => 'Wordt gepubliceerd',
        'channel_time' => ':channel: :time',
        'publishing_now' => 'Wordt nu gepubliceerd',
        'button' => 'Bekijken in de wachtrij',
    ],

    'post_rejected' => [
        'subject' => ':name heeft je bericht niet goedgekeurd',
        'title' => 'Je bericht is niet goedgekeurd',
        'preview' => ':name heeft je bericht teruggezet naar concepten.',
        'heading' => 'Je bericht is niet goedgekeurd',
        'body' => ':name heeft je bericht in de workspace :workspace teruggezet naar concepten.',
        'channel' => 'Kanaal',
        'button' => 'Bekijken in concepten',
    ],

    'post_preview' => [
        'no_text' => 'Bericht zonder tekst',
        'error' => 'Wat er misging',
    ],

    'post_publish_failed' => [
        'subject' => 'Je post in :workspace kon niet worden gepubliceerd',
        'title' => 'Je post kon niet worden gepubliceerd',
        'preview' => 'Je post kon niet worden gepubliceerd',
        'heading' => 'Je post kon niet worden gepubliceerd',
        'body' => 'Je bericht in :workspace kon niet worden gepubliceerd.',
        'button' => 'Post bekijken',
    ],

    'post_published' => [
        'subject' => 'Je post is gepubliceerd in :workspace',
        'title' => 'Je post is gepubliceerd',
        'preview' => 'Je post is succesvol gepubliceerd.',
        'heading' => 'Je post is gepubliceerd',
        'body' => 'Je post in de werkruimte :workspace is succesvol gepubliceerd.',
        'button' => 'Bekijk op social media',
        'open_in_app' => 'Open in TryPost',
    ],

    'webhook_paused' => [
        'subject' => 'Webhook gepauzeerd: :endpoint',
        'title' => 'Webhook gepauzeerd na herhaalde fouten',
        'preview' => 'We hebben een webhook gepauzeerd na 5 opeenvolgende afleverfouten.',
        'heading' => 'Webhook gepauzeerd na herhaalde fouten',
        'body' => 'We hebben een webhook gepauzeerd na 5 opeenvolgende afleverfouten.',
        'next_steps' => 'Controleer het endpoint en schakel het weer in op de webhookdetailpagina.',
        'button' => 'Webhook bekijken',
    ],

    'workspace_connections_disconnected' => [
        'subject' => '{1} :count account moet opnieuw worden gekoppeld in :workspace|[0,*] :count accounts moeten opnieuw worden gekoppeld in :workspace',
        'title' => 'Accounts moeten opnieuw worden gekoppeld',
        'heading' => 'Accounts moeten opnieuw worden gekoppeld',
        'intro' => 'De volgende social accounts in je workspace <strong>:workspace</strong> zijn losgekoppeld en moeten opnieuw worden gekoppeld:',
        'reasons_title' => 'Dit kan gebeurd zijn omdat:',
        'reason_expired' => 'Toegangstokens zijn verlopen',
        'reason_revoked' => 'Je hebt de toegang van TryPost op het platform ingetrokken',
        'reason_changed' => 'Het platform heeft zijn authenticatievereisten gewijzigd',
        'reconnect_cta' => 'Koppel deze accounts opnieuw om posts te blijven plannen en publiceren.',
        'button' => 'Accounts opnieuw koppelen',
    ],

    'workspace_invite' => [
        'subject' => 'Je bent uitgenodigd voor :workspace',
        'title' => 'Je bent uitgenodigd voor :workspace',
        'preview' => 'Je bent uitgenodigd voor :workspace',
        'heading' => 'Je bent uitgenodigd!',
        'intro' => 'Je bent uitgenodigd om samen te werken in de werkruimte <strong>:workspace</strong>.',
        'role' => 'Je bent uitgenodigd als <strong>:role</strong>.',
        'roles' => ['admin' => 'Beheerder', 'member' => 'Lid', 'needs_approval' => 'Lid (berichten vereisen goedkeuring)'],
        'button' => 'Uitnodiging accepteren',
        'expiry' => 'Deze uitnodiging verloopt over 7 dagen.',
    ],

    'wallet_topped_up' => [
        'subject' => 'We hebben :amount aan je tegoed toegevoegd',
        'title' => 'Tegoed toegevoegd',
        'heading' => 'Tegoed toegevoegd',
        'intro' => 'We hebben :amount aan je tegoed toegevoegd. Je tegoed is nu :balance.',
        'usage' => 'Je posts en insights op X worden van dit tegoed betaald. Elke afschrijving staat in je tegoedgeschiedenis.',
        'button' => 'Tegoed bekijken',
    ],

    'wallet_auto_topped_up' => [
        'subject' => 'We hebben automatisch :amount aan je tegoed toegevoegd',
        'title' => 'Tegoed automatisch opgewaardeerd',
        'heading' => 'Tegoed automatisch opgewaardeerd',
        'intro' => 'Je tegoed was laag, dus hebben we je kaart :card belast en :amount toegevoegd. Je tegoed is nu :balance.',
        'month_total_with_limit' => 'Automatisch opgewaardeerd deze maand: :total van :limit.',
        'month_total' => 'Automatisch opgewaardeerd deze maand: :total.',
        'manage' => 'Je kunt automatisch opwaarderen altijd wijzigen of uitzetten.',
        'button' => 'Automatisch opwaarderen wijzigen',
    ],

    'wallet_auto_top_up_failed' => [
        'subject' => 'Automatisch opwaarderen mislukt: waardeer je tegoed op',
        'title' => 'Automatisch opwaarderen mislukt',
        'heading' => 'Automatisch opwaarderen mislukt',
        'intro' => 'We konden je kaart niet belasten om je tegoed op te waarderen, dus automatisch opwaarderen staat nu uit.',
        'balance' => 'Je tegoed is :balance. Als het op is, stoppen je posts en insights op X.',
        'cta' => 'Waardeer op om ze draaiende te houden en zet automatisch opwaarderen daarna weer aan.',
        'button' => 'Opwaarderen',
    ],

    'wallet_auto_top_up_limit_reached' => [
        'subject' => 'Automatisch opwaarderen gepauzeerd: maandlimiet bereikt',
        'title' => 'Maandlimiet voor opwaarderen bereikt',
        'heading' => 'Maandlimiet voor opwaarderen bereikt',
        'intro' => 'Je automatische opwaarderingen komen deze maand op :total van je limiet van :limit, dus de volgende opwaardering van :amount zou erboven gaan. We belasten je kaart pas volgende maand weer.',
        'balance' => 'Je tegoed is :balance. Als het op is, stoppen je posts en insights op X.',
        'cta' => 'Waardeer nu op of verhoog de maandlimiet in je facturatie-instellingen.',
        'button' => 'Opwaarderen',
    ],

    'wallet_low_balance' => [
        'subject' => 'Je tegoed is bijna op: :balance',
        'title' => 'Laag tegoed',
        'heading' => 'Laag tegoed',
        'intro' => 'Je tegoed is :balance. Je posts en insights op X worden hiervan betaald.',
        'cta' => 'Waardeer op voordat het op is, zodat je posts en insights op X blijven doorgaan.',
        'button' => 'Opwaarderen',
    ],

    'wallet_posts_at_risk' => [
        'subject' => '{1} :count ingeplande X-post wordt mogelijk niet gepubliceerd|[0,*] :count ingeplande X-posts worden mogelijk niet gepubliceerd',
        'title' => 'Ingeplande X-posts komen mogelijk niet online',
        'heading' => 'Ingeplande X-posts komen mogelijk niet online',
        'intro' => 'De X-posts die je voor de komende 24 uur hebt ingepland, kosten :cost om te publiceren. Je tegoed is :balance.',
        'posts_label' => '{1} :count post ingepland: :times (:timezone)|[0,*] :count posts ingepland: :times (:timezone)',
        'cta' => 'Waardeer op zodat ze op tijd verschijnen.',
        'button' => 'Opwaarderen',
    ],

    'wallet_posts_blocked' => [
        'subject' => '{1} :count X-post is niet gepubliceerd: te weinig tegoed|[0,*] :count X-posts zijn niet gepubliceerd: te weinig tegoed',
        'title' => 'X-posts niet gepubliceerd',
        'heading' => 'X-posts niet gepubliceerd',
        'intro' => '{1} Je tegoed is :balance en deze X-post publiceren kost :cost, dus hij is niet gepubliceerd.|[0,*] Je tegoed is :balance en deze X-posts publiceren kost :cost, dus ze zijn niet gepubliceerd.',
        'cta' => 'Waardeer op, open dan elke post en kies Opnieuw proberen.',
        'button' => 'Opwaarderen',
    ],

];
