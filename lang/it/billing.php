<?php

declare(strict_types=1);

return [
    'title' => 'Fatturazione',

    'past_due_notice' => [
        'title' => 'Pagamento scaduto',
        'description' => 'Aggiorna il tuo metodo di pagamento per mantenere attivo l\'abbonamento.',
        'cta' => 'Aggiorna pagamento',
    ],

    'subscribe' => [
        'billed_monthly' => 'Fatturazione mensile',
        'prices' => [
            'socials' => ['monthly' => '$19', 'yearly_per_month' => '$15.83', 'yearly' => '$190'],
            'workspaces' => ['monthly' => '$99', 'yearly_per_month' => '$82.50', 'yearly' => '$990'],
        ],
    ],

    'plans' => [
        'description' => 'Fai upgrade o downgrade in qualsiasi momento.',
        'monthly' => 'Mensile',
        'yearly' => 'Annuale',
        'save_two_months' => '2 mesi gratis',
        'per_month' => '/mese',
        'per_year' => '/anno',
        'workspaces_one' => 'Un workspace',
        'workspaces_unlimited' => 'Workspace illimitati',
        'workspaces_tooltip' => 'Un workspace è un brand o un cliente, separato dagli altri: con i propri account social, firme, etichette, analytics, permessi dei membri e connessione MCP.',
        'current' => 'Piano attuale',
        'switch_to_yearly' => 'Passa all’annuale',
        'switch_to_monthly' => 'Passa al mensile',
        'select' => 'Scegli :plan',
        'upgrade' => 'Fai upgrade a :plan',
        'downgrade' => 'Fai downgrade a :plan',
        'billed_yearly_total' => 'Fatturato annualmente · :price (2 mesi gratis)',
        'socials_tagline' => 'Ideale per creator e piccole marche.',
        'workspaces_tagline' => 'Ideale per agenzie e grandi attività.',
        'everything_included' => 'Tutto incluso',
        'features' => [
            'networks_all' => 'Tutti i social network inclusi',
            'networks_all_tooltip' => 'Pubblica su tutti da un unico posto.',
            'accounts_unlimited' => 'Account social illimitati',
            'accounts_unlimited_tooltip' => 'Collega tutti gli account che vuoi, anche più di uno dello stesso social. Tre Instagram, per esempio.',
            'calendar' => 'Calendario dei contenuti',
            'ideas' => 'Pianificazione dei contenuti',
            'ideas_tooltip' => 'Annota le tue idee, organizzale in un unico posto e trasforma le migliori in contenuti quando vuoi.',
            'calendar_tooltip' => 'Vedi tutti i post programmati e pubblicati in un unico posto, per mese o per settimana.',
            'ai' => 'Assistente IA per scrivere',
            'ai_tooltip' => 'Scrivi, riscrivi e regola il tono dei tuoi post con l’IA, nella tua lingua.',
            'mcp' => 'Usa TryPost da Claude o ChatGPT',
            'mcp_tooltip' => 'Collega Claude, ChatGPT o un’altra IA. Chiedile di creare e programmare post, riempire la coda, organizzare le idee e mostrarti la crescita.',
            'repurpose' => 'Ripubblicazione automatica dei video',
            'repurpose_tooltip' => 'Hai pubblicato un video su Instagram? TryPost lo ripubblica automaticamente su TikTok, YouTube, Facebook e sugli altri tuoi social.',
            'analytics' => 'Analisi avanzate',
            'analytics_tooltip' => 'Vedi tutti i tuoi social insieme, come i follower totali, o filtra per social e per post. Visualizzazioni, copertura, like, commenti e altro, per capire cosa funziona.',
            'team' => 'Membri del team illimitati',
            'team_tooltip' => 'Invita nel team tutte le persone che vuoi, senza costi extra. Decidi cosa può fare ciascuna e approva i post prima della pubblicazione.',
        ],
    ],

    'current_plan' => [
        'statuses' => [
            'active' => 'Attivo',
            'trial' => 'Prova gratuita',
            'cancelling' => 'Annullato',
            'past_due' => 'Scaduto',
        ],
        'change' => 'Cambia piano',
        'subscribe' => 'Abbonati ora',
        'trial_until' => 'Prova fino al :date',
        'cancelled' => 'Annullato, termina il :date',
        'discount_until' => ':discount di sconto fino al :date',
        'discount_forever' => ':discount di sconto su ogni pagamento',
        'discount_once' => ':discount di sconto sul prossimo pagamento',
    ],

    'subscription' => [
        'title' => 'Metodi di pagamento',
        'default' => 'Predefinito',
        'description' => 'Aggiorna la carta o i dati di fatturazione su Stripe.',
        'no_payment_method' => 'Nessun metodo di pagamento ancora registrato.',
        'expires_on' => 'Scade il :date',
        'manage_stripe' => 'Gestisci su Stripe',
    ],

    'tabs' => [
        'plan' => 'Piano',
        'invoices' => 'Fatture',
        'balance' => 'Saldo',
    ],

    'invoices' => [
        'columns' => [
            'date' => 'Data',
            'amount' => 'Importo',
            'status' => 'Stato',
        ],
        'empty_title' => 'Ancora nessuna fattura',
        'empty_description' => 'Le tue fatture appariranno qui dopo il primo pagamento.',
        'paid' => 'Pagata',
        'download' => 'Scarica fattura',
    ],

    'flash' => [
        'plan_changed' => 'Ora sei sul piano :plan.',
        'cannot_manage' => 'Solo il proprietario dell\'account può gestire la fatturazione.',
        'too_many_workspaces' => 'Hai :count workspace. Questo piano ne include :limit — elimina quelli extra prima di cambiare.',
        'subscription_required' => 'È richiesto un abbonamento attivo per usare le funzioni IA.',
    ],

    'processing' => [
        'page_title' => 'Elaborazione...',
        'title' => 'Elaborazione del tuo abbonamento',
        'description' => 'Attendi mentre configuriamo il tuo account. Ci vorrà solo un momento.',
    ],
    'wallet' => [
        'subscription_required' => 'Non hai ancora un abbonamento attivo. Per aggiungere credito per i tuoi post su X, abbonati al tuo piano.',
        'subscribe' => 'Abbonati ora',
        'banner' => [
            'owner_unsubscribed' => 'Il tuo credito è esaurito, quindi i tuoi post su X non possono uscire. Per aggiungere credito, abbonati prima.',
            'subscribe' => 'Abbonati ora',
            'owner' => 'Il tuo credito è esaurito, quindi i tuoi post su X non possono uscire.',
            'member' => 'Il credito è esaurito, quindi i post su X non possono uscire. :owner può aggiungere credito.',
            'add_funds' => 'Aggiungi credito',
        ],
        'checkout_item' => 'Saldo TryPost: :amount USD',
        'balance' => [
            'title' => 'Saldo attuale',
            'description' => 'Paga i tuoi post e le tue statistiche su X.',
        ],
        'add_funds' => [
            'button' => 'Aggiungi credito',
            'description' => 'Scegli un importo da :min a :max. Paghi con carta su Stripe.',
            'custom' => 'Altro importo',
            'submit' => 'Aggiungi :amount',
            'charge_in_reais' => 'Pagherai :amount.',
            'rate_unavailable' => 'Impossibile ottenere il tasso di cambio per addebitare in real. Riprova.',
        ],
        'validation' => [
            'amount' => 'Scegli un importo da :min a :max.',
            'threshold_required' => 'Inserisci il saldo che avvia la ricarica.',
            'threshold' => 'Inserisci un saldo da :min a :max.',
            'monthly_limit' => 'Inserisci un limite mensile fino a :max.',
            'monthly_limit_below_amount' => 'Il limite mensile deve essere almeno pari all\'importo che aggiungi.',
        ],
        'auto_top_up' => [
            'needs_card' => 'Non hai ancora salvato una carta. Per attivare la ricarica automatica, aggiungi credito una volta con la tua carta.',
            'title' => 'Ricarica automatica',
            'description' => 'Aggiunge credito dalla tua carta quando il saldo è basso, così i tuoi post su X continuano a uscire.',
            'enabled' => 'Ricarica automaticamente',
            'threshold' => 'Quando il saldo scende sotto',
            'amount' => 'Aggiungi',
            'monthly_limit' => 'Limite mensile',
            'monthly_limit_help' => 'Lascia vuoto per nessun limite.',
            'save' => 'Salva',
            'rule' => 'Quando il saldo scende sotto :threshold, vengono aggiunti :amount dalla tua carta.',
            'rule_limit' => 'Fino a :limit al mese.',
            'failed' => 'L\'ultima ricarica automatica non è andata a buon fine, quindi la ricarica automatica è disattivata. Per riattivarla, controlla la tua carta o aggiungi credito con un\'altra e salva di nuovo queste impostazioni.',
        ],
        'ledger' => [
            'title' => 'Attività',
            'columns' => [
                'date' => 'Data',
                'description' => 'Descrizione',
                'amount' => 'Importo',
                'balance' => 'Saldo',
            ],
            'empty_title' => 'Ancora nessuna attività',
            'empty_description' => 'Qui compaiono il credito che aggiungi e quanto spendi su X.',
            'quantity' => ':description × :count',
        ],
        'types' => [
            'top_up' => 'Credito aggiunto',
            'auto_top_up' => 'Ricarica automatica',
            'charge' => 'Addebito',
            'refund' => 'Rimborso',
            'refund_of' => 'Rimborso: :operation',
            'adjustment' => 'Rettifica',
            'card_refund' => 'Rimborso su carta',
            'refund_canceled' => 'Rimborso annullato',
            'chargeback' => 'Chargeback',
        ],
        'operations' => [
            'x_post_create' => 'Post su X',
            'x_post_create_with_url' => 'Post con link su X',
            'x_post_read' => 'Statistiche dei post da X',
            'x_user_read' => 'Statistiche del profilo da X',
            'x_media_metadata_create' => 'Testo alternativo su X',
        ],
    ],
];
