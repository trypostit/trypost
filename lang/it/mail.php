<?php

declare(strict_types=1);

return [

    'layout' => [
        'tagline' => 'Inviato dal team :brand',
        'manage_notifications' => 'Gestisci le notifiche',
        'signoff' => 'Cordiali saluti,',
        'team' => 'Il team di TryPost',
    ],

    'account_disconnected' => [
        'subject' => 'Il tuo account :platform in :workspace deve essere ricollegato',
        'title' => 'Il tuo account :platform deve essere ricollegato',
        'preview' => 'Ricollega il tuo account :platform in :workspace per continuare a pianificare i post.',
        'heading' => 'Account disconnesso',
        'intro' => 'Il seguente account è stato disconnesso dallo spazio di lavoro :workspace.',
        'reasons_title' => 'Può essere successo perché:',
        'reason_expired' => 'Il tuo token di accesso è scaduto',
        'reason_revoked' => 'Hai revocato l’accesso a TryPost',
        'reason_error' => 'Si è verificato un errore di autenticazione',
        'reconnect_cta' => 'Ricollega il tuo account per continuare a pianificare e pubblicare.',
        'button' => 'Ricollega account',
    ],

    'email_verification' => [
        'subject' => 'Verifica il tuo indirizzo email',
        'preview' => 'Verifica il tuo indirizzo email.',
        'greeting' => 'Ciao :name,',
        'body' => 'Conferma il tuo indirizzo email facendo clic sul pulsante qui sotto:',
        'button' => 'Verifica email',
        'ignore' => 'Se non hai creato un account, puoi ignorare questa email.',
    ],

    'inbox_activity' => [
        'subject' => '{1} :count persona ha commentato il tuo post su :network|[0,*] :count persone hanno commentato il tuo post su :network',
        'title' => 'Nuovi commenti al tuo post',
        'heading' => '{1} :count persona ha commentato il tuo post|[0,*] :count persone hanno commentato il tuo post',
        'subtitle' => 'Rispondi finché è fresco per mantenere viva la conversazione.',
        'published_at' => 'Pubblicato il :time (:timezone)',
        'post_without_text' => 'Post senza testo',
        'button' => 'Vedi i commenti',
        'review_subject_rated' => 'Nuova recensione :stars su :channel',
        'review_subject' => 'Nuova recensione su :channel',
        'review_title' => 'Nuova recensione',
        'review_heading_rated' => 'Nuova recensione :stars',
        'review_heading' => 'Nuova recensione',
        'review_subtitle' => 'Ringrazia o rispondi finché la recensione è recente.',
        'reviewed_at' => 'Recensione del :time (:timezone)',
        'review_without_text' => 'Valutazione senza testo',
        'review_button' => 'Vedi la recensione',
    ],

    'password_reset' => [
        'subject' => 'Reimposta la tua password',
        'preview' => 'Reimposta la tua password.',
        'greeting' => 'Ciao :name,',
        'body' => 'Abbiamo ricevuto una richiesta di reimpostazione della password. Fai clic sul pulsante per crearne una nuova:',
        'button' => 'Reimposta password',
        'expiry' => 'Questo link scade tra 60 minuti. Se non hai richiesto la reimpostazione, puoi ignorare questa email.',
    ],

    'post_at_risk' => [
        'subject' => '{1} :count post a rischio in :workspace|[0,*] :count post a rischio in :workspace',
        'title' => 'I post potrebbero non essere pubblicati',
        'heading' => 'I post potrebbero non essere pubblicati',
        'intro' => 'I seguenti account nello spazio di lavoro :workspace devono essere ricollegati prima che questi post pianificati possano essere pubblicati:',
        'posts_label' => '{1} :count post pianificato: :times (:timezone)|[0,*] :count post pianificati: :times (:timezone)',
        'reconnect_cta' => 'Ricollega subito questi account per non perdere i post pianificati.',
        'button' => 'Ricollega account',
    ],

    'post_note_added' => [
        'subject' => ':author ha aggiunto una nota a un post',
        'title' => 'Nuova nota da :author',
        'heading' => 'Nuova nota su un post',
        'body' => ':author ha aggiunto una nota a un post nel workspace :workspace.',
        'post_title' => 'Post',
        'post_without_text' => 'Questo post non ha ancora testo.',
        'button' => 'Vedi nota',
        'mention_everyone' => 'tutti',
        'mention_unknown' => 'sconosciuto',
    ],
    'post_note_mentioned' => [
        'subject' => ':author ti ha menzionato in una nota',
        'title' => ':author ti ha menzionato',
        'heading' => 'Sei stato menzionato in una nota',
        'body' => ':author ti ha menzionato in una nota su un post nel workspace :workspace.',
        'post_title' => 'Post',
        'post_without_text' => 'Questo post non ha ancora testo.',
        'button' => 'Vedi nota',
        'mention_everyone' => 'tutti',
        'mention_unknown' => 'sconosciuto',
    ],
    'post_approval_requested' => [
        'subject' => ':name ti ha chiesto di approvare un post',
        'title' => 'Un post richiede la tua approvazione',
        'preview' => ':name ha chiesto un\'approvazione in :workspace.',
        'heading' => 'Un post richiede la tua approvazione',
        'body' => ':name (:email) ha chiesto un\'approvazione nel workspace :workspace.',
        'channel' => 'Canale',
        'requested_time' => 'Orario richiesto',
        'next_queue_slot' => 'Prossimo slot della coda',
        'as_soon_as_approved' => 'Appena viene approvato',
        'post_without_text' => 'Questo post non ha ancora testo.',
        'button' => 'Vedi i post in attesa di approvazione',
    ],

    'post_approved' => [
        'subject' => ':name ha approvato il tuo post',
        'title' => 'Il tuo post è stato approvato',
        'preview' => ':name ha approvato il tuo post in :workspace.',
        'heading' => 'Il tuo post è stato approvato',
        'body' => ':name ha approvato il tuo post nel workspace :workspace.',
        'channel' => 'Canale',
        'goes_out' => 'Verrà pubblicato',
        'channel_time' => ':channel: :time',
        'publishing_now' => 'Pubblicazione in corso',
        'button' => 'Vedi nella coda',
    ],

    'post_rejected' => [
        'subject' => ':name non ha approvato il tuo post',
        'title' => 'Il tuo post non è stato approvato',
        'preview' => ':name ha riportato il tuo post nelle bozze.',
        'heading' => 'Il tuo post non è stato approvato',
        'body' => ':name ha riportato il tuo post del workspace :workspace nelle bozze.',
        'channel' => 'Canale',
        'button' => 'Vedi nelle bozze',
    ],

    'post_preview' => [
        'no_text' => 'Post senza testo',
        'error' => 'Cosa è successo',
    ],

    'post_publish_failed' => [
        'subject' => 'La pubblicazione del tuo post in :workspace non è riuscita',
        'title' => 'La pubblicazione del tuo post non è riuscita',
        'preview' => 'La pubblicazione del tuo post non è riuscita',
        'heading' => 'La pubblicazione del tuo post non è riuscita',
        'body' => 'Non è stato possibile pubblicare il tuo post in :workspace.',
        'button' => 'Vedi post',
    ],

    'post_published' => [
        'subject' => 'Il tuo post è stato pubblicato in :workspace',
        'title' => 'Il tuo post è stato pubblicato',
        'preview' => 'Il tuo post è stato pubblicato correttamente.',
        'heading' => 'Il tuo post è stato pubblicato',
        'body' => 'Il tuo post nello spazio di lavoro :workspace è stato pubblicato correttamente.',
        'button' => 'Vedi sul social',
        'open_in_app' => 'Apri in TryPost',
    ],

    'webhook_paused' => [
        'subject' => 'Webhook in pausa: :endpoint',
        'title' => 'Webhook messo in pausa dopo errori ripetuti',
        'preview' => 'Abbiamo messo in pausa un webhook dopo 5 errori di consegna consecutivi.',
        'heading' => 'Webhook messo in pausa dopo errori ripetuti',
        'body' => 'Abbiamo messo in pausa un webhook dopo 5 errori di consegna consecutivi.',
        'next_steps' => 'Controlla l\'endpoint e riattivalo dalla pagina dei dettagli del webhook.',
        'button' => 'Vedi webhook',
    ],

    'workspace_connections_disconnected' => [
        'subject' => '{1} :count account deve essere ricollegato in :workspace|[0,*] :count account devono essere ricollegati in :workspace',
        'title' => 'Alcuni account devono essere ricollegati',
        'heading' => 'Alcuni account devono essere ricollegati',
        'intro' => 'I seguenti account social nel tuo workspace <strong>:workspace</strong> sono stati scollegati e devono essere ricollegati:',
        'reasons_title' => 'Questo potrebbe essere accaduto perché:',
        'reason_expired' => 'I token di accesso sono scaduti',
        'reason_revoked' => 'Hai revocato l\'accesso a TryPost sulla piattaforma',
        'reason_changed' => 'La piattaforma ha modificato i propri requisiti di autenticazione',
        'reconnect_cta' => 'Ricollega questi account per continuare a programmare e pubblicare i post.',
        'button' => 'Ricollega account',
    ],

    'workspace_invite' => [
        'subject' => 'Sei stato invitato a unirti a :workspace',
        'title' => 'Sei stato invitato a unirti a :workspace',
        'preview' => 'Sei stato invitato a unirti a :workspace',
        'heading' => 'Sei stato invitato!',
        'intro' => 'Sei stato invitato a collaborare nello spazio di lavoro <strong>:workspace</strong>.',
        'role' => 'Sei stato invitato come <strong>:role</strong>.',
        'roles' => ['admin' => 'Amministratore', 'member' => 'Membro', 'needs_approval' => 'Membro (i post richiedono approvazione)'],
        'button' => 'Accetta invito',
        'expiry' => 'Questo invito scade tra 7 giorni.',
    ],

    'wallet_topped_up' => [
        'subject' => 'Abbiamo aggiunto :amount al tuo saldo',
        'title' => 'Credito aggiunto',
        'heading' => 'Credito aggiunto',
        'intro' => 'Abbiamo aggiunto :amount al tuo saldo. Il tuo saldo ora è :balance.',
        'usage' => 'I tuoi post e gli Insights su X si pagano con questo saldo. Ogni addebito compare nella cronologia del saldo.',
        'button' => 'Vedi saldo',
    ],

    'wallet_auto_topped_up' => [
        'subject' => 'Abbiamo aggiunto :amount al tuo saldo in automatico',
        'title' => 'Saldo ricaricato in automatico',
        'heading' => 'Saldo ricaricato in automatico',
        'intro' => 'Il saldo era basso, quindi abbiamo addebitato la tua carta :card e aggiunto :amount. Il tuo saldo ora è :balance.',
        'month_total_with_limit' => 'Ricariche automatiche questo mese: :total su :limit.',
        'month_total' => 'Ricariche automatiche questo mese: :total.',
        'manage' => 'Puoi modificare o disattivare la ricarica automatica quando vuoi.',
        'button' => 'Modifica ricarica',
    ],

    'wallet_auto_top_up_failed' => [
        'subject' => 'Ricarica automatica non riuscita: aggiungi credito',
        'title' => 'Ricarica automatica non riuscita',
        'heading' => 'Ricarica automatica non riuscita',
        'intro' => 'Non siamo riusciti ad addebitare la tua carta per ricaricare il saldo, quindi la ricarica automatica ora è disattivata.',
        'balance' => 'Il tuo saldo è :balance. Quando finisce, i tuoi post e gli Insights su X si fermano.',
        'cta' => 'Aggiungi credito per farli proseguire, poi riattiva la ricarica automatica.',
        'button' => 'Aggiungi credito',
    ],

    'wallet_auto_top_up_limit_reached' => [
        'subject' => 'Ricarica automatica in pausa: limite mensile raggiunto',
        'title' => 'Limite mensile di ricarica raggiunto',
        'heading' => 'Limite mensile di ricarica raggiunto',
        'intro' => 'Le ricariche automatiche di questo mese arrivano a :total sul tuo limite di :limit, quindi la prossima ricarica da :amount lo supererebbe. Non addebiteremo di nuovo la tua carta fino al mese prossimo.',
        'balance' => 'Il tuo saldo è :balance. Quando finisce, i tuoi post e gli Insights su X si fermano.',
        'cta' => 'Aggiungi credito ora o alza il limite mensile nelle impostazioni di fatturazione.',
        'button' => 'Aggiungi credito',
    ],

    'wallet_low_balance' => [
        'subject' => 'Il tuo saldo è basso: :balance',
        'title' => 'Saldo basso',
        'heading' => 'Saldo basso',
        'intro' => 'Il tuo saldo è :balance. I tuoi post e gli Insights su X si pagano con questo saldo.',
        'cta' => 'Aggiungi credito prima che finisca, così i tuoi post e gli Insights su X continuano a funzionare.',
        'button' => 'Aggiungi credito',
    ],

    'wallet_posts_at_risk' => [
        'subject' => '{1} :count post programmato su X potrebbe non essere pubblicato|[0,*] :count post programmati su X potrebbero non essere pubblicati',
        'title' => 'I post programmati su X potrebbero non uscire',
        'heading' => 'I post programmati su X potrebbero non uscire',
        'intro' => 'Pubblicare i post su X programmati nelle prossime 24 ore costa :cost e il tuo saldo è :balance.',
        'posts_label' => '{1} :count post programmato: :times (:timezone)|[0,*] :count post programmati: :times (:timezone)',
        'cta' => 'Aggiungi credito per pubblicarli in orario.',
        'button' => 'Aggiungi credito',
    ],

    'wallet_posts_blocked' => [
        'subject' => '{1} :count post su X non è stato pubblicato: credito insufficiente|[0,*] :count post su X non sono stati pubblicati: credito insufficiente',
        'title' => 'Post su X non pubblicati',
        'heading' => 'Post su X non pubblicati',
        'intro' => '{1} Il tuo saldo è :balance e pubblicare questo post su X costa :cost, quindi non è stato pubblicato.|[0,*] Il tuo saldo è :balance e pubblicare questi post su X costa :cost, quindi non sono stati pubblicati.',
        'cta' => 'Aggiungi credito, poi apri ogni post e scegli Riprova.',
        'button' => 'Aggiungi credito',
    ],

];
