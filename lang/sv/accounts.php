<?php

declare(strict_types=1);

return [
    'bluesky' => [
        'title' => 'Anslut Bluesky',
        'description' => 'Ange dina inloggningsuppgifter för att ansluta',
        'email' => 'Användarnamn eller e-post',
        'email_placeholder' => 'dittnamn.bsky.social',
        'app_password' => 'Applösenord',
        'app_password_placeholder' => 'xxxx-xxxx-xxxx-xxxx',
        'app_password_hint' => 'Använd ett <strong>applösenord</strong> av säkerhetsskäl. Skapa ett på <a href="https://bsky.app/settings/app-passwords" target="_blank" class="underline">bsky.app/settings</a>.',
        'message_access_hint' => 'Slå på ”Tillåt åtkomst till dina direktmeddelanden” när du skapar applösenordet för att kunna svara på meddelanden från TryPost.',
        'submit' => 'Anslut Bluesky',
        'submitting' => 'Ansluter...',
        'invalid_credentials' => 'Ogiltiga inloggningsuppgifter.',
        'connection_error' => 'Det gick inte att ansluta till Bluesky. Försök igen.',
    ],

    'mastodon' => [
        'title' => 'Anslut Mastodon',
        'description' => 'Ange din Mastodon-instans',
        'instance_url' => 'Instans-URL',
        'instance_placeholder' => 'https://mastodon.social',
        'instance_hint' => 'Till exempel: mastodon.social eller techhub.social.',
        'submit' => 'Fortsätt med Mastodon',
        'submitting' => 'Ansluter...',
        'instance_unreachable' => 'Det gick inte att ansluta till den här Mastodon-instansen.',
        'connection_error' => 'Fel vid anslutning till Mastodon-instansen.',
    ],

    'telegram' => [
        'title' => 'Anslut Telegram',
        'description' => 'Koppla en kanal eller grupp',
        'steps' => 'Steg',
        'step_admin' => 'Lägg till :bot som administratör i din Telegram-kanal eller -grupp.',
        'open_bot' => 'Öppna i Telegram',
        'step_command' => 'Skicka det här kommandot i kanalen eller gruppen:',
        'waiting' => 'Väntar på att kanalen ska ansluta…',
        'copy_command' => 'Kopiera kommando',
        'expired' => 'Det här kommandot har gått ut. Generera ett nytt och försök igen.',
        'new_command' => 'Generera nytt kommando',
        'error_generic' => 'Det gick inte att starta anslutningen. Försök igen.',
        'network_taken' => 'Den här arbetsytan har redan en ansluten Telegram-kanal. Koppla bort den först.',
        'wrong_chat' => 'Skicka kommandot i den kanal du återansluter.',
        'busy' => 'En annan anslutning håller fortfarande på att slutföras. Skicka kommandot igen om en stund.',
        'help' => [
            'channel_admins' => 'Lägg till administratörer i en kanal',
            'group_admins' => 'Lägg till administratörer i en grupp',
            'bot_privacy' => 'Vad botar kan läsa i grupper',
        ],
    ],

    'instagram_connect' => [
        'title' => 'Hur vill du ansluta ditt Instagram-konto?',
        'description' => 'Vilka funktioner som är tillgängliga beror på vilken typ av Instagram-konto du har och vilken anslutning du väljer.',
        'professional_title' => 'Professionellt',
        'professional_types' => '(Företag & skapare)',
        'facebook_types' => '(kopplat till en Facebook-sida)',
        'badge' => 'Automatisk publicering',
        'features' => [
            'automatic' => [
                'title' => 'Automatisk publicering',
                'description' => 'Du schemalägger och vi publicerar',
            ],
            'metrics' => [
                'title' => 'Statistik för skickade inlägg',
                'description' => 'Se hur tidigare inlägg har gått',
            ],
            'music' => [
                'title' => 'Musik på reels',
                'description' => 'Lägg till ett spår från musikbiblioteket på Instagram',
            ],
        ],
        'connect' => 'Anslut till Instagram',
        'convert_hint' => 'Instagram hjälper dig enkelt att byta till ett professionellt konto om det behövs.',
        'help' => [
            'account_type' => 'Hitta din kontotyp på Instagram',
            'convert' => 'Byt till ett professionellt konto på Instagram',
        ],
    ],

    'instagram_facebook_requirements' => [
        'title' => 'Anslut Instagram via Facebook',
        'subtitle' => 'Här är vad du behöver veta 👇',
        'heading' => 'Krav',
        'items' => [
            'account_type' => [
                'lead' => 'Företags- eller skaparkonto',
                'rest' => 'på Instagram, inte en personlig Instagram-profil.',
            ],
            'page' => [
                'lead' => 'Kopplat till en Facebook-sida,',
                'rest' => 'inte en personlig Facebook-profil. Behöver du koppla Instagram till Facebook hos Meta?',
            ],
            'admin' => [
                'lead' => 'Inloggad som administratör för Facebook-sidan',
                'rest' => 'med ”full kontroll”.',
            ],
            'permissions' => [
                'lead' => 'Alla behörigheter valda för alla sidor och Instagram-konton',
                'rest' => 'vid anslutningen, även sådana du inte ska ansluta till TryPost.',
            ],
        ],
        'learn_how' => 'Läs hur.',
        'note' => 'Anslutningen fungerar inte om något av de här kraven saknas.',
        'connect' => 'Anslut via Facebook',
    ],

    'flash' => [
        'disconnected_paused_repurposes' => 'Kontot har kopplats bort. :count automation pausades.|Kontot har kopplats bort. :count automationer pausades.',
        'disconnected' => 'Kontot har kopplats bort!',
        'session_expired' => 'Sessionen har gått ut. Försök igen.',
        'workspace_not_found' => 'Arbetsytan hittades inte.',
        'already_connected' => 'Den här plattformen är redan ansluten.',
        'no_youtube_channels' => 'Inga YouTube-kanaler hittades. Skapa en kanal först.',
    ],

    'connect' => [
        'label' => 'Anslut kanal',
        'close' => 'Stäng',
        'title_single' => 'Anslut ditt konto',
        'title_select' => 'Välj konton',
        'subtitle_single' => 'Välj det konto som TryPost ska publicera till på :network.',
        'subtitle_select' => 'Välj de konton som TryPost ska publicera till på :network.',
        'selected' => 'Valda: :count',
        'select_all' => 'Markera alla',
        'connected' => 'Ansluten',
        'all_connected' => 'Alla dina konton på :network är redan anslutna.',
        'finish' => 'Slutför anslutning',
        'switch' => [
            'button' => 'Byt konto',
            'button_short' => 'Byt',
            'title' => 'Anslut ett annat konto',
            'description' => 'Gå till :site och byt till kontot du vill använda, och klicka sedan på ”Anslut till :network” nedan.',
            'connect' => 'Anslut till :network',
        ],
        'types' => [
            'profile' => 'Profil',
            'page' => 'Sida',
            'channel' => 'Kanal',
            'location' => 'Plats',
            'server' => 'Server',
        ],
        'help' => [
            'label' => 'Behöver du hjälp',
            'missing' => 'Saknas ett konto? Kontrollera att du hanterar det, försök igen och godkänn alla behörigheter.',
        ],
        'states' => [
            'cancelled' => [
                'title' => 'Anslutningen avbröts',
                'description' => 'Inget anslöts. Du kan försöka igen när du är redo.',
            ],
            'missing_permission' => [
                'title' => 'Behörighet krävs',
                'description' => 'TryPost behöver behörighet för att publicera dina inlägg. Anslut igen och låt den behörigheten vara ikryssad.',
            ],
            'expired' => [
                'title' => 'Anslutningen har gått ut',
                'description' => 'Av säkerhetsskäl går en anslutning ut efter 15 minuter. Börja om för att ansluta ditt konto.',
            ],
            'error' => [
                'title' => 'Det gick inte att ansluta',
            ],
        ],
        'actions' => [
            'try_again' => 'Försök igen',
            'back' => 'Tillbaka',
            'connect_again' => 'Anslut igen',
            'start_again' => 'Börja om',
        ],
        'errors' => [
            'bluesky_email_unconfirmed' => 'Bekräfta din e-postadress i inställningarna i Bluesky och anslut sedan ditt konto igen. TryPost kräver en bekräftad e-postadress för att publicera videor.',
            'error_connecting' => 'Det gick inte att ansluta kontot. Försök igen.',
            'network_taken' => 'Den här arbetsytan har redan ett konto för det här nätverket. Koppla bort det först.',
            'wrong_account' => 'Det där är ett annat konto. Godkänn det konto du håller på att återansluta.',
            'all_connected' => 'Alla konton under den här inloggningen är redan anslutna.',
            'identity_connected' => 'Det här kontot är redan anslutet.',
            'busy' => 'En annan anslutning håller fortfarande på att slutföras. Försök igen om en stund.',
            'session_expired' => 'Sessionen har gått ut. Försök igen.',
            'workspace_not_found' => 'Arbetsytan hittades inte.',
            'invalid_state' => 'Ogiltigt tillstånd. Försök igen.',
            'failed_to_authenticate' => 'Det gick inte att autentisera.',
            'failed_to_get_profile' => 'Det gick inte att hämta profilen.',
            'page_not_found' => 'Sidan hittades inte.',
            'channel_not_found' => 'Kanalen hittades inte.',
            'pages_read_incomplete' => 'Vi kunde inte läsa in alla dina sidor. Försök igen om en stund.',
            'publish_permission_missing' => 'TryPost behöver behörighet för att publicera dina inlägg. Anslut igen och låt den behörigheten vara ikryssad.',
            'cancelled' => 'Anslutningen avbröts.',
            'pages_missing_permission' => 'Vi hittade sidor, men ingen du kan publicera till. Du behöver en roll på själva sidan och godkänna alla behörigheter.',
            'no_facebook_pages' => 'Inga Facebook-sidor hittades. Du måste vara administratör för minst en sida.',
            'no_facebook_instagram_pages' => 'Inga Facebook-sidor med kopplade Instagram-konton hittades.',
            'no_youtube_channels' => 'Inga YouTube-kanaler hittades. Skapa en kanal först.',
            'not_linkedin_admin' => 'Du är inte administratör för någon LinkedIn-sida.',
            'no_google_business_locations' => 'Inga Google Business-platser hittades. Verifiera ditt företag först.',
            'location_not_found' => 'Platsen hittades inte.',
        ],
    ],
];
