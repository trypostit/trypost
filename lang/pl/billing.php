<?php

declare(strict_types=1);

return [
    'title' => 'Rozliczenia',

    'past_due_notice' => [
        'title' => 'Zaległa płatność',
        'description' => 'Zaktualizuj metodę płatności, aby utrzymać aktywną subskrypcję.',
        'cta' => 'Zaktualizuj płatność',
    ],

    'subscribe' => [
        'billed_monthly' => 'Rozliczane miesięcznie',
        'prices' => [
            'channels' => ['monthly' => '$19'],
            'socials' => ['monthly' => '$19', 'yearly_per_month' => '$15.83', 'yearly' => '$190'],
            'workspaces' => ['monthly' => '$99', 'yearly_per_month' => '$82.50', 'yearly' => '$990'],
        ],
    ],

    'plans' => [
        'description' => 'Zmień plan w dowolnym momencie.',
        'monthly' => 'Miesięcznie',
        'yearly' => 'Rocznie',
        'save_two_months' => '2 miesiące gratis',
        'per_month' => '/miesiąc',
        'per_year' => '/rok',
        'workspaces_one' => 'Jeden workspace',
        'workspaces_unlimited' => 'Nielimitowane workspace’y',
        'workspaces_tooltip' => 'Workspace to jedna marka lub klient, oddzielony od pozostałych: własne konta społecznościowe, podpisy, etykiety, analityka, uprawnienia członków i połączenie MCP.',
        'current' => 'Aktualny plan',
        'switch_to_yearly' => 'Przełącz na roczny',
        'switch_to_monthly' => 'Przełącz na miesięczny',
        'select' => 'Wybierz :plan',
        'upgrade' => 'Przejdź na :plan',
        'downgrade' => 'Zmień na :plan',
        'billed_yearly_total' => 'Rozliczane rocznie · :price (2 miesiące gratis)',
        'channels_tagline' => 'Płacisz tylko za podłączone konta.',
        'socials_tagline' => 'Dla twórców i małych marek.',
        'workspaces_tagline' => 'Dla agencji i większych firm.',
        'everything_included' => 'Wszystko w cenie',
        'features' => [
            'networks_all' => 'Wszystkie sieci społecznościowe w cenie',
            'networks_all_tooltip' => 'Publikuj we wszystkich z jednego miejsca.',
            'channels_included' => ':count kont w cenie',
            'channels_included_tooltip' => 'Potrzeba więcej? Każde dodatkowe konto zwiększa cenę miesięczną, a nową cenę widać przed potwierdzeniem.',
            'channels_capped' => 'Do :count kont społecznościowych',
            'channels_capped_tooltip' => 'Plan obejmuje do :count kont. Aby podłączyć więcej, trzeba przejść na plan rozliczany za konto.',
            'calendar' => 'Kalendarz treści',
            'ideas' => 'Planowanie treści',
            'ideas_tooltip' => 'Zapisuj pomysły, porządkuj je w jednym miejscu i zamieniaj najlepsze w treści, kiedy chcesz.',
            'calendar_tooltip' => 'Zobacz wszystkie zaplanowane i opublikowane posty w jednym miejscu, w widoku miesiąca lub tygodnia.',
            'ai' => 'Asystent AI do pisania',
            'ai_tooltip' => 'Pisz, przepisuj i dopasowuj ton postów z AI, w swoim języku.',
            'mcp' => 'Korzystaj z TryPost w Claude lub ChatGPT',
            'mcp_tooltip' => 'Połącz Claude, ChatGPT lub inną AI. Poproś o tworzenie i planowanie postów, wypełnianie kolejki, porządkowanie pomysłów i pokazanie wzrostu.',
            'repurpose' => 'Automatyczne ponowne publikowanie filmów',
            'repurpose_tooltip' => 'Opublikowałeś film na Instagramie? TryPost automatycznie publikuje go ponownie na TikToku, YouTube, Facebooku i w innych twoich sieciach.',
            'analytics' => 'Zaawansowana analityka',
            'analytics_tooltip' => 'Zobacz wszystkie sieci razem, np. łączną liczbę obserwujących, albo filtruj po sieci i poście. Wyświetlenia, zasięg, polubienia, komentarze i więcej – wiesz, co działa.',
            'team' => 'Nielimitowani członkowie zespołu',
            'team_tooltip' => 'Zaproś do zespołu tyle osób, ile chcesz, bez dodatkowych opłat. Ustal, co każda może robić, i zatwierdzaj posty przed publikacją.',
        ],
    ],

    'current_plan' => [
        'statuses' => [
            'active' => 'Aktywny',
            'trial' => 'Okres próbny',
            'cancelling' => 'Anulowany',
            'past_due' => 'Zaległy',
        ],
        'change' => 'Zmień plan',
        'subscribe' => 'Subskrybuj teraz',
        'trial_until' => 'Okres próbny do :date',
        'cancelled' => 'Anulowano, kończy się :date',
        'discount_until' => 'Rabat :discount do :date',
        'discount_forever' => 'Rabat :discount na każdą płatność',
        'discount_once' => 'Rabat :discount na następną płatność',
    ],

    'subscription' => [
        'title' => 'Metody płatności',
        'default' => 'Domyślna',
        'description' => 'Zaktualizuj kartę lub dane rozliczeniowe w Stripe.',
        'no_payment_method' => 'Brak zapisanej metody płatności.',
        'expires_on' => 'Wygasa :date',
        'manage_stripe' => 'Zarządzaj w Stripe',
    ],

    'tabs' => [
        'plan' => 'Plan',
        'payments' => 'Płatności',
        'balance' => 'Saldo',
    ],

    'payments' => [
        'columns' => [
            'date' => 'Data',
            'type' => 'Typ',
            'amount' => 'Kwota',
            'status' => 'Status',
        ],
        'kinds' => [
            'subscription' => 'Subskrypcja',
            'wallet' => 'Doładowanie',
        ],
        'empty_title' => 'Brak płatności',
        'empty_description' => 'Płatności pojawią się tutaj po pierwszej z nich.',
        'paid' => 'Opłacona',
        'view' => 'Zobacz fakturę',
        'invoice_unavailable' => 'Nie udało się otworzyć tej faktury. Spróbuj ponownie.',
    ],

    'flash' => [
        'plan_changed' => 'Korzystasz teraz z planu :plan.',
        'cannot_manage' => 'Tylko właściciel konta może zarządzać rozliczeniami.',
        'too_many_workspaces' => 'Masz :count workspace’ów. Ten plan obejmuje :limit — usuń nadmiar przed zmianą.',
        'subscription_required' => 'Aby korzystać z funkcji AI, wymagana jest aktywna subskrypcja.',
    ],

    'processing' => [
        'page_title' => 'Przetwarzanie...',
        'title' => 'Przetwarzanie Twojej subskrypcji',
        'description' => 'Poczekaj, aż skonfigurujemy Twoje konto. Zajmie to tylko chwilę.',
    ],
    'wallet' => [
        'subscription_required' => 'Nie masz jeszcze planu. Aby doładować saldo, najpierw wykup subskrypcję.',
        'subscribe' => 'Subskrybuj teraz',
        'checkout_item' => 'Saldo TryPost: :amount USD',
        'balance' => [
            'title' => 'Bieżące saldo',
            'description' => 'Opłaca Twoje posty na X oraz Insights.',
        ],
        'add_funds' => [
            'button' => 'Doładuj saldo',
            'description' => 'Wybierz kwotę od :min do :max.',
            'custom' => 'Inna kwota',
            'submit' => 'Doładuj :amount',
            'rate_unavailable' => 'Nie udało się wczytać ceny w Twojej walucie. Spróbuj ponownie.',
        ],
        'validation' => [
            'amount' => 'Wybierz kwotę od :min do :max.',
            'threshold_required' => 'Wpisz saldo, przy którym następuje doładowanie.',
            'threshold' => 'Wpisz saldo od :min do :max.',
            'monthly_limit' => 'Wpisz limit miesięczny do :max.',
            'monthly_limit_below_amount' => 'Limit miesięczny musi być co najmniej równy kwocie doładowania.',
        ],
        'auto_top_up' => [
            'needs_card' => 'Nie zapisano jeszcze karty. Aby włączyć automatyczne doładowanie, doładuj saldo raz swoją kartą.',
            'title' => 'Automatyczne doładowanie',
            'description' => 'Obciążamy Twoją kartę, gdy saldo się kończy, aby Twoje posty na X nadal się publikowały.',
            'enabled' => 'Doładowuj automatycznie',
            'threshold' => 'Gdy saldo jest poniżej',
            'amount' => 'Doładuj o',
            'monthly_limit' => 'Limit miesięczny',
            'monthly_limit_help' => 'Zostaw puste, aby nie ustawiać limitu.',
            'save' => 'Zapisz',
            'off' => 'Automatyczne doładowanie jest wyłączone.',
            'rule' => 'Gdy saldo spadnie poniżej :threshold, doładujemy :amount z Twojej karty.',
            'rule_limit' => 'Do :limit miesięcznie.',
            'failed' => 'Ostatnie automatyczne doładowanie nie powiodło się, więc je wyłączyliśmy. Sprawdź kartę lub doładuj saldo inną, a potem zapisz, aby włączyć je ponownie.',
        ],
    ],
    'channels' => [
        'dialog' => [
            'add_title' => 'Dodaj kanał do planu',
            'move_title' => 'Przejdź na plan rozliczany za kanał',
            'add_description' => 'Plan obejmuje kanały: :included. Z tym będzie ich :count, za :monthly miesięcznie.',
            'move_description' => 'Plan obejmuje maksymalnie :included kanałów. Aby podłączyć więcej, trzeba przejść na plan rozliczany za kanał: kanały: :count za :monthly miesięcznie.',
            'due_now' => 'Dziś płacisz :amount za resztę tego okresu.',
            'load_failed' => 'Nie udało się wczytać nowej ceny. Spróbuj ponownie.',
            'retry' => 'Spróbuj ponownie',
            'add_confirm' => 'Dodaj i zapłać',
            'move_confirm' => 'Zmień plan',
        ],
        'errors' => [
            'charge_refused' => 'Karta została odrzucona, więc kanał nie został podłączony. Zaktualizuj kartę w Rozliczeniach i spróbuj ponownie.',
            'owner_must_add' => 'W planie nie ma miejsca na kolejny kanał. Aby podłączyć więcej, musi to zrobić :owner.',
            'past_due' => 'Ostatnia płatność się nie powiodła, więc nie można jeszcze dodać kanałów. Zaktualizuj kartę w Rozliczeniach i spróbuj ponownie.',
            'subscribe' => 'Aby podłączać kanały, najpierw wykup plan.',
        ],
    ],
];
