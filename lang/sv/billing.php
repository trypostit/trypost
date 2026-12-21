<?php

declare(strict_types=1);

return [
    'title' => 'Fakturering',

    'past_due_notice' => [
        'title' => 'Förfallen betalning',
        'description' => 'Uppdatera din betalningsmetod för att behålla din prenumeration aktiv.',
        'cta' => 'Uppdatera betalning',
    ],

    'subscribe' => [
        'billed_monthly' => 'Faktureras månadsvis',
        'prices' => [
            'socials' => ['monthly' => '$19', 'yearly_per_month' => '$15.83', 'yearly' => '$190'],
            'workspaces' => ['monthly' => '$99', 'yearly_per_month' => '$82.50', 'yearly' => '$990'],
        ],
    ],

    'plans' => [
        'description' => 'Uppgradera eller nedgradera när som helst.',
        'monthly' => 'Månadsvis',
        'yearly' => 'Årsvis',
        'save_two_months' => '2 månader gratis',
        'per_month' => '/månad',
        'per_year' => '/år',
        'workspaces_one' => 'En arbetsyta',
        'workspaces_unlimited' => 'Obegränsat antal arbetsytor',
        'workspaces_tooltip' => 'En arbetsyta är ett varumärke eller en kund, skild från övriga: med egna sociala konton, signaturer, etiketter, statistik, medlemsbehörigheter och MCP-anslutning.',
        'current' => 'Nuvarande plan',
        'switch_to_yearly' => 'Byt till årsvis',
        'switch_to_monthly' => 'Byt till månadsvis',
        'select' => 'Välj :plan',
        'upgrade' => 'Uppgradera till :plan',
        'downgrade' => 'Nedgradera till :plan',
        'billed_yearly_total' => 'Faktureras årsvis · :price (2 månader gratis)',
        'socials_tagline' => 'Bäst för skapare och små varumärken.',
        'workspaces_tagline' => 'Bäst för byråer och större företag.',
        'everything_included' => 'Allt ingår',
        'features' => [
            'networks_all' => 'Alla sociala nätverk ingår',
            'networks_all_tooltip' => 'Publicera i alla nätverk från ett och samma ställe.',
            'accounts_unlimited' => 'Obegränsat antal sociala konton',
            'accounts_unlimited_tooltip' => 'Anslut så många konton du vill, även flera från samma nätverk. Till exempel tre Instagram-konton.',
            'calendar' => 'Innehållskalender',
            'ideas' => 'Innehållsplanering',
            'ideas_tooltip' => 'Skriv ner dina idéer, håll dem samlade på ett ställe och gör om de bästa till innehåll när du vill.',
            'calendar_tooltip' => 'Se alla schemalagda och publicerade inlägg på ett ställe, per månad eller per vecka.',
            'ai' => 'AI-skrivassistent',
            'ai_tooltip' => 'Skriv, formulera om och anpassa tonen i dina inlägg med AI, på ditt eget språk.',
            'mcp' => 'Kör TryPost från Claude eller ChatGPT',
            'mcp_tooltip' => 'Anslut Claude, ChatGPT eller en annan AI. Be den skapa och schemalägga inlägg, fylla din kö, organisera idéer och visa hur du växer.',
            'repurpose' => 'Automatisk vidarepublicering av video',
            'repurpose_tooltip' => 'Har du lagt upp en video på Instagram? TryPost publicerar den automatiskt vidare till TikTok, YouTube, Facebook och dina andra nätverk.',
            'analytics' => 'Avancerad statistik',
            'analytics_tooltip' => 'Se alla dina nätverk samlade, som totalt antal följare, eller filtrera per nätverk och per inlägg. Visningar, räckvidd, gillamarkeringar, kommentarer och mer så att du vet vad som fungerar.',
            'team' => 'Obegränsat antal teammedlemmar',
            'team_tooltip' => 'Bjud in så många personer du vill till ditt team utan extra kostnad. Ställ in vad varje person får göra och godkänn inlägg innan de publiceras.',
        ],
    ],

    'current_plan' => [
        'statuses' => [
            'active' => 'Aktiv',
            'trial' => 'Gratis provperiod',
            'cancelling' => 'Avslutad',
            'past_due' => 'Förfallen',
        ],
        'change' => 'Byt plan',
        'subscribe' => 'Prenumerera nu',
        'trial_until' => 'Provperiod till :date',
        'cancelled' => 'Avslutad, löper ut :date',
        'discount_until' => ':discount rabatt till :date',
        'discount_forever' => ':discount rabatt på varje betalning',
        'discount_once' => ':discount rabatt på din nästa betalning',
    ],

    'subscription' => [
        'title' => 'Betalningsmetoder',
        'default' => 'Standard',
        'description' => 'Uppdatera ditt kort eller dina faktureringsuppgifter på Stripe.',
        'no_payment_method' => 'Ingen betalningsmetod sparad ännu.',
        'expires_on' => 'Gäller till :date',
        'manage_stripe' => 'Hantera på Stripe',
    ],

    'tabs' => [
        'plan' => 'Plan',
        'payments' => 'Betalning',
        'balance' => 'Saldo',
    ],

    'payments' => [
        'columns' => [
            'date' => 'Datum',
            'type' => 'Typ',
            'amount' => 'Belopp',
            'status' => 'Status',
        ],
        'kinds' => [
            'subscription' => 'Abonnemang',
            'wallet' => 'Saldopåfyllning',
        ],
        'empty_title' => 'Inga betalningar ännu',
        'empty_description' => 'Dina betalningar visas här efter den första.',
        'paid' => 'Betald',
        'view' => 'Visa faktura',
        'invoice_unavailable' => 'Det gick inte att öppna den här fakturan. Försök igen.',
    ],

    'flash' => [
        'plan_changed' => 'Du har nu planen :plan.',
        'cannot_manage' => 'Endast kontoägaren kan hantera fakturering.',
        'too_many_workspaces' => 'Du har :count arbetsytor. Den här planen inkluderar :limit — ta bort överskjutande innan du byter.',
        'subscription_required' => 'En aktiv prenumeration krävs för att använda AI-funktioner.',
    ],

    'processing' => [
        'page_title' => 'Bearbetar...',
        'title' => 'Bearbetar din prenumeration',
        'description' => 'Vänta medan vi konfigurerar ditt konto. Det tar bara ett ögonblick.',
    ],
    'wallet' => [
        'subscription_required' => 'Du har ingen plan ännu. Prenumerera först för att fylla på saldo.',
        'subscribe' => 'Prenumerera nu',
        'checkout_item' => 'TryPost-saldo: US$ :amount',
        'balance' => [
            'title' => 'Aktuellt saldo',
            'description' => 'Betalar för dina inlägg och insikter på X.',
        ],
        'add_funds' => [
            'button' => 'Fyll på saldo',
            'description' => 'Välj ett belopp från :min till :max.',
            'custom' => 'Annat belopp',
            'submit' => 'Lägg till :amount',
            'rate_unavailable' => 'Det gick inte att hämta priset i din valuta. Försök igen.',
        ],
        'validation' => [
            'amount' => 'Välj ett belopp från :min till :max.',
            'threshold_required' => 'Ange vid vilket saldo påfyllning ska ske.',
            'threshold' => 'Ange ett saldo från :min till :max.',
            'monthly_limit' => 'Ange en månadsgräns på upp till :max.',
            'monthly_limit_below_amount' => 'Sätt en månadsgräns som är minst lika hög som beloppet du lägger till.',
        ],
        'auto_top_up' => [
            'needs_card' => 'Du har inte sparat något kort ännu. För att aktivera automatisk påfyllning behöver du fylla på saldo en gång med ditt kort.',
            'title' => 'Automatisk påfyllning',
            'description' => 'Vi debiterar ditt kort när ditt saldo blir lågt, så att dina inlägg på X fortsätter att publiceras.',
            'enabled' => 'Fyll på automatiskt',
            'threshold' => 'När saldot är under',
            'amount' => 'Lägg till',
            'monthly_limit' => 'Månadsgräns',
            'monthly_limit_help' => 'Lämna tomt för ingen gräns.',
            'save' => 'Spara',
            'off' => 'Automatisk påfyllning är av.',
            'rule' => 'När ditt saldo faller under :threshold lägger vi till :amount från ditt kort.',
            'rule_limit' => 'Upp till :limit per månad.',
            'failed' => 'Din senaste automatiska påfyllning gick inte igenom, så vi stängde av den. Kontrollera ditt kort eller fyll på saldo med ett annat, och spara sedan för att aktivera igen.',
        ],
    ],
];
