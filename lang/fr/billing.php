<?php

declare(strict_types=1);

return [
    'title' => 'Facturation',

    'past_due_notice' => [
        'title' => 'Paiement en retard',
        'description' => 'Mettez à jour votre moyen de paiement pour conserver votre abonnement actif.',
        'cta' => 'Mettre à jour le paiement',
    ],

    'subscribe' => [
        'billed_monthly' => 'Facturé mensuellement',
        'prices' => [
            'channels' => ['monthly' => '19 $'],
            'socials' => ['monthly' => '19 $', 'yearly_per_month' => '15,83 $', 'yearly' => '190 $'],
            'workspaces' => ['monthly' => '99 $', 'yearly_per_month' => '82,50 $', 'yearly' => '990 $'],
        ],
    ],

    'plans' => [
        'description' => 'Passez à une offre supérieure ou inférieure à tout moment.',
        'monthly' => 'Mensuel',
        'yearly' => 'Annuel',
        'save_two_months' => '2 mois offerts',
        'per_month' => '/mois',
        'per_year' => '/an',
        'workspaces_one' => 'Un espace de travail',
        'workspaces_unlimited' => 'Espaces de travail illimités',
        'workspaces_tooltip' => 'Un espace de travail correspond à une marque ou un client, séparé des autres : ses propres réseaux sociaux, signatures, libellés, statistiques, permissions des membres et connexion MCP.',
        'current' => 'Offre actuelle',
        'switch_to_yearly' => 'Passer à l’annuel',
        'switch_to_monthly' => 'Passer au mensuel',
        'select' => 'Choisir :plan',
        'upgrade' => 'Passer à :plan',
        'downgrade' => 'Revenir à :plan',
        'billed_yearly_total' => 'Facturé annuellement · :price (2 mois offerts)',
        'channels_tagline' => 'Ne payez que les comptes que vous connectez.',
        'socials_tagline' => 'Idéal pour les créateurs et petites marques.',
        'workspaces_tagline' => 'Idéal pour les agences et grandes entreprises.',
        'everything_included' => 'Tout est inclus',
        'features' => [
            'networks_all' => 'Tous les réseaux sociaux inclus',
            'networks_all_tooltip' => 'Publiez sur tous depuis un seul endroit.',
            'channels_included' => ':count comptes sociaux inclus',
            'channels_included_tooltip' => 'Besoin de plus ? Chaque compte en plus s’ajoute à votre prix mensuel, et vous voyez le nouveau prix avant de confirmer.',
            'channels_capped' => 'Jusqu’à :count comptes sociaux',
            'channels_capped_tooltip' => 'Votre forfait couvre jusqu’à :count comptes. Pour en connecter plus, vous passez au forfait facturé par compte.',
            'calendar' => 'Calendrier de contenu',
            'ideas' => 'Planification de contenu',
            'ideas_tooltip' => 'Notez vos idées, organisez-les au même endroit et transformez les meilleures en contenu quand vous voulez.',
            'calendar_tooltip' => 'Voyez tous vos posts planifiés et publiés au même endroit, par mois ou par semaine.',
            'ai' => 'Assistant IA de rédaction',
            'ai_tooltip' => 'Rédigez, réécrivez et ajustez le ton de vos posts avec l’IA, dans votre langue.',
            'mcp' => 'Utilisez TryPost depuis Claude ou ChatGPT',
            'mcp_tooltip' => 'Connectez Claude, ChatGPT ou une autre IA. Demandez-lui de créer et planifier des posts, remplir votre file, organiser vos idées et suivre votre croissance.',
            'repurpose' => 'Republication automatique de vidéos',
            'repurpose_tooltip' => 'Vous avez publié une vidéo sur Instagram ? TryPost la republie automatiquement sur TikTok, YouTube, Facebook et vos autres réseaux.',
            'analytics' => 'Statistiques avancées',
            'analytics_tooltip' => 'Voyez tous vos réseaux ensemble, comme vos abonnés au total, ou filtrez par réseau et par post. Vues, portée, j’aime, commentaires et plus, pour savoir ce qui marche.',
            'team' => 'Membres d’équipe illimités',
            'team_tooltip' => 'Invitez autant de personnes que vous voulez dans votre équipe, sans frais supplémentaires. Définissez ce que chacun peut faire et validez les posts avant publication.',
        ],
    ],

    'current_plan' => [
        'statuses' => [
            'active' => 'Active',
            'trial' => 'Essai gratuit',
            'cancelling' => 'Annulée',
            'past_due' => 'En retard',
        ],
        'change' => 'Changer d\'offre',
        'subscribe' => 'S\'abonner',
        'trial_until' => 'Essai jusqu\'au :date',
        'cancelled' => 'Annulé, se termine le :date',
        'discount_until' => ':discount de réduction jusqu\'au :date',
        'discount_forever' => ':discount de réduction sur chaque paiement',
        'discount_once' => ':discount de réduction sur votre prochain paiement',
    ],

    'subscription' => [
        'title' => 'Moyens de paiement',
        'default' => 'Par défaut',
        'description' => 'Mettez à jour votre carte ou vos informations de facturation sur Stripe.',
        'no_payment_method' => 'Aucun moyen de paiement enregistré pour le moment.',
        'expires_on' => 'Expire le :date',
        'manage_stripe' => 'Gérer sur Stripe',
    ],

    'tabs' => [
        'plan' => 'Offre',
        'payments' => 'Paiements',
        'balance' => 'Solde',
    ],

    'payments' => [
        'columns' => [
            'date' => 'Date',
            'type' => 'Type',
            'amount' => 'Montant',
            'status' => 'Statut',
        ],
        'kinds' => [
            'subscription' => 'Abonnement',
            'wallet' => 'Recharge du solde',
        ],
        'empty_title' => 'Aucun paiement pour l\'instant',
        'empty_description' => 'Vos paiements apparaîtront ici après le premier.',
        'paid' => 'Payée',
        'view' => 'Voir la facture',
        'invoice_unavailable' => 'Impossible d\'ouvrir cette facture. Réessayez.',
    ],

    'flash' => [
        'plan_changed' => 'Vous êtes maintenant sur le forfait :plan.',
        'cannot_manage' => 'Seul le propriétaire du compte peut gérer la facturation.',
        'too_many_workspaces' => 'Vous avez :count espaces de travail. Cette offre en inclut :limit — supprimez les extras avant de changer.',
        'subscription_required' => 'Un abonnement actif est requis pour utiliser les fonctionnalités d\'IA.',
    ],

    'processing' => [
        'page_title' => 'Traitement...',
        'title' => 'Traitement de votre abonnement',
        'description' => 'Veuillez patienter pendant que nous configurons votre compte. Cela ne prendra qu\'un instant.',
    ],
    'wallet' => [
        'subscription_required' => 'Vous n\'avez pas encore de forfait. Pour ajouter des fonds, abonnez-vous d\'abord.',
        'subscribe' => 'S\'abonner',
        'checkout_item' => 'Solde TryPost : :amount $ US',
        'balance' => [
            'title' => 'Solde actuel',
            'description' => 'Paie vos posts et vos Insights sur X.',
        ],
        'add_funds' => [
            'button' => 'Ajouter des fonds',
            'description' => 'Choisissez un montant de :min à :max.',
            'custom' => 'Autre montant',
            'submit' => 'Ajouter :amount',
            'rate_unavailable' => 'Impossible de charger le prix dans votre devise. Réessayez.',
        ],
        'validation' => [
            'amount' => 'Choisissez un montant de :min à :max.',
            'threshold_required' => 'Indiquez le solde auquel recharger.',
            'threshold' => 'Indiquez un solde de :min à :max.',
            'monthly_limit' => 'Indiquez une limite mensuelle de :max maximum.',
            'monthly_limit_below_amount' => 'La limite mensuelle doit être au moins égale au montant ajouté.',
        ],
        'auto_top_up' => [
            'needs_card' => 'Vous n\'avez pas encore enregistré de carte. Pour activer la recharge automatique, ajoutez des fonds une fois avec votre carte.',
            'title' => 'Recharge automatique',
            'description' => 'Nous débitons votre carte quand votre solde baisse, pour que vos posts sur X continuent de partir.',
            'enabled' => 'Recharger automatiquement',
            'threshold' => 'Quand le solde est sous',
            'amount' => 'Ajouter',
            'monthly_limit' => 'Limite mensuelle',
            'monthly_limit_help' => 'Laissez vide pour aucune limite.',
            'save' => 'Enregistrer',
            'off' => 'La recharge automatique est désactivée.',
            'rule' => 'Quand votre solde passe sous :threshold, nous ajoutons :amount depuis votre carte.',
            'rule_limit' => 'Jusqu\'à :limit par mois.',
            'failed' => 'Votre dernière recharge automatique n\'a pas abouti, nous l\'avons donc désactivée. Vérifiez votre carte ou ajoutez des fonds avec une autre, puis enregistrez pour la réactiver.',
        ],
    ],
    'channels' => [
        'dialog' => [
            'add_title' => 'Ajouter un canal à votre forfait',
            'move_title' => 'Passer au forfait facturé par canal',
            'add_description' => 'Votre forfait inclut :included canaux. Avec celui-ci, vous en aurez :count, pour :monthly par mois.',
            'move_description' => 'Votre forfait couvre jusqu’à :included canaux. Pour en connecter plus, vous passez au forfait facturé par canal : :count canaux pour :monthly par mois.',
            'due_now' => 'Vous payez :amount aujourd’hui pour le reste de cette période.',
            'load_failed' => 'Impossible de charger le nouveau prix. Réessayez.',
            'retry' => 'Réessayer',
            'add_confirm' => 'Ajouter et payer',
            'move_confirm' => 'Changer de forfait',
        ],
        'errors' => [
            'charge_refused' => 'Votre carte a été refusée, le canal n’a donc pas été connecté. Mettez à jour votre carte dans Facturation et réessayez.',
            'owner_must_add' => 'Votre forfait n’a plus de place pour un autre canal. Pour en connecter plus, :owner doit le connecter.',
            'past_due' => 'Votre dernier paiement a échoué, vous ne pouvez donc pas encore ajouter de canaux. Mettez à jour votre carte dans Facturation et réessayez.',
            'subscribe' => 'Pour connecter des canaux, abonnez-vous d’abord à un forfait.',
        ],
    ],
];
