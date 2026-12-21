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
            'channels' => ['monthly' => '$19'],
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
        'channels_tagline' => 'Paghi solo gli account che colleghi.',
        'socials_tagline' => 'Ideale per creator e piccole marche.',
        'workspaces_tagline' => 'Ideale per agenzie e grandi attività.',
        'everything_included' => 'Tutto incluso',
        'features' => [
            'networks_all' => 'Tutti i social network inclusi',
            'networks_all_tooltip' => 'Pubblica su tutti da un unico posto.',
            'channels_included' => ':count account social inclusi',
            'channels_included_tooltip' => 'Te ne servono di più? Ogni account in più si aggiunge al prezzo mensile, e vedi il nuovo prezzo prima di confermare.',
            'channels_capped' => 'Fino a :count account social',
            'channels_capped_tooltip' => 'Il tuo piano copre fino a :count account. Per collegarne altri, passi al piano con prezzo per account.',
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
        'payments' => 'Pagamenti',
        'balance' => 'Saldo',
    ],

    'payments' => [
        'columns' => [
            'date' => 'Data',
            'type' => 'Tipo',
            'amount' => 'Importo',
            'status' => 'Stato',
        ],
        'kinds' => [
            'subscription' => 'Abbonamento',
            'wallet' => 'Ricarica del credito',
        ],
        'empty_title' => 'Ancora nessun pagamento',
        'empty_description' => 'I tuoi pagamenti appariranno qui dopo il primo.',
        'paid' => 'Pagata',
        'view' => 'Vedi fattura',
        'invoice_unavailable' => 'Impossibile aprire questa fattura. Riprova.',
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
        'subscription_required' => 'Non hai ancora un piano. Per aggiungere credito, abbonati prima.',
        'subscribe' => 'Abbonati ora',
        'checkout_item' => 'Saldo TryPost: :amount USD',
        'balance' => [
            'title' => 'Saldo attuale',
            'description' => 'Paga i tuoi post e gli Insights su X.',
        ],
        'add_funds' => [
            'button' => 'Aggiungi credito',
            'description' => 'Scegli un importo da :min a :max.',
            'custom' => 'Altro importo',
            'submit' => 'Aggiungi :amount',
            'rate_unavailable' => 'Impossibile caricare il prezzo nella tua valuta. Riprova.',
        ],
        'validation' => [
            'amount' => 'Scegli un importo da :min a :max.',
            'threshold_required' => 'Inserisci il saldo a cui ricaricare.',
            'threshold' => 'Inserisci un saldo da :min a :max.',
            'monthly_limit' => 'Inserisci un limite mensile fino a :max.',
            'monthly_limit_below_amount' => 'Il limite mensile deve essere almeno pari all\'importo che aggiungi.',
        ],
        'auto_top_up' => [
            'needs_card' => 'Non hai ancora salvato una carta. Per attivare la ricarica automatica, aggiungi credito una volta con la tua carta.',
            'title' => 'Ricarica automatica',
            'description' => 'Addebitiamo la tua carta quando il saldo è basso, così i tuoi post su X continuano a uscire.',
            'enabled' => 'Ricarica automaticamente',
            'threshold' => 'Quando il saldo è sotto',
            'amount' => 'Aggiungi',
            'monthly_limit' => 'Limite mensile',
            'monthly_limit_help' => 'Lascia vuoto per nessun limite.',
            'save' => 'Salva',
            'off' => 'La ricarica automatica è disattivata.',
            'rule' => 'Quando il saldo scende sotto :threshold, aggiungiamo :amount dalla tua carta.',
            'rule_limit' => 'Fino a :limit al mese.',
            'failed' => 'La tua ultima ricarica automatica non è andata a buon fine, quindi l\'abbiamo disattivata. Controlla la carta o aggiungi credito con un\'altra, poi salva per riattivarla.',
        ],
    ],
    'channels' => [
        'dialog' => [
            'add_title' => 'Aggiungi un canale al tuo piano',
            'move_title' => 'Passa al piano con prezzo per canale',
            'add_description' => 'Il tuo piano include :included canali. Con questo ne avrai :count, a :monthly al mese.',
            'move_description' => 'Il tuo piano copre fino a :included canali. Per collegarne altri, passi al piano con prezzo per canale: :count canali a :monthly al mese.',
            'due_now' => 'Paghi :amount oggi per il resto di questo periodo.',
            'load_failed' => 'Impossibile caricare il nuovo prezzo. Riprova.',
            'retry' => 'Riprova',
            'add_confirm' => 'Aggiungi e paga',
            'move_confirm' => 'Cambia piano',
        ],
        'errors' => [
            'charge_refused' => 'La tua carta è stata rifiutata, quindi il canale non è stato collegato. Aggiorna la carta in Fatturazione e riprova.',
            'owner_must_add' => 'Il tuo piano non ha spazio per un altro canale. Per collegarne altri, deve collegarlo :owner.',
            'past_due' => 'Il tuo ultimo pagamento non è andato a buon fine, quindi non puoi ancora aggiungere canali. Aggiorna la carta in Fatturazione e riprova.',
            'subscribe' => 'Per collegare canali, abbonati prima a un piano.',
        ],
    ],
];
