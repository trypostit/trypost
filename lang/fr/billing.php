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
        'socials_tagline' => 'Idéal pour les créateurs et petites marques.',
        'workspaces_tagline' => 'Idéal pour les agences et grandes entreprises.',
        'everything_included' => 'Tout est inclus',
        'features' => [
            'networks_all' => 'Tous les réseaux sociaux inclus',
            'networks_all_tooltip' => 'Publiez sur tous depuis un seul endroit.',
            'accounts_unlimited' => 'Comptes sociaux illimités',
            'accounts_unlimited_tooltip' => 'Connectez autant de comptes que vous voulez, même plusieurs du même réseau. Trois Instagram, par exemple.',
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
        'invoices' => 'Factures',
        'balance' => 'Solde',
    ],

    'invoices' => [
        'columns' => [
            'date' => 'Date',
            'amount' => 'Montant',
            'status' => 'Statut',
        ],
        'empty_title' => 'Aucune facture pour l\'instant',
        'empty_description' => 'Vos factures apparaîtront ici après votre premier paiement.',
        'paid' => 'Payée',
        'download' => 'Télécharger la facture',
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
        'subscription_required' => 'Vous n’avez pas encore d’abonnement actif. Pour ajouter des fonds pour vos posts sur X, abonnez-vous à votre forfait.',
        'subscribe' => 'S\'abonner',
        'banner' => [
            'owner_unsubscribed' => 'Votre solde est épuisé : vos posts sur X ne peuvent pas partir. Pour ajouter des fonds, abonnez-vous d’abord.',
            'subscribe' => 'S\'abonner',
            'owner' => 'Votre solde est épuisé : vos posts sur X ne peuvent pas partir.',
            'member' => 'Le solde est épuisé : les posts sur X ne peuvent pas partir. :owner peut ajouter des fonds.',
            'add_funds' => 'Ajouter des fonds',
        ],
        'checkout_item' => 'Solde TryPost : :amount $ US',
        'balance' => [
            'title' => 'Solde actuel',
            'description' => 'Paie vos publications et vos statistiques sur X.',
        ],
        'add_funds' => [
            'button' => 'Ajouter des fonds',
            'description' => 'Choisissez un montant de :min à :max. Vous payez par carte sur Stripe.',
            'custom' => 'Autre montant',
            'submit' => 'Ajouter :amount',
            'charge_in_reais' => 'Vous paierez :amount.',
            'rate_unavailable' => 'Impossible d\'obtenir le taux de change pour facturer en réaux. Réessayez.',
        ],
        'validation' => [
            'amount' => 'Choisissez un montant de :min à :max.',
            'threshold_required' => 'Indiquez le solde qui déclenche la recharge.',
            'threshold' => 'Indiquez un solde de :min à :max.',
            'monthly_limit' => 'Indiquez une limite mensuelle de :max maximum.',
            'monthly_limit_below_amount' => 'La limite mensuelle doit être au moins égale au montant ajouté.',
        ],
        'auto_top_up' => [
            'needs_card' => 'Vous n\'avez pas encore enregistré de carte. Pour activer la recharge automatique, ajoutez des fonds une fois avec votre carte.',
            'title' => 'Recharge automatique',
            'description' => 'Ajoute des fonds depuis votre carte quand le solde baisse, pour que vos publications sur X continuent de partir.',
            'enabled' => 'Recharger automatiquement',
            'threshold' => 'Quand le solde passe sous',
            'amount' => 'Ajouter',
            'monthly_limit' => 'Limite mensuelle',
            'monthly_limit_help' => 'Laissez vide pour aucune limite.',
            'save' => 'Enregistrer',
            'rule' => 'Quand votre solde passe sous :threshold, :amount est ajouté depuis votre carte.',
            'rule_limit' => 'Jusqu\'à :limit par mois.',
            'failed' => 'La dernière recharge automatique n\'a pas abouti, la recharge automatique est donc désactivée. Pour la réactiver, vérifiez votre carte ou ajoutez des fonds avec une autre, puis enregistrez à nouveau ces réglages.',
        ],
        'ledger' => [
            'title' => 'Activité',
            'columns' => [
                'date' => 'Date',
                'description' => 'Description',
                'amount' => 'Montant',
                'balance' => 'Solde',
            ],
            'empty_title' => 'Aucune activité pour l\'instant',
            'empty_description' => 'Les fonds ajoutés et vos dépenses sur X s\'affichent ici.',
            'quantity' => ':description × :count',
        ],
        'types' => [
            'top_up' => 'Fonds ajoutés',
            'auto_top_up' => 'Recharge automatique',
            'charge' => 'Débit',
            'refund' => 'Remboursement',
            'refund_of' => 'Remboursement : :operation',
            'adjustment' => 'Ajustement',
            'card_refund' => 'Remboursement sur carte',
            'refund_canceled' => 'Remboursement annulé',
            'chargeback' => 'Rétrofacturation',
        ],
        'operations' => [
            'x_post_create' => 'Publication sur X',
            'x_post_create_with_url' => 'Publication avec lien sur X',
            'x_post_read' => 'Statistiques de publications X',
            'x_user_read' => 'Statistiques de profil X',
            'x_media_metadata_create' => 'Texte alternatif sur X',
        ],
    ],
];
