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
        'socials_tagline' => 'Ideal für Creator und kleine Marken.',
        'workspaces_tagline' => 'Ideal für Agenturen und größere Unternehmen.',
        'everything_included' => 'Alles inklusive',
        'features' => [
            'networks_all' => 'Alle sozialen Netzwerke inklusive',
            'networks_all_tooltip' => 'Poste überall von einem Ort aus.',
            'accounts_unlimited' => 'Unbegrenzt viele Konten',
            'accounts_unlimited_tooltip' => 'Verbinde so viele Konten, wie du willst, auch mehrere vom selben Netzwerk. Zum Beispiel drei Instagram-Konten.',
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
        'invoices' => 'Rechnungen',
        'balance' => 'Guthaben',
    ],

    'invoices' => [
        'columns' => [
            'date' => 'Datum',
            'amount' => 'Betrag',
            'status' => 'Status',
        ],
        'empty_title' => 'Noch keine Rechnungen',
        'empty_description' => 'Deine Rechnungen erscheinen hier nach deiner ersten Zahlung.',
        'paid' => 'Bezahlt',
        'download' => 'Rechnung herunterladen',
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
        'subscription_required' => 'Du hast noch kein aktives Abo. Um Guthaben für deine Beiträge auf X aufzuladen, schließe dein Abo ab.',
        'subscribe' => 'Jetzt abonnieren',
        'banner' => [
            'owner_unsubscribed' => 'Dein Guthaben ist aufgebraucht, deshalb können deine Beiträge auf X nicht erscheinen. Um Guthaben aufzuladen, schließe zuerst ein Abo ab.',
            'subscribe' => 'Jetzt abonnieren',
            'owner' => 'Dein Guthaben ist aufgebraucht, deshalb können deine Beiträge auf X nicht erscheinen.',
            'member' => 'Das Guthaben ist aufgebraucht, deshalb können Beiträge auf X nicht erscheinen. :owner kann Guthaben aufladen.',
            'add_funds' => 'Guthaben aufladen',
        ],
        'checkout_item' => 'TryPost-Guthaben: :amount US$',
        'balance' => [
            'title' => 'Aktuelles Guthaben',
            'description' => 'Bezahlt deine Beiträge und Statistiken auf X.',
        ],
        'add_funds' => [
            'button' => 'Guthaben aufladen',
            'description' => 'Wähle einen Betrag von :min bis :max. Du zahlst per Karte bei Stripe.',
            'custom' => 'Anderer Betrag',
            'submit' => ':amount aufladen',
            'charge_in_reais' => 'Du zahlst :amount.',
            'rate_unavailable' => 'Der Wechselkurs für die Zahlung in Real konnte nicht abgerufen werden. Versuche es erneut.',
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
            'description' => 'Lädt Guthaben von deiner Karte auf, wenn es knapp wird, damit deine Beiträge auf X weiter erscheinen.',
            'enabled' => 'Automatisch aufladen',
            'threshold' => 'Wenn das Guthaben unter',
            'amount' => 'Aufladen',
            'monthly_limit' => 'Monatliches Limit',
            'monthly_limit_help' => 'Leer lassen für kein Limit.',
            'save' => 'Speichern',
            'rule' => 'Fällt dein Guthaben unter :threshold, werden :amount von deiner Karte aufgeladen.',
            'rule_limit' => 'Bis zu :limit pro Monat.',
            'failed' => 'Die letzte automatische Aufladung ist nicht durchgegangen, deshalb ist die automatische Aufladung aus. Um sie wieder einzuschalten, prüfe deine Karte oder lade mit einer anderen auf und speichere diese Einstellungen erneut.',
        ],
        'ledger' => [
            'title' => 'Aktivität',
            'columns' => [
                'date' => 'Datum',
                'description' => 'Beschreibung',
                'amount' => 'Betrag',
                'balance' => 'Guthaben',
            ],
            'empty_title' => 'Noch keine Aktivität',
            'empty_description' => 'Hier siehst du, was du aufgeladen und auf X ausgegeben hast.',
            'quantity' => ':description × :count',
        ],
        'types' => [
            'top_up' => 'Guthaben aufgeladen',
            'auto_top_up' => 'Automatische Aufladung',
            'charge' => 'Abbuchung',
            'refund' => 'Erstattung',
            'refund_of' => 'Erstattung: :operation',
            'adjustment' => 'Korrektur',
            'card_refund' => 'Erstattung auf Karte',
            'refund_canceled' => 'Erstattung storniert',
            'chargeback' => 'Rückbuchung',
        ],
        'operations' => [
            'x_post_create' => 'Beitrag auf X',
            'x_post_create_with_url' => 'Beitrag mit Link auf X',
            'x_post_read' => 'Beitragsstatistiken von X',
            'x_user_read' => 'Profilstatistiken von X',
            'x_media_metadata_create' => 'Alt-Text auf X',
        ],
    ],
];
