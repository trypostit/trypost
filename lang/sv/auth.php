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

    'failed' => 'De angivna inloggningsuppgifterna stämmer inte.',
    'password' => 'Det angivna lösenordet är felaktigt.',
    'throttle' => 'För många inloggningsförsök. Försök igen om :seconds sekunder.',
    'blocked' => 'Det här kontot har stängts av. Kontakta support om du tror att det är ett misstag.',
    'blocked_title' => 'Ditt konto är avstängt',
    'blocked_help' => 'Kontakta support om du tror att det är ett misstag.',
    'blocked_contact' => 'Kontakta support',

    'flash' => [
        'welcome' => 'Välkommen till TryPost!',
        'welcome_trial' => 'Välkommen till TryPost! Din provperiod har startat.',
    ],

    'legal' => 'Genom att fortsätta godkänner du våra <a href=":terms_url" target="_blank">användarvillkor</a> och vår <a href=":privacy_url" target="_blank">integritetspolicy</a>.',

    'reviews' => [
        'eyebrow' => '5/5 på G2',
        'heading' => 'Uppskattat av dem som publicerar varje dag',
        'paulo_dantas' => [
            'role' => 'Grundare, chatadv.com.br',
            'quote' => 'Hur enkelt det är att skapa, organisera och distribuera innehåll i alla sociala nätverk. Med MCP kan vi använda den AI vi föredrar, som Claude eller ChatGPT, för att skapa innehåll och schemalägga det direkt därifrån.',
        ],
        'diego' => [
            'role' => 'VD, Globalfy.com',
            'quote' => 'Jag gillar hur lätt TryPost är att använda. Jag kan skapa ett inlägg direkt i Claude och sedan använda MCP för att publicera det och schemalägga det framåt i tiden. Jag kom igång på fem minuter.',
        ],
        'luiz' => [
            'role' => 'Innehållsskapare',
            'quote' => 'Jag gillar verkligen hur enkelt det är att ansluta mina AI-verktyg och agenter och schemalägga mina inlägg över 9 sociala medieplattformar på bara några minuter.',
        ],
        'pedro' => [
            'role' => 'Grundare, templated.io',
            'quote' => 'Riktigt lätt att använda och integrera. Med MCP behöver jag bara gränssnittet för att ansluta kontona för sociala medier.',
        ],
        'paulo_castellano' => [
            'role' => 'Grundare, changelogfy.com',
            'quote' => 'Jag gillar verkligen MCP-integrationen eftersom den låter mig organisera alla mina sociala mediekonton direkt från Claude eller ChatGPT.',
        ],
    ],

    'or_continue_with' => 'Eller fortsätt med',
    'or_continue_with_email' => 'Eller fortsätt med e-post',
    'google_login' => 'Logga in med Google',
    'google_signup' => 'Registrera dig med Google',
    'github_login' => 'Logga in med GitHub',
    'github_signup' => 'Registrera dig med GitHub',
    'oidc_login' => 'Logga in med :provider',
    'oidc_signup' => 'Registrera dig med :provider',
    'oidc_group_denied' => 'Ditt konto ingår inte i någon grupp som får använda den här appen.',
    'oidc_email_missing' => 'Din identitetsleverantör skickade ingen e-postadress.',
    'oidc_email_unverified' => 'Din e-postadress är inte verifierad hos din identitetsleverantör.',
    'oidc_failed' => 'Inloggningen misslyckades. Försök igen.',
    'github_email_unavailable' => 'Det gick inte att hämta din e-postadress från GitHub. Gör din e-postadress publik på GitHub eller ge behörighet för e-post, och försök igen.',

    'login' => [
        'title' => 'Logga in på TryPost',
        'page_title' => 'Logga in',
        'email' => 'E-postadress',
        'password' => 'Lösenord',
        'show_password' => 'Visa lösenord',
        'hide_password' => 'Dölj lösenord',
        'forgot_password' => 'Glömt lösenord?',
        'remember_me' => 'Kom ihåg mig',
        'submit' => 'Logga in',
        'no_account' => 'Har du inget konto?',
        'sign_up' => 'Skapa konto',
    ],

    'register' => [
        'title' => 'Skapa ett TryPost-konto',
        'page_title' => 'Skapa konto',
        'name' => 'Namn',
        'name_placeholder' => 'Fullständigt namn',
        'email' => 'E-postadress',
        'password' => 'Lösenord',
        'show_password' => 'Visa lösenord',
        'hide_password' => 'Dölj lösenord',
        'submit' => 'Skapa konto',
        'has_account' => 'Har du redan ett konto?',
        'log_in' => 'Logga in',
        'password_requirements' => [
            'min' => 'Minst :count tecken',
            'mixed_case' => 'Stora och små bokstäver',
            'number' => 'Minst 1 siffra',
            'symbol' => 'Minst 1 specialtecken',
        ],
    ],

    'forgot_password' => [
        'title' => 'Glömt lösenord',
        'description' => 'Ange din e-postadress för att få en länk för att återställa lösenordet',
        'page_title' => 'Glömt lösenord',
        'email' => 'E-postadress',
        'submit' => 'Skicka återställningslänk',
        'return_to' => 'Eller gå tillbaka till',
        'log_in' => 'inloggningen',
    ],

    'reset_password' => [
        'title' => 'Återställ lösenord',
        'description' => 'Ange ditt nya lösenord nedan',
        'page_title' => 'Återställ lösenord',
        'email' => 'E-post',
        'password' => 'Lösenord',
        'confirm_password' => 'Bekräfta lösenord',
        'confirm_placeholder' => 'Bekräfta lösenord',
        'submit' => 'Återställ lösenord',
    ],

    'verify_email' => [
        'title' => 'Verifiera e-post',
        'description' => 'Verifiera din e-postadress genom att klicka på länken vi precis skickade till dig.',
        'page_title' => 'E-postverifiering',
        'link_sent' => 'En ny verifieringslänk har skickats till e-postadressen du angav vid registreringen.',
        'resend' => 'Skicka verifieringsmejlet igen',
        'log_out' => 'Logga ut',
    ],

    'accept_invite' => [
        'page_title' => 'Acceptera inbjudan',
        'title' => 'Du har blivit inbjuden!',
        'description' => 'Du har blivit inbjuden till arbetsytan :workspace.',
        'workspace' => 'Arbetsyta',
        'your_role' => 'Din roll',
        'email' => 'E-post',
        'accept' => 'Acceptera inbjudan',
        'decline' => 'Avböj inbjudan',
        'login_prompt' => 'Logga in eller skapa ett konto för att acceptera den här inbjudan.',
        'log_in' => 'Logga in',
        'create_account' => 'Skapa konto',
        'expired_title' => 'Den här inbjudan gäller inte längre',
        'expired_description' => 'Arbetsytan för den här inbjudan har tagits bort. Be kontoägaren om en ny inbjudan om du fortfarande behöver åtkomst.',
        'expired_action' => 'Gå till startsidan',
    ],

];
