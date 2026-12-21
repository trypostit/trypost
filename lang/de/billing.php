<?php

declare(strict_types=1);

return [
    'title' => 'Abrechnung',

    'past_due_notice' => [
        'title' => 'Zahlung überfällig',
        'description' => 'Aktualisiere deine Zahlungsmethode, um dein Abonnement aktiv zu halten.',
        'cta' => 'Zahlung aktualisieren',
    ],

    'subscribe' => [
        'billed_monthly' => 'Monatlich abgerechnet',
        'prices' => [
            'channels' => ['monthly' => '$19'],
            'socials' => ['monthly' => '$19', 'yearly_per_month' => '$15.83', 'yearly' => '$190'],
            'workspaces' => ['monthly' => '$99', 'yearly_per_month' => '$82.50', 'yearly' => '$990'],
        ],
    ],

    'plans' => [
        'description' => 'Jederzeit upgraden oder downgraden.',
        'monthly' => 'Monatlich',
        'yearly' => 'Jährlich',
        'save_two_months' => '2 Monate gratis',
        'per_month' => '/Monat',
        'per_year' => '/Jahr',
        'workspaces_one' => 'Ein Workspace',
        'workspaces_unlimited' => 'Unbegrenzte Workspaces',
        'workspaces_tooltip' => 'Ein Workspace ist eine Marke oder ein Kunde, getrennt von allen anderen: mit eigenen Social-Media-Konten, Signaturen, Labels, Analytics, Mitgliederrechten und MCP-Verbindung.',
        'current' => 'Aktueller Tarif',
        'switch_to_yearly' => 'Zu jährlich wechseln',
        'switch_to_monthly' => 'Zu monatlich wechseln',
        'select' => ':plan wählen',
        'upgrade' => 'Auf :plan upgraden',
        'downgrade' => 'Auf :plan downgraden',
        'billed_yearly_total' => 'Jährlich abgerechnet · :price (2 Monate gratis)',
        'channels_tagline' => 'Zahl nur für die Konten, die du verbindest.',
        'socials_tagline' => 'Ideal für Creator und kleine Marken.',
        'workspaces_tagline' => 'Ideal für Agenturen und größere Unternehmen.',
        'everything_included' => 'Alles inklusive',
        'features' => [
            'networks_all' => 'Alle sozialen Netzwerke inklusive',
            'networks_all_tooltip' => 'Poste überall von einem Ort aus.',
            'channels_included' => ':count Social-Konten inklusive',
            'channels_included_tooltip' => 'Brauchst du mehr? Jedes weitere Konto kommt zu deinem Monatspreis hinzu, und du siehst den neuen Preis vor dem Bestätigen.',
            'channels_capped' => 'Bis zu :count Social-Konten',
            'channels_capped_tooltip' => 'Dein Tarif umfasst bis zu :count Konten. Um mehr zu verbinden, wechselst du zum Tarif mit Preis pro Konto.',
            'calendar' => 'Content-Kalender',
            'ideas' => 'Content-Planung',
            'ideas_tooltip' => 'Halte deine Ideen fest, behalte sie an einem Ort im Blick und mach aus den besten Content, wann du willst.',
            'calendar_tooltip' => 'Sieh alle geplanten und veröffentlichten Posts an einem Ort, nach Monat oder Woche.',
            'ai' => 'KI-Schreibassistent',
            'ai_tooltip' => 'Schreibe und überarbeite deine Posts mit KI und passe den Ton an – in deiner Sprache.',
            'mcp' => 'TryPost in Claude oder ChatGPT nutzen',
            'mcp_tooltip' => 'Verbinde Claude, ChatGPT oder eine andere KI. Lass sie Posts erstellen und planen, deine Warteschlange füllen, Ideen ordnen und dein Wachstum zeigen.',
            'repurpose' => 'Automatisches Video-Reposting',
            'repurpose_tooltip' => 'Ein Video auf Instagram gepostet? TryPost veröffentlicht es automatisch erneut auf TikTok, YouTube, Facebook und deinen anderen Netzwerken.',
            'analytics' => 'Erweiterte Analysen',
            'analytics_tooltip' => 'Sieh alle Netzwerke zusammen, etwa deine Follower insgesamt, oder filtere nach Netzwerk und Post. Aufrufe, Reichweite, Likes, Kommentare und mehr – damit du weißt, was funktioniert.',
            'team' => 'Unbegrenzt viele Teammitglieder',
            'team_tooltip' => 'Lade so viele Personen in dein Team ein, wie du willst, ohne Aufpreis. Lege fest, was jede Person darf, und gib Posts vor der Veröffentlichung frei.',
        ],
    ],

    'current_plan' => [
        'statuses' => [
            'active' => 'Aktiv',
            'trial' => 'Kostenloser Test',
            'cancelling' => 'Gekündigt',
            'past_due' => 'Überfällig',
        ],
        'change' => 'Tarif ändern',
        'subscribe' => 'Jetzt abonnieren',
        'trial_until' => 'Testphase bis :date',
        'cancelled' => 'Gekündigt, endet am :date',
        'discount_until' => ':discount Rabatt bis :date',
        'discount_forever' => ':discount Rabatt auf jede Zahlung',
        'discount_once' => ':discount Rabatt auf deine nächste Zahlung',
    ],

    'subscription' => [
        'title' => 'Zahlungsmethoden',
        'default' => 'Standard',
        'description' => 'Aktualisiere deine Karte oder Rechnungsdaten bei Stripe.',
        'no_payment_method' => 'Noch keine Zahlungsmethode hinterlegt.',
        'expires_on' => 'Läuft ab :date',
        'manage_stripe' => 'Bei Stripe verwalten',
    ],

    'tabs' => [
        'plan' => 'Tarif',
        'payments' => 'Zahlungen',
        'balance' => 'Guthaben',
    ],

    'payments' => [
        'columns' => [
            'date' => 'Datum',
            'type' => 'Art',
            'amount' => 'Betrag',
            'status' => 'Status',
        ],
        'kinds' => [
            'subscription' => 'Abonnement',
            'wallet' => 'Guthabenaufladung',
        ],
        'empty_title' => 'Noch keine Zahlungen',
        'empty_description' => 'Deine Zahlungen erscheinen hier nach der ersten.',
        'paid' => 'Bezahlt',
        'view' => 'Rechnung ansehen',
        'invoice_unavailable' => 'Die Rechnung konnte nicht geöffnet werden. Versuche es erneut.',
    ],

    'flash' => [
        'plan_changed' => 'Du nutzt jetzt den Tarif :plan.',
        'cannot_manage' => 'Nur der Kontoinhaber kann die Abrechnung verwalten.',
        'too_many_workspaces' => 'Du hast :count Workspaces. Dieser Tarif umfasst :limit — lösche die überzähligen, bevor du wechselst.',
        'subscription_required' => 'Für die Nutzung der KI-Funktionen ist ein aktives Abonnement erforderlich.',
    ],

    'processing' => [
        'page_title' => 'Wird verarbeitet...',
        'title' => 'Dein Abonnement wird verarbeitet',
        'description' => 'Bitte warte, während wir dein Konto einrichten. Das dauert nur einen Moment.',
    ],
    'wallet' => [
        'subscription_required' => 'Du hast noch kein Abo. Um Guthaben aufzuladen, schließe zuerst ein Abo ab.',
        'subscribe' => 'Jetzt abonnieren',
        'checkout_item' => 'TryPost-Guthaben: :amount US$',
        'balance' => [
            'title' => 'Aktuelles Guthaben',
            'description' => 'Bezahlt deine Beiträge und Insights auf X.',
        ],
        'add_funds' => [
            'button' => 'Guthaben aufladen',
            'description' => 'Wähle einen Betrag von :min bis :max.',
            'custom' => 'Anderer Betrag',
            'submit' => ':amount aufladen',
            'rate_unavailable' => 'Der Preis in deiner Währung konnte nicht geladen werden. Versuche es erneut.',
        ],
        'validation' => [
            'amount' => 'Wähle einen Betrag von :min bis :max.',
            'threshold_required' => 'Gib das Guthaben ein, ab dem aufgeladen wird.',
            'threshold' => 'Gib ein Guthaben von :min bis :max ein.',
            'monthly_limit' => 'Gib ein Monatslimit von höchstens :max ein.',
            'monthly_limit_below_amount' => 'Das Monatslimit muss mindestens so hoch sein wie der Aufladebetrag.',
        ],
        'auto_top_up' => [
            'needs_card' => 'Du hast noch keine Karte gespeichert. Um die automatische Aufladung einzuschalten, lade einmal Guthaben mit deiner Karte auf.',
            'title' => 'Automatische Aufladung',
            'description' => 'Wir belasten deine Karte, wenn dein Guthaben knapp wird, damit deine Beiträge auf X weiter erscheinen.',
            'enabled' => 'Automatisch aufladen',
            'threshold' => 'Guthaben unter',
            'amount' => 'Aufladen',
            'monthly_limit' => 'Monatliches Limit',
            'monthly_limit_help' => 'Leer lassen für kein Limit.',
            'save' => 'Speichern',
            'off' => 'Die automatische Aufladung ist aus.',
            'rule' => 'Fällt dein Guthaben unter :threshold, laden wir :amount von deiner Karte auf.',
            'rule_limit' => 'Bis zu :limit pro Monat.',
            'failed' => 'Deine letzte automatische Aufladung ist nicht durchgegangen, deshalb haben wir sie ausgeschaltet. Prüfe deine Karte oder lade mit einer anderen auf und speichere dann, um sie wieder einzuschalten.',
        ],
    ],
    'channels' => [
        'dialog' => [
            'add_title' => 'Kanal zu deinem Tarif hinzufügen',
            'move_title' => 'Zum Tarif mit Preis pro Kanal wechseln',
            'add_description' => 'Dein Tarif enthält :included Kanäle. Mit diesem hast du :count, für :monthly im Monat.',
            'move_description' => 'Dein Tarif umfasst bis zu :included Kanäle. Um mehr zu verbinden, wechselst du zum Tarif mit Preis pro Kanal: :count Kanäle für :monthly im Monat.',
            'due_now' => 'Du zahlst heute :amount für den Rest dieses Zeitraums.',
            'load_failed' => 'Der neue Preis konnte nicht geladen werden. Versuch es noch einmal.',
            'retry' => 'Erneut versuchen',
            'add_confirm' => 'Hinzufügen und zahlen',
            'move_confirm' => 'Tarif wechseln',
        ],
        'errors' => [
            'charge_refused' => 'Deine Karte wurde abgelehnt, daher wurde der Kanal nicht verbunden. Aktualisiere deine Karte unter Abrechnung und versuch es noch einmal.',
            'owner_must_add' => 'Dein Tarif hat keinen Platz für einen weiteren Kanal. Um mehr zu verbinden, muss :owner ihn verbinden.',
            'past_due' => 'Deine letzte Zahlung ist fehlgeschlagen, daher kannst du noch keine Kanäle hinzufügen. Aktualisiere deine Karte unter Abrechnung und versuch es noch einmal.',
            'subscribe' => 'Um Kanäle zu verbinden, schließ zuerst einen Tarif ab.',
        ],
    ],
];
