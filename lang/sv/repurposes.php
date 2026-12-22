<?php

declare(strict_types=1);

return [
    'title' => 'Återanvänd',
    'new' => 'Ny återanvändning',

    'flow' => [
        'no_source' => 'Inget källkonto',
        'no_destinations' => 'Ingen destination ännu',
    ],

    'publish_mode' => [
        'title' => 'Publicering',

        'description' => 'Vad som händer när ett nytt inlägg dyker upp.',
    ],

    'publish_modes' => [
        'publish' => 'Publicera automatiskt',

        'publish_hint' => 'Varje nytt inlägg schemaläggs så snart det upptäcks.',

        'draft' => 'Skapa som utkast',

        'draft_hint' => 'Varje nytt inlägg blir ett utkast här som du kan granska och publicera.',
    ],

    'formats' => [
        'reel' => 'Reels',
        'video' => 'Videor',
        'story' => 'Stories',
    ],

    'source' => [
        'title' => 'Källa',
        'description' => 'TryPost bevakar det här kontot efter nya inlägg i formatet nedan.',
        'watch_label' => 'Bevaka',
        'watch_description' => 'Den typ av inlägg som startar en vidarepublicering.',
        'needs_reconnect' => 'Behöver återanslutas',
    ],

    'summary' => [
        'sentence' => 'Varje ny :format du publicerar på :source återpubliceras till :destinations.',
        'no_destinations' => 'Varje ny :format du publicerar på :source väntar på en destination.',
        'no_source' => 'Den här återanvändningen saknar källkonto. Välj ett för att starta den igen.',
    ],

    'empty' => [
        'title' => 'Ingen återanvändning konfigurerad ännu',
        'description' => 'TryPost bevakar kontot du väljer och återpublicerar varje nytt inlägg till nätverken du anger.',
    ],

    'table' => [
        'published' => 'Återpublicerade',
        'last_polled' => 'Senast kontrollerad',
    ],

    'status' => [
        'draft' => 'Utkast',
        'active' => 'Aktiv',
        'paused' => 'Pausad',
        'disabled' => 'Inaktiverad',
    ],

    'create' => [
        'title' => 'Ny återanvändning',
        'description' => 'Välj vilket konto TryPost ska bevaka. Du väljer destinationerna i nästa steg.',
        'source_label' => 'Källkonto',
        'source_placeholder' => 'Välj ett konto',
        'source_search' => 'Sök konton',
        'source_empty' => 'Inget konto hittades.',
        'no_accounts' => 'Anslut ett Instagram- eller Facebook-konto först. Endast dessa kan vara källa, eftersom de är de enda nätverken som låter oss ladda ner videon.',
        'submit' => 'Skapa',
        'connect' => 'Anslut ett konto',
    ],

    'show' => [
        'title' => 'Återanvänd',
        'saving' => 'Sparar...',
        'saved' => 'Sparat',
    ],

    'tabs' => [
        'configuration' => 'Konfiguration',
        'activity' => 'Aktivitet',
        'settings' => 'Inställningar',
    ],

    'destinations' => [
        'title' => 'Destinationer',
        'description' => 'Välj vilka konton som tar emot innehållet. Varje konto publicerar i det format du väljer.',
        'hint' => 'Inläggstexter anpassas per nätverk endast när de överskrider nätverkets gräns.',
        'none_available' => 'Inget annat konto är anslutet i den här arbetsytan ännu.',
        'publish_as' => 'Publicera som',
    ],

    'status_card' => [
        'title' => 'Status',
        'activate' => 'Aktivera',
        'pause' => 'Pausa',
        'resume' => 'Återuppta',
        'disable' => 'Inaktivera',
        'watermark' => 'Bevakar sedan',
        'last_polled' => 'Senast kontrollerad',
        'draft_hint' => 'Välj minst en destination och aktivera sedan. Endast inlägg som publiceras efter aktiveringen återpubliceras.',
        'active_hint' => 'TryPost kontrollerar det här kontot regelbundet och återpublicerar varje nytt inlägg.',
        'paused_hint' => 'Kontrollerna är pausade. När du återupptar tar det vid där det slutade, så inget som publicerats under tiden går förlorat.',
        'disabled_hint' => 'Avstängd. Om du aktiverar igen börjar bevakningen på nytt: det du publicerade medan den var avstängd lämnas orört.',
    ],

    'items' => [
        'source' => 'Original',
        'published_at' => 'Publicerat',
        'status' => 'Status',
        'detail' => 'Detalj',
        'posts' => 'Återpublicerat till',
        'view_original' => 'Visa original',
        'original_from' => 'original från :date',
        'empty' => [
            'title' => 'Inget ännu',
            'description' => 'Inlägg som det här kontot publicerar utanför TryPost visas här.',
        ],
        'open_post' => 'Öppna inlägg',
        'statuses' => [
            'pending' => 'I kö',
            'processing' => 'Bearbetar',
            'published' => 'Återpublicerat',
            'drafted' => 'Sparat som utkast',
            'skipped' => 'Överhoppat',
            'failed' => 'Misslyckades',
        ],
        'reasons' => [
            'published_via_trypost' => 'Redan publicerat via TryPost',
            'media_url_missing' => 'Nätverket delade ingen nedladdningsbar fil, oftast på grund av upphovsrättsskyddat ljud',
            'download_failed' => 'Det gick inte att ladda ner videon',
            'post_creation_failed' => 'Det gick inte att skapa inläggen',
            'no_usable_destinations' => 'Ingen destination var tillgänglig för publicering',
        ],
    ],

    'menu' => [
        'label' => 'Fler åtgärder',
    ],

    'danger' => [
        'title' => 'Ta bort den här återanvändningen',
        'description' => 'Kontrollerna stoppas omedelbart. Inlägg som redan skapats ligger kvar i din kalender.',
        'delete' => 'Ta bort återanvändning',
    ],

    'health' => [
        'stopped_itself' => 'Stoppades automatiskt — öppna för att se varför',
        'source_missing' => 'Återpubliceringen är pausad: den här återanvändningen saknar källkonto. Välj ett och återuppta den sedan.',
        'source_unusable' => 'Återpubliceringen är pausad: kontot som den här återanvändningen bevakar behöver återanslutas.',
        'no_destinations' => 'Återpubliceringen är pausad: ingen destination är tillgänglig. Lägg till en och återuppta den sedan.',
        'ready' => 'Problemet är löst. Återuppta den här återanvändningen för att börja återpublicera igen.',
    ],

    'errors' => [
        'source_already_used' => 'Det här kontot matar redan en annan återanvändning. Redigera den i stället.',
        'source_missing' => 'Välj ett konto att bevaka innan du startar den här återanvändningen.',
        'source_unusable' => 'Återanslut kontot som den här återanvändningen bevakar innan du startar den.',
        'destinations_required' => 'Välj minst en destination innan du aktiverar.',
        'destination_needs_video' => 'Det formatet kan inte innehålla video.',
        'destination_not_supported' => 'Google Business kan inte vara en destination: inlägg där stöder inte video.',
        'only_paused_resumes' => 'Endast en pausad återanvändning kan återupptas.',
        'only_active_pauses' => 'Endast en aktiv återanvändning kan pausas.',
        'only_running_disables' => 'Endast en aktiv återanvändning kan stängas av.',
        'only_idle_activates' => 'Endast ett utkast eller en avstängd återanvändning kan aktiveras.',
        'destination_unavailable' => 'Det destinationskontot är inte längre tillgängligt.',
        'destination_is_source' => 'Den destinationen är samma konto som den här återanvändningen bevakar.',
        'source_unavailable' => 'Det källkontot är inte längre tillgängligt.',
        'action_failed' => 'Något gick fel. Kontrollera formuläret och försök igen.',
    ],
];
