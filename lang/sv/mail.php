<?php

declare(strict_types=1);

return [

    'layout' => [
        'tagline' => 'Skickat av teamet bakom :brand',
        'manage_notifications' => 'Hantera aviseringar',
        'signoff' => 'Vänliga hälsningar,',
        'team' => 'TryPost-teamet',
    ],

    'account_disconnected' => [
        'subject' => 'Ditt konto på :platform i :workspace behöver återanslutas',
        'title' => 'Ditt konto på :platform behöver återanslutas',
        'preview' => 'Återanslut ditt konto på :platform i :workspace för att fortsätta schemalägga inlägg.',
        'heading' => 'Konto frånkopplat',
        'intro' => 'Följande konto kopplades bort från arbetsytan :workspace.',
        'reasons_title' => 'Det här kan ha hänt eftersom:',
        'reason_expired' => 'Din åtkomsttoken har gått ut',
        'reason_revoked' => 'Du återkallade åtkomsten för TryPost',
        'reason_error' => 'Ett autentiseringsfel inträffade',
        'reconnect_cta' => 'Återanslut ditt konto för att fortsätta schemalägga och publicera inlägg.',
        'button' => 'Återanslut konto',
    ],

    'email_verification' => [
        'subject' => 'Verifiera din e-postadress',
        'preview' => 'Verifiera din e-postadress.',
        'greeting' => 'Hej :name,',
        'body' => 'Bekräfta din e-postadress genom att klicka på knappen nedan:',
        'button' => 'Verifiera e-postadress',
        'ignore' => 'Om du inte skapade ett konto kan du lugnt ignorera det här mejlet.',
    ],

    'inbox_activity' => [
        'subject' => '{1} :count person kommenterade ditt inlägg på :network|[0,*] :count personer kommenterade ditt inlägg på :network',
        'title' => 'Nya kommentarer på ditt inlägg',
        'heading' => '{1} :count person kommenterade ditt inlägg|[0,*] :count personer kommenterade ditt inlägg',
        'subtitle' => 'Svara medan det är färskt för att hålla igång samtalet.',
        'published_at' => 'Publicerat :time (:timezone)',
        'post_without_text' => 'Inlägg utan text',
        'button' => 'Visa kommentarer',
        'review_subject_rated' => 'Ny recension med :stars för :channel',
        'review_subject' => 'Ny recension för :channel',
        'review_title' => 'Ny recension',
        'review_heading_rated' => 'Ny recension :stars',
        'review_heading' => 'Ny recension',
        'review_subtitle' => 'Tacka recensenten eller svara medan recensionen är färsk.',
        'reviewed_at' => 'Recenserad :time (:timezone)',
        'review_without_text' => 'Betyg utan skriven recension',
        'review_button' => 'Visa recensionen',
    ],

    'password_reset' => [
        'subject' => 'Återställ ditt lösenord',
        'preview' => 'Återställ ditt lösenord.',
        'greeting' => 'Hej :name,',
        'body' => 'Vi tog emot en begäran om att återställa ditt lösenord. Klicka på knappen nedan för att välja ett nytt lösenord:',
        'button' => 'Återställ lösenord',
        'expiry' => 'Den här länken gäller i 60 minuter. Om du inte begärde en lösenordsåterställning kan du lugnt ignorera det här mejlet.',
    ],

    'post_at_risk' => [
        'subject' => '{1} :count inlägg riskerar att inte publiceras i :workspace|[0,*] :count inlägg riskerar att inte publiceras i :workspace',
        'title' => 'Inlägg riskerar att inte publiceras',
        'heading' => 'Inlägg riskerar att inte publiceras',
        'intro' => 'Följande sociala konton i din arbetsyta :workspace behöver återanslutas innan de här schemalagda inläggen kan publiceras:',
        'posts_label' => '{1} :count schemalagt inlägg: :times (:timezone)|[0,*] :count schemalagda inlägg: :times (:timezone)',
        'reconnect_cta' => 'Återanslut de här kontona nu så att du inte missar dina schemalagda inlägg.',
        'button' => 'Återanslut konton',
    ],

    'post_note_added' => [
        'subject' => ':author lade till en notering på ett inlägg',
        'title' => 'Ny notering från :author',
        'heading' => 'Ny notering på ett inlägg',
        'body' => ':author lade till en notering på ett inlägg i arbetsytan :workspace.',
        'post_title' => 'Inlägg',
        'post_without_text' => 'Det här inlägget har ingen text ännu.',
        'button' => 'Visa notering',
        'mention_everyone' => 'alla',
        'mention_unknown' => 'okänd',
    ],
    'post_note_mentioned' => [
        'subject' => ':author nämnde dig i en notering',
        'title' => ':author nämnde dig',
        'heading' => 'Du nämndes i en notering',
        'body' => ':author nämnde dig i en notering på ett inlägg i arbetsytan :workspace.',
        'post_title' => 'Inlägg',
        'post_without_text' => 'Det här inlägget har ingen text ännu.',
        'button' => 'Visa notering',
        'mention_everyone' => 'alla',
        'mention_unknown' => 'okänd',
    ],
    'post_approval_requested' => [
        'subject' => ':name bad dig att godkänna ett inlägg',
        'title' => 'Ett inlägg behöver ditt godkännande',
        'preview' => ':name begärde godkännande i :workspace.',
        'heading' => 'Ett inlägg behöver ditt godkännande',
        'body' => ':name (:email) begärde godkännande i arbetsytan :workspace.',
        'channel' => 'Kanal',
        'requested_time' => 'Önskad tid',
        'next_queue_slot' => 'Nästa kötid',
        'as_soon_as_approved' => 'Så snart det godkänns',
        'post_without_text' => 'Det här inlägget har ingen text ännu.',
        'button' => 'Visa inlägg som väntar på godkännande',
    ],

    'post_approved' => [
        'subject' => ':name godkände ditt inlägg',
        'title' => 'Ditt inlägg godkändes',
        'preview' => ':name godkände ditt inlägg i :workspace.',
        'heading' => 'Ditt inlägg godkändes',
        'body' => ':name godkände ditt inlägg i arbetsytan :workspace.',
        'channel' => 'Kanal',
        'goes_out' => 'Publiceras',
        'channel_time' => ':channel: :time',
        'publishing_now' => 'Publiceras nu',
        'button' => 'Visa i kön',
    ],

    'post_rejected' => [
        'subject' => ':name godkände inte ditt inlägg',
        'title' => 'Ditt inlägg godkändes inte',
        'preview' => ':name flyttade tillbaka ditt inlägg till utkast.',
        'heading' => 'Ditt inlägg godkändes inte',
        'body' => ':name flyttade tillbaka ditt inlägg i arbetsytan :workspace till utkast.',
        'channel' => 'Kanal',
        'button' => 'Visa i utkast',
    ],

    'post_preview' => [
        'no_text' => 'Inlägg utan text',
        'error' => 'Vad som gick fel',
    ],

    'post_publish_failed' => [
        'subject' => 'Ditt inlägg gick inte att publicera i :workspace',
        'title' => 'Ditt inlägg gick inte att publicera',
        'preview' => 'Ditt inlägg gick inte att publicera',
        'heading' => 'Ditt inlägg gick inte att publicera',
        'body' => 'Vi kunde inte publicera ditt inlägg i :workspace.',
        'button' => 'Visa inlägg',
    ],

    'post_published' => [
        'subject' => 'Ditt inlägg publicerades i :workspace',
        'title' => 'Ditt inlägg publicerades',
        'preview' => 'Ditt inlägg har publicerats.',
        'heading' => 'Ditt inlägg publicerades',
        'body' => 'Ditt inlägg i arbetsytan :workspace har publicerats.',
        'button' => 'Visa i sociala medier',
        'open_in_app' => 'Öppna i TryPost',
    ],

    'webhook_paused' => [
        'subject' => 'Webhook pausad: :endpoint',
        'title' => 'Webhook pausad efter upprepade fel',
        'preview' => 'Vi pausade en webhook efter 5 misslyckade leveranser i rad.',
        'heading' => 'Webhook pausad efter upprepade fel',
        'body' => 'Vi pausade en webhook efter 5 misslyckade leveranser i rad.',
        'next_steps' => 'Kontrollera slutpunkten och aktivera den igen på detaljsidan för webhooken.',
        'button' => 'Visa webhook',
    ],

    'workspace_connections_disconnected' => [
        'subject' => '{1} :count konto behöver återanslutas i :workspace|[0,*] :count konton behöver återanslutas i :workspace',
        'title' => 'Konton behöver återanslutas',
        'heading' => 'Konton behöver återanslutas',
        'intro' => 'Följande sociala konton i din arbetsyta <strong>:workspace</strong> har kopplats bort och behöver återanslutas:',
        'reasons_title' => 'Det här kan ha hänt eftersom:',
        'reason_expired' => 'Åtkomsttokens har gått ut',
        'reason_revoked' => 'Du återkallade åtkomsten för TryPost på plattformen',
        'reason_changed' => 'Plattformen ändrade sina autentiseringskrav',
        'reconnect_cta' => 'Återanslut de här kontona för att fortsätta schemalägga och publicera inlägg.',
        'button' => 'Återanslut konton',
    ],

    'workspace_invite' => [
        'subject' => 'Du har blivit inbjuden till :workspace',
        'title' => 'Du har blivit inbjuden till :workspace',
        'preview' => 'Du har blivit inbjuden till :workspace',
        'heading' => 'Du har blivit inbjuden!',
        'intro' => 'Du har blivit inbjuden att samarbeta i arbetsytan <strong>:workspace</strong>.',
        'role' => 'Du har bjudits in som <strong>:role</strong>.',
        'roles' => ['admin' => 'Administratör', 'member' => 'Medlem', 'needs_approval' => 'Medlem (inlägg kräver godkännande)'],
        'button' => 'Acceptera inbjudan',
        'expiry' => 'Den här inbjudan gäller i 7 dagar.',
    ],

    'wallet_topped_up' => [
        'subject' => 'Vi fyllde på ditt saldo med :amount',
        'title' => 'Saldo påfyllt',
        'heading' => 'Saldo påfyllt',
        'intro' => 'Vi fyllde på ditt saldo med :amount. Ditt saldo är nu :balance.',
        'usage' => 'Dina inlägg och insikter på X betalas från det här saldot. Varje debitering visas i din saldohistorik.',
        'button' => 'Visa saldo',
    ],

    'wallet_auto_topped_up' => [
        'subject' => 'Vi fyllde automatiskt på ditt saldo med :amount',
        'title' => 'Saldot fylldes på automatiskt',
        'heading' => 'Saldot fylldes på automatiskt',
        'intro' => 'Ditt saldo började ta slut, så vi debiterade ditt kort :card och lade till :amount. Ditt saldo är nu :balance.',
        'month_total_with_limit' => 'Automatiska påfyllningar den här månaden: :total av :limit.',
        'month_total' => 'Automatiska påfyllningar den här månaden: :total.',
        'manage' => 'Du kan ändra eller stänga av automatisk påfyllning när du vill.',
        'button' => 'Ändra automatisk påfyllning',
    ],

    'wallet_auto_top_up_failed' => [
        'subject' => 'Automatisk påfyllning misslyckades: fyll på saldo',
        'title' => 'Automatisk påfyllning misslyckades',
        'heading' => 'Automatisk påfyllning misslyckades',
        'intro' => 'Vi kunde inte debitera ditt kort för att fylla på ditt saldo, så automatisk påfyllning är nu avstängd.',
        'balance' => 'Ditt saldo är :balance. När det tar slut stoppas dina inlägg och insikter på X.',
        'cta' => 'Fyll på saldo för att hålla dem igång och aktivera sedan automatisk påfyllning igen.',
        'button' => 'Fyll på saldo',
    ],

    'wallet_auto_top_up_limit_reached' => [
        'subject' => 'Automatisk påfyllning pausad: månadsgräns nådd',
        'title' => 'Månadsgräns för automatisk påfyllning nådd',
        'heading' => 'Månadsgräns för automatisk påfyllning nådd',
        'intro' => 'Automatiska påfyllningar den här månaden uppgår till :total av din gräns på :limit, så nästa påfyllning på :amount skulle överskrida den. Vi debiterar inte ditt kort igen förrän nästa månad.',
        'balance' => 'Ditt saldo är :balance. När det tar slut stoppas dina inlägg och insikter på X.',
        'cta' => 'Fyll på saldo nu eller höj månadsgränsen i dina faktureringsinställningar.',
        'button' => 'Fyll på saldo',
    ],

    'wallet_low_balance' => [
        'subject' => 'Ditt saldo är lågt: :balance',
        'title' => 'Lågt saldo',
        'heading' => 'Lågt saldo',
        'intro' => 'Ditt saldo är :balance. Dina inlägg och insikter på X betalas från det.',
        'cta' => 'Fyll på saldo innan det tar slut så att dina inlägg och insikter på X fortsätter fungera.',
        'button' => 'Fyll på saldo',
    ],

    'wallet_posts_at_risk' => [
        'subject' => '{1} :count schemalagt X-inlägg riskerar att inte publiceras|[0,*] :count schemalagda X-inlägg riskerar att inte publiceras',
        'title' => 'Schemalagda X-inlägg riskerar att inte publiceras',
        'heading' => 'Schemalagda X-inlägg riskerar att inte publiceras',
        'intro' => 'Att publicera de X-inlägg du har schemalagt under de kommande 24 timmarna kostar :cost, och ditt saldo är :balance.',
        'posts_label' => '{1} :count schemalagt inlägg: :times (:timezone)|[0,*] :count schemalagda inlägg: :times (:timezone)',
        'cta' => 'Fyll på saldo så att de publiceras i tid.',
        'button' => 'Fyll på saldo',
    ],

    'wallet_posts_blocked' => [
        'subject' => '{1} :count X-inlägg publicerades inte: otillräckligt saldo|[0,*] :count X-inlägg publicerades inte: otillräckligt saldo',
        'title' => 'X-inlägg publicerades inte',
        'heading' => 'X-inlägg publicerades inte',
        'intro' => '{1} Ditt saldo är :balance och att publicera det här X-inlägget kostar :cost, så det publicerades inte.|[0,*] Ditt saldo är :balance och att publicera de här X-inläggen kostar :cost, så de publicerades inte.',
        'cta' => 'Fyll på saldo, öppna sedan varje inlägg och välj Försök igen.',
        'button' => 'Fyll på saldo',
    ],

];
