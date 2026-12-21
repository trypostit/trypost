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
            'channels' => ['monthly' => '$19'],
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
        'channels_tagline' => 'Betaal alleen voor de accounts die je koppelt.',
        'socials_tagline' => 'Ideaal voor creators en kleine merken.',
        'workspaces_tagline' => 'Ideaal voor bureaus en grotere bedrijven.',
        'everything_included' => 'Alles inbegrepen',
        'features' => [
            'networks_all' => 'Alle sociale netwerken inbegrepen',
            'networks_all_tooltip' => 'Post op allemaal vanaf één plek.',
            'channels_included' => ':count social accounts inbegrepen',
            'channels_included_tooltip' => 'Meer nodig? Elk extra account komt bij je maandprijs, en je ziet de nieuwe prijs voordat je bevestigt.',
            'channels_capped' => 'Tot :count social accounts',
            'channels_capped_tooltip' => 'Je abonnement dekt tot :count accounts. Om er meer te koppelen, stap je over op het abonnement met een prijs per account.',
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
        'payments' => 'Betalingen',
        'balance' => 'Tegoed',
    ],

    'payments' => [
        'columns' => [
            'date' => 'Datum',
            'type' => 'Type',
            'amount' => 'Bedrag',
            'status' => 'Status',
        ],
        'kinds' => [
            'subscription' => 'Abonnement',
            'wallet' => 'Opwaardering',
        ],
        'empty_title' => 'Nog geen betalingen',
        'empty_description' => 'Je betalingen verschijnen hier na de eerste.',
        'paid' => 'Betaald',
        'view' => 'Factuur bekijken',
        'invoice_unavailable' => 'Deze factuur kon niet worden geopend. Probeer het opnieuw.',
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
        'subscription_required' => 'Je hebt nog geen abonnement. Om tegoed toe te voegen, neem je eerst een abonnement.',
        'subscribe' => 'Nu abonneren',
        'checkout_item' => 'TryPost-tegoed: US$ :amount',
        'balance' => [
            'title' => 'Huidig tegoed',
            'description' => 'Betaalt je posts en insights op X.',
        ],
        'add_funds' => [
            'button' => 'Opwaarderen',
            'description' => 'Kies een bedrag van :min tot :max.',
            'custom' => 'Ander bedrag',
            'submit' => ':amount opwaarderen',
            'rate_unavailable' => 'Kon de prijs in je valuta niet laden. Probeer het opnieuw.',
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
            'description' => 'We belasten je kaart als je tegoed laag is, zodat je posts op X blijven verschijnen.',
            'enabled' => 'Automatisch opwaarderen',
            'threshold' => 'Als tegoed lager is dan',
            'amount' => 'Opwaarderen met',
            'monthly_limit' => 'Maandlimiet',
            'monthly_limit_help' => 'Laat leeg voor geen limiet.',
            'save' => 'Opslaan',
            'off' => 'Automatisch opwaarderen staat uit.',
            'rule' => 'Als je tegoed onder :threshold komt, waarderen we :amount op vanaf je kaart.',
            'rule_limit' => 'Tot :limit per maand.',
            'failed' => 'Je laatste automatische opwaardering is niet gelukt, dus we hebben automatisch opwaarderen uitgezet. Controleer je kaart of waardeer op met een andere en sla op om het weer aan te zetten.',
        ],
    ],
    'channels' => [
        'dialog' => [
            'add_title' => 'Kanaal aan je abonnement toevoegen',
            'move_title' => 'Overstappen op het abonnement per kanaal',
            'add_description' => 'Je abonnement bevat :included kanalen. Met deze heb je er :count, voor :monthly per maand.',
            'move_description' => 'Je abonnement dekt tot :included kanalen. Om er meer te koppelen, stap je over op het abonnement per kanaal: :count kanalen voor :monthly per maand.',
            'due_now' => 'Je betaalt vandaag :amount voor de rest van deze periode.',
            'load_failed' => 'De nieuwe prijs kon niet worden geladen. Probeer het opnieuw.',
            'retry' => 'Opnieuw proberen',
            'add_confirm' => 'Toevoegen en betalen',
            'move_confirm' => 'Abonnement wijzigen',
        ],
        'errors' => [
            'charge_refused' => 'Je kaart is geweigerd, dus het kanaal is niet gekoppeld. Werk je kaart bij onder Facturering en probeer het opnieuw.',
            'owner_must_add' => 'Je abonnement heeft geen ruimte voor nog een kanaal. Om er meer te koppelen, moet :owner het koppelen.',
            'past_due' => 'Je laatste betaling is mislukt, dus je kunt nog geen kanalen toevoegen. Werk je kaart bij onder Facturering en probeer het opnieuw.',
            'subscribe' => 'Neem eerst een abonnement om kanalen te koppelen.',
        ],
    ],
];
