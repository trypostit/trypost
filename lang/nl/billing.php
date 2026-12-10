<?php

declare(strict_types=1);

return [
    'title' => 'Facturatie',

    'past_due_notice' => [
        'title' => 'Betaling achterstallig',
        'description' => 'Werk je betaalmethode bij om je abonnement actief te houden.',
        'cta' => 'Betaling bijwerken',
    ],

    'subscribe' => [
        'billed_monthly' => 'Maandelijks gefactureerd',
        'prices' => [
            'socials' => ['monthly' => '$19', 'yearly_per_month' => '$15.83', 'yearly' => '$190'],
            'workspaces' => ['monthly' => '$99', 'yearly_per_month' => '$82.50', 'yearly' => '$990'],
        ],
    ],

    'plans' => [
        'description' => 'Upgrade of downgrade wanneer je wilt.',
        'monthly' => 'Maandelijks',
        'yearly' => 'Jaarlijks',
        'save_two_months' => '2 maanden gratis',
        'per_month' => '/maand',
        'per_year' => '/jaar',
        'workspaces_one' => 'Eén workspace',
        'workspaces_unlimited' => 'Onbeperkte workspaces',
        'workspaces_tooltip' => 'Een workspace is één merk of klant, gescheiden van de rest: met eigen social-media-accounts, handtekeningen, labels, analytics, ledenrechten en MCP-verbinding.',
        'current' => 'Huidig plan',
        'switch_to_yearly' => 'Overschakelen naar jaarlijks',
        'switch_to_monthly' => 'Overschakelen naar maandelijks',
        'select' => 'Kies :plan',
        'upgrade' => 'Upgrade naar :plan',
        'downgrade' => 'Downgrade naar :plan',
        'billed_yearly_total' => 'Jaarlijks gefactureerd · :price (2 maanden gratis)',
        'socials_tagline' => 'Ideaal voor creators en kleine merken.',
        'workspaces_tagline' => 'Ideaal voor bureaus en grotere bedrijven.',
        'everything_included' => 'Alles inbegrepen',
        'features' => [
            'networks_all' => 'Alle sociale netwerken inbegrepen',
            'networks_all_tooltip' => 'Post op allemaal vanaf één plek.',
            'accounts_unlimited' => 'Onbeperkt sociale accounts',
            'accounts_unlimited_tooltip' => 'Koppel zoveel accounts als je wilt, ook meerdere van hetzelfde netwerk. Drie Instagrams, bijvoorbeeld.',
            'calendar' => 'Contentkalender',
            'ideas' => 'Contentplanning',
            'ideas_tooltip' => 'Noteer je ideeën, houd ze op één plek bij elkaar en maak van de beste content wanneer je wilt.',
            'calendar_tooltip' => 'Zie al je geplande en gepubliceerde posts op één plek, per maand of per week.',
            'ai' => 'AI-schrijfassistent',
            'ai_tooltip' => 'Schrijf en herschrijf je posts met AI en pas de toon aan, in jouw taal.',
            'mcp' => 'Gebruik TryPost vanuit Claude of ChatGPT',
            'mcp_tooltip' => 'Koppel Claude, ChatGPT of een andere AI. Laat hem posts maken en plannen, je wachtrij vullen, ideeën ordenen en je groei tonen.',
            'repurpose' => 'Automatisch video\'s herposten',
            'repurpose_tooltip' => 'Een video op Instagram geplaatst? TryPost plaatst hem automatisch opnieuw op TikTok, YouTube, Facebook en je andere netwerken.',
            'analytics' => 'Geavanceerde statistieken',
            'analytics_tooltip' => 'Zie al je netwerken samen, zoals je totale volgers, of filter per netwerk en per post. Weergaven, bereik, likes, reacties en meer, zodat je weet wat werkt.',
            'team' => 'Onbeperkt teamleden',
            'team_tooltip' => 'Nodig zoveel mensen uit voor je team als je wilt, zonder extra kosten. Bepaal wat iedereen mag doen en keur posts goed voordat ze live gaan.',
        ],
    ],

    'current_plan' => [
        'statuses' => [
            'active' => 'Actief',
            'trial' => 'Gratis proefperiode',
            'cancelling' => 'Opgezegd',
            'past_due' => 'Achterstallig',
        ],
        'change' => 'Plan wijzigen',
        'subscribe' => 'Nu abonneren',
        'trial_until' => 'Proefperiode tot :date',
        'cancelled' => 'Opgezegd, eindigt op :date',
        'discount_until' => ':discount korting tot :date',
        'discount_forever' => ':discount korting op elke betaling',
        'discount_once' => ':discount korting op je volgende betaling',
    ],

    'subscription' => [
        'title' => 'Betaalmethoden',
        'default' => 'Standaard',
        'description' => 'Werk je kaart of factuurgegevens bij in Stripe.',
        'no_payment_method' => 'Nog geen betaalmethode geregistreerd.',
        'expires_on' => 'Verloopt :date',
        'manage_stripe' => 'Beheren op Stripe',
    ],

    'tabs' => [
        'plan' => 'Plan',
        'invoices' => 'Facturen',
        'balance' => 'Tegoed',
    ],

    'invoices' => [
        'columns' => [
            'date' => 'Datum',
            'amount' => 'Bedrag',
            'status' => 'Status',
        ],
        'empty_title' => 'Nog geen facturen',
        'empty_description' => 'Je facturen verschijnen hier na je eerste betaling.',
        'paid' => 'Betaald',
        'download' => 'Factuur downloaden',
    ],

    'flash' => [
        'plan_changed' => 'Je zit nu op het :plan-abonnement.',
        'cannot_manage' => 'Alleen de accounteigenaar kan de facturatie beheren.',
        'too_many_workspaces' => 'Je hebt :count workspaces. Dit plan bevat er :limit — verwijder de extra\'s voordat je wisselt.',
        'subscription_required' => 'Een actief abonnement is vereist om AI-functies te gebruiken.',
    ],

    'processing' => [
        'page_title' => 'Verwerken...',
        'title' => 'Je abonnement wordt verwerkt',
        'description' => 'Wacht even terwijl we je account instellen. Dit duurt maar een moment.',
    ],
    'wallet' => [
        'subscription_required' => 'Je hebt nog geen actief abonnement. Neem je abonnement om op te waarderen voor je posts op X.',
        'subscribe' => 'Nu abonneren',
        'banner' => [
            'owner_unsubscribed' => 'Je tegoed is op, dus je posts op X kunnen niet worden geplaatst. Neem eerst een abonnement om op te waarderen.',
            'subscribe' => 'Nu abonneren',
            'owner' => 'Je tegoed is op, dus je posts op X kunnen niet worden geplaatst.',
            'member' => 'Het tegoed is op, dus posts op X kunnen niet worden geplaatst. :owner kan opwaarderen.',
            'add_funds' => 'Opwaarderen',
        ],
        'checkout_item' => 'TryPost-tegoed: US$ :amount',
        'balance' => [
            'title' => 'Huidig tegoed',
            'description' => 'Betaalt je posts en statistieken op X.',
        ],
        'add_funds' => [
            'button' => 'Opwaarderen',
            'description' => 'Kies een bedrag van :min tot :max. Je betaalt met je kaart bij Stripe.',
            'custom' => 'Ander bedrag',
            'submit' => ':amount opwaarderen',
            'charge_in_reais' => 'Je betaalt :amount.',
            'rate_unavailable' => 'Kon de wisselkoers voor betalen in reais niet ophalen. Probeer het opnieuw.',
        ],
        'validation' => [
            'amount' => 'Kies een bedrag van :min tot :max.',
            'threshold_required' => 'Vul het tegoed in waarbij wordt opgewaardeerd.',
            'threshold' => 'Vul een tegoed in van :min tot :max.',
            'monthly_limit' => 'Vul een maandlimiet in van maximaal :max.',
            'monthly_limit_below_amount' => 'De maandlimiet moet minstens zo hoog zijn als het bedrag waarmee je opwaardeert.',
        ],
        'auto_top_up' => [
            'needs_card' => 'Je hebt nog geen kaart opgeslagen. Om automatisch opwaarderen aan te zetten, waardeer je één keer op met je kaart.',
            'title' => 'Automatisch opwaarderen',
            'description' => 'Waardeert op vanaf je kaart als je tegoed laag is, zodat je posts op X blijven verschijnen.',
            'enabled' => 'Automatisch opwaarderen',
            'threshold' => 'Als het tegoed lager is dan',
            'amount' => 'Opwaarderen met',
            'monthly_limit' => 'Maandlimiet',
            'monthly_limit_help' => 'Laat leeg voor geen limiet.',
            'save' => 'Opslaan',
            'rule' => 'Als je tegoed onder :threshold komt, wordt :amount van je kaart opgewaardeerd.',
            'rule_limit' => 'Tot :limit per maand.',
            'failed' => 'De laatste automatische opwaardering is niet gelukt, dus automatisch opwaarderen staat uit. Om het weer aan te zetten, controleer je je kaart of waardeer je op met een andere en sla je deze instellingen opnieuw op.',
        ],
        'ledger' => [
            'title' => 'Activiteit',
            'columns' => [
                'date' => 'Datum',
                'description' => 'Omschrijving',
                'amount' => 'Bedrag',
                'balance' => 'Tegoed',
            ],
            'empty_title' => 'Nog geen activiteit',
            'empty_description' => 'Hier zie je wat je opwaardeert en wat je op X uitgeeft.',
            'quantity' => ':description × :count',
        ],
        'types' => [
            'top_up' => 'Opgewaardeerd',
            'auto_top_up' => 'Automatisch opgewaardeerd',
            'charge' => 'Afschrijving',
            'refund' => 'Terugbetaling',
            'refund_of' => 'Terugbetaling: :operation',
            'adjustment' => 'Correctie',
            'card_refund' => 'Terugbetaling naar kaart',
            'refund_canceled' => 'Terugbetaling geannuleerd',
            'chargeback' => 'Terugboeking',
        ],
        'operations' => [
            'x_post_create' => 'Post op X',
            'x_post_create_with_url' => 'Post met link op X',
            'x_post_read' => 'Poststatistieken van X',
            'x_user_read' => 'Profielstatistieken van X',
            'x_media_metadata_create' => 'Alt-tekst op X',
        ],
    ],
];
