<?php

declare(strict_types=1);

return [

    'layout' => [
        'tagline' => 'Wysłane przez zespół :brand',
        'manage_notifications' => 'Zarządzaj powiadomieniami',
        'signoff' => 'Pozdrawiamy,',
        'team' => 'Zespół TryPost',
    ],

    'account_disconnected' => [
        'subject' => 'Twoje konto :platform w :workspace wymaga ponownego połączenia',
        'title' => 'Twoje konto :platform wymaga ponownego połączenia',
        'preview' => 'Połącz ponownie konto :platform w :workspace, aby dalej planować posty.',
        'heading' => 'Konto rozłączone',
        'intro' => 'Poniższe konto zostało odłączone od przestrzeni roboczej :workspace.',
        'reasons_title' => 'Mogło się to stać, ponieważ:',
        'reason_expired' => 'Twój token dostępu wygasł',
        'reason_revoked' => 'Cofnięto dostęp dla TryPost',
        'reason_error' => 'Wystąpił błąd uwierzytelniania',
        'reconnect_cta' => 'Połącz konto ponownie, aby dalej planować i publikować posty.',
        'button' => 'Połącz konto ponownie',
    ],

    'email_verification' => [
        'subject' => 'Potwierdź swój adres e-mail',
        'preview' => 'Potwierdź swój adres e-mail.',
        'greeting' => 'Cześć :name,',
        'body' => 'Potwierdź swój adres e-mail, klikając przycisk poniżej:',
        'button' => 'Potwierdź e-mail',
        'ignore' => 'Jeśli nie zakładałeś konta, możesz zignorować tę wiadomość.',
    ],

    'inbox_activity' => [
        'subject' => ':count osoba skomentowała Twój post na :network|:count osoby skomentowały Twój post na :network|:count osób skomentowało Twój post na :network',
        'title' => 'Nowe komentarze pod Twoim postem',
        'heading' => ':count osoba skomentowała Twój post|:count osoby skomentowały Twój post|:count osób skomentowało Twój post',
        'subtitle' => 'Odpowiedz, póki temat jest świeży, żeby rozmowa trwała dalej.',
        'published_at' => 'Opublikowano :time (:timezone)',
        'post_without_text' => 'Post bez tekstu',
        'button' => 'Zobacz komentarze',
        'review_subject_rated' => 'Nowa opinia :stars o :channel',
        'review_subject' => 'Nowa opinia o :channel',
        'review_title' => 'Nowa opinia',
        'review_heading_rated' => 'Nowa opinia :stars',
        'review_heading' => 'Nowa opinia',
        'review_subtitle' => 'Podziękuj lub odpowiedz, póki opinia jest świeża.',
        'reviewed_at' => 'Opinia z :time (:timezone)',
        'review_without_text' => 'Ocena bez treści',
        'review_button' => 'Zobacz opinię',
    ],

    'password_reset' => [
        'subject' => 'Zresetuj hasło',
        'preview' => 'Zresetuj hasło.',
        'greeting' => 'Cześć :name,',
        'body' => 'Otrzymaliśmy prośbę o zresetowanie hasła. Kliknij przycisk, aby ustawić nowe:',
        'button' => 'Zresetuj hasło',
        'expiry' => 'Ten link wygasa za 60 minut. Jeśli nie prosiłeś o reset hasła, możesz zignorować tę wiadomość.',
    ],

    'post_at_risk' => [
        'subject' => ':count post jest zagrożony w :workspace|:count posty są zagrożone w :workspace|:count postów jest zagrożonych w :workspace',
        'title' => 'Posty mogą się nie opublikować',
        'heading' => 'Posty mogą się nie opublikować',
        'intro' => 'Poniższe konta w przestrzeni roboczej :workspace wymagają ponownego połączenia, zanim te zaplanowane posty będą mogły zostać opublikowane:',
        'posts_label' => ':count zaplanowany post: :times (:timezone)|:count zaplanowane posty: :times (:timezone)|:count zaplanowanych postów: :times (:timezone)',
        'reconnect_cta' => 'Połącz te konta ponownie już teraz, aby nie przegapić zaplanowanych postów.',
        'button' => 'Połącz konta ponownie',
    ],

    'post_note_added' => [
        'subject' => ':author dodał(a) notatkę do posta',
        'title' => 'Nowa notatka od :author',
        'heading' => 'Nowa notatka do posta',
        'body' => ':author dodał(a) notatkę do posta w przestrzeni roboczej :workspace.',
        'post_title' => 'Post',
        'post_without_text' => 'Ten post nie ma jeszcze tekstu.',
        'button' => 'Zobacz notatkę',
        'mention_everyone' => 'wszyscy',
        'mention_unknown' => 'nieznany',
    ],
    'post_note_mentioned' => [
        'subject' => ':author wspomniał(a) o Tobie w notatce',
        'title' => ':author wspomniał(a) o Tobie',
        'heading' => 'Wspomniano o Tobie w notatce',
        'body' => ':author wspomniał(a) o Tobie w notatce do posta w przestrzeni roboczej :workspace.',
        'post_title' => 'Post',
        'post_without_text' => 'Ten post nie ma jeszcze tekstu.',
        'button' => 'Zobacz notatkę',
        'mention_everyone' => 'wszyscy',
        'mention_unknown' => 'nieznany',
    ],
    'post_approval_requested' => [
        'subject' => ':name prosi o zatwierdzenie posta',
        'title' => 'Post czeka na Twoje zatwierdzenie',
        'preview' => ':name prosi o zatwierdzenie w :workspace.',
        'heading' => 'Post czeka na Twoje zatwierdzenie',
        'body' => ':name (:email) prosi o zatwierdzenie w przestrzeni roboczej :workspace.',
        'channel' => 'Kanał',
        'requested_time' => 'Wybrany czas',
        'next_queue_slot' => 'Następne miejsce w kolejce',
        'as_soon_as_approved' => 'Gdy tylko zostanie zatwierdzony',
        'post_without_text' => 'Ten post nie ma jeszcze tekstu.',
        'button' => 'Zobacz posty czekające na zatwierdzenie',
    ],

    'post_approved' => [
        'subject' => ':name zatwierdził(a) Twój post',
        'title' => 'Twój post został zatwierdzony',
        'preview' => ':name zatwierdził(a) Twój post w :workspace.',
        'heading' => 'Twój post został zatwierdzony',
        'body' => ':name zatwierdził(a) Twój post w przestrzeni roboczej :workspace.',
        'channel' => 'Kanał',
        'goes_out' => 'Zostanie opublikowany',
        'channel_time' => ':channel: :time',
        'publishing_now' => 'Publikowanie teraz',
        'button' => 'Zobacz w kolejce',
    ],

    'post_rejected' => [
        'subject' => ':name nie zatwierdził(a) Twojego posta',
        'title' => 'Twój post nie został zatwierdzony',
        'preview' => ':name przeniósł(a) Twój post z powrotem do wersji roboczych.',
        'heading' => 'Twój post nie został zatwierdzony',
        'body' => ':name przeniósł(a) Twój post w przestrzeni roboczej :workspace z powrotem do wersji roboczych.',
        'channel' => 'Kanał',
        'button' => 'Zobacz w wersjach roboczych',
    ],

    'post_preview' => [
        'no_text' => 'Post bez tekstu',
        'error' => 'Co się stało',
    ],

    'post_publish_failed' => [
        'subject' => 'Nie udało się opublikować posta w :workspace',
        'title' => 'Nie udało się opublikować posta',
        'preview' => 'Nie udało się opublikować posta',
        'heading' => 'Nie udało się opublikować posta',
        'body' => 'Nie udało się opublikować Twojego posta w :workspace.',
        'button' => 'Zobacz post',
    ],

    'post_published' => [
        'subject' => 'Twój post został opublikowany w :workspace',
        'title' => 'Twój post został opublikowany',
        'preview' => 'Twój post został opublikowany pomyślnie.',
        'heading' => 'Twój post został opublikowany',
        'body' => 'Twój post w przestrzeni roboczej :workspace został opublikowany pomyślnie.',
        'button' => 'Zobacz w serwisie',
        'open_in_app' => 'Otwórz w TryPost',
    ],

    'webhook_paused' => [
        'subject' => 'Webhook wstrzymany: :endpoint',
        'title' => 'Webhook wstrzymany po powtarzających się błędach',
        'preview' => 'Wstrzymaliśmy webhook po 5 kolejnych błędach dostarczenia.',
        'heading' => 'Webhook wstrzymany po powtarzających się błędach',
        'body' => 'Wstrzymaliśmy webhook po 5 kolejnych błędach dostarczenia.',
        'next_steps' => 'Sprawdź endpoint i włącz go ponownie na stronie szczegółów webhooka.',
        'button' => 'Zobacz webhook',
    ],

    'workspace_connections_disconnected' => [
        'subject' => ':count konto wymaga ponownego połączenia w przestrzeni roboczej :workspace|:count konta wymagają ponownego połączenia w przestrzeni roboczej :workspace|:count kont wymaga ponownego połączenia w przestrzeni roboczej :workspace',
        'title' => 'Konta wymagają ponownego połączenia',
        'heading' => 'Konta wymagają ponownego połączenia',
        'intro' => 'Następujące konta społecznościowe w Twojej przestrzeni roboczej <strong>:workspace</strong> zostały rozłączone i wymagają ponownego połączenia:',
        'reasons_title' => 'Mogło się to zdarzyć, ponieważ:',
        'reason_expired' => 'Tokeny dostępu wygasły',
        'reason_revoked' => 'Cofnąłeś dostęp do TryPost na danej platformie',
        'reason_changed' => 'Platforma zmieniła swoje wymagania dotyczące uwierzytelniania',
        'reconnect_cta' => 'Połącz te konta ponownie, aby kontynuować planowanie i publikowanie postów.',
        'button' => 'Połącz konta ponownie',
    ],

    'workspace_invite' => [
        'subject' => 'Zaproszono Cię do :workspace',
        'title' => 'Zaproszono Cię do :workspace',
        'preview' => 'Zaproszono Cię do :workspace',
        'heading' => 'Masz zaproszenie!',
        'intro' => 'Zaproszono Cię do współpracy w przestrzeni roboczej <strong>:workspace</strong>.',
        'role' => 'Zaproszono Cię jako <strong>:role</strong>.',
        'roles' => ['admin' => 'Administrator', 'member' => 'Członek', 'needs_approval' => 'Członek (posty wymagają zatwierdzenia)'],
        'button' => 'Przyjmij zaproszenie',
        'expiry' => 'To zaproszenie wygasa za 7 dni.',
    ],

    'wallet_topped_up' => [
        'subject' => 'Dodaliśmy :amount do Twojego salda',
        'title' => 'Środki dodane',
        'heading' => 'Środki dodane',
        'intro' => 'Dodaliśmy :amount do Twojego salda. Saldo wynosi teraz :balance.',
        'usage' => 'Posty i Insights na X są opłacane z tego salda. Każde obciążenie widać w historii salda.',
        'button' => 'Zobacz saldo',
    ],

    'wallet_auto_topped_up' => [
        'subject' => 'Automatycznie dodaliśmy :amount do Twojego salda',
        'title' => 'Saldo doładowane automatycznie',
        'heading' => 'Saldo doładowane automatycznie',
        'intro' => 'Saldo było niskie, więc obciążyliśmy kartę :card i dodaliśmy :amount. Saldo wynosi teraz :balance.',
        'month_total_with_limit' => 'Automatyczne doładowania w tym miesiącu: :total z :limit.',
        'month_total' => 'Automatyczne doładowania w tym miesiącu: :total.',
        'manage' => 'Automatyczne doładowanie możesz zmienić lub wyłączyć w dowolnej chwili.',
        'button' => 'Zmień doładowanie',
    ],

    'wallet_auto_top_up_failed' => [
        'subject' => 'Automatyczne doładowanie nie powiodło się: doładuj saldo',
        'title' => 'Automatyczne doładowanie nie powiodło się',
        'heading' => 'Automatyczne doładowanie nie powiodło się',
        'intro' => 'Nie udało się obciążyć karty, żeby doładować saldo, więc automatyczne doładowanie zostało wyłączone.',
        'balance' => 'Saldo wynosi :balance. Gdy się skończy, Twoje posty na X i Insights przestaną działać.',
        'cta' => 'Doładuj saldo, żeby działały dalej, a potem włącz automatyczne doładowanie ponownie.',
        'button' => 'Doładuj saldo',
    ],

    'wallet_auto_top_up_limit_reached' => [
        'subject' => 'Automatyczne doładowanie wstrzymane: osiągnięto limit miesięczny',
        'title' => 'Osiągnięto miesięczny limit doładowań',
        'heading' => 'Osiągnięto miesięczny limit doładowań',
        'intro' => 'Automatyczne doładowania w tym miesiącu wynoszą :total z limitu :limit, więc kolejne doładowanie o :amount by go przekroczyło. Następne obciążenie karty nastąpi dopiero w przyszłym miesiącu.',
        'balance' => 'Saldo wynosi :balance. Gdy się skończy, Twoje posty na X i Insights przestaną działać.',
        'cta' => 'Doładuj saldo teraz albo podnieś limit miesięczny w ustawieniach płatności.',
        'button' => 'Doładuj saldo',
    ],

    'wallet_low_balance' => [
        'subject' => 'Niskie saldo: :balance',
        'title' => 'Niskie saldo',
        'heading' => 'Niskie saldo',
        'intro' => 'Saldo wynosi :balance. Posty na X i Insights są z niego opłacane.',
        'cta' => 'Doładuj saldo, zanim się skończy, aby posty i Insights na X działały dalej.',
        'button' => 'Doładuj saldo',
    ],

    'wallet_posts_at_risk' => [
        'subject' => '{1} :count zaplanowany post na X może się nie opublikować|[0,*] Zaplanowane posty na X, które mogą się nie opublikować: :count',
        'title' => 'Zaplanowane posty na X mogą się nie opublikować',
        'heading' => 'Zaplanowane posty na X mogą się nie opublikować',
        'intro' => 'Opublikowanie postów na X zaplanowanych na najbliższe 24 godziny kosztuje :cost, a saldo wynosi :balance.',
        'posts_label' => '{1} :count zaplanowany post: :times (:timezone)|[0,*] Zaplanowane posty (:count): :times (:timezone)',
        'cta' => 'Doładuj saldo, żeby posty opublikowały się o czasie.',
        'button' => 'Doładuj saldo',
    ],

    'wallet_posts_blocked' => [
        'subject' => '{1} :count post na X nie został opublikowany: za mało środków|[0,*] Posty na X nie zostały opublikowane (:count): za mało środków',
        'title' => 'Posty na X nieopublikowane',
        'heading' => 'Posty na X nieopublikowane',
        'intro' => '{1} Saldo wynosi :balance, a publikacja tego posta na X kosztuje :cost, więc nie został opublikowany.|[0,*] Saldo wynosi :balance, a publikacja tych postów na X kosztuje :cost, więc nie zostały opublikowane.',
        'cta' => 'Doładuj saldo, potem otwórz każdy post i wybierz Ponów.',
        'button' => 'Doładuj saldo',
    ],

];
