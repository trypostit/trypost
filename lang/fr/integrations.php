<?php

declare(strict_types=1);

return [
    'title' => 'Intégrations',
    'description' => 'Connectez TryPost à vos IA et automatisations.',
    'setup' => 'Configuration',
    'examples' => 'Essayez',
    'examples_prompts' => 'Copiez l\'un de ces prompts pour commencer.',
    'examples_workflows' => 'Quelques workflows à créer.',
    'setup_guide' => 'Lire le guide de configuration',
    'manage_keys' => 'Gérer les clés',
    'key_admin_only' => 'Pour connecter :name, un admin du workspace doit générer cette clé.',
    'connected' => 'Connecté à ce workspace.',
    'see_connected' => 'Voir les apps connectées',
    'show_config' => 'Voir la configuration',
    'package' => 'Nom du paquet',
    'ai' => [
        'tagline' => 'Planifiez et publiez vos posts depuis :name.',
        'intro' => 'Demandez à :name de rédiger, programmer et publier vos posts, de vérifier ce qui est prévu et de voir les résultats de vos canaux.',
    ],
    'prompts' => [
        'week' => 'Quels posts ai-je programmés pour cette semaine ?',
        'draft' => 'Rédige un brouillon de post LinkedIn sur notre nouvelle fonctionnalité',
    ],
    'steps' => [
        'listed' => [
            'title' => 'Ouvrez TryPost dans :name',
            'description' => 'Sur la page de TryPost, cliquez sur Connecter.',
        ],
        'manual_chatgpt' => [
            'title' => 'Ajoutez TryPost comme connecteur',
            'description' => 'Activez le Developer mode dans ChatGPT, créez un connecteur et collez ces valeurs. ChatGPT doit pouvoir accéder à l\'adresse de votre TryPost en HTTPS public.',
        ],
        'manual_claude' => [
            'title' => 'Ajoutez TryPost comme connecteur',
            'description' => 'Ajoutez un connecteur personnalisé dans Claude et collez ces valeurs. Claude doit pouvoir accéder à l\'adresse de votre TryPost en HTTPS public.',
        ],
        'manual_mcp' => [
            'title' => 'Ajoutez TryPost à votre app',
            'description' => 'Ajoutez un serveur MCP dans votre app et collez le nom et l\'URL, ou la configuration.',
        ],
        'login' => [
            'title' => 'Connectez-vous à TryPost',
            'description' => 'Choisissez le workspace à utiliser et cliquez sur Autoriser.',
        ],
        'ask' => [
            'title' => 'Lancez une conversation',
            'description' => 'Demandez ce qu\'il vous faut avec vos mots.',
        ],
        'api_key' => [
            'title' => 'Générez une clé API',
            'description' => ':name l\'utilise pour accéder à ce workspace. Chaque clé fonctionne avec un seul workspace.',
        ],
        'n8n_node' => [
            'title' => 'Trouvez le nœud TryPost',
            'description' => 'Cherchez TryPost dans le panneau des nœuds de n8n. Si vous hébergez n8n, installez ce paquet dans Settings > Community Nodes.',
        ],
        'n8n_credential' => [
            'title' => 'Ajoutez votre identifiant',
            'description' => 'Créez un identifiant TryPost API et collez votre clé.',
        ],
        'n8n_credential_self_hosted' => [
            'title' => 'Ajoutez votre identifiant',
            'description' => 'Créez un identifiant TryPost API, collez votre clé et indiquez cette adresse dans Base URL.',
        ],
        'n8n_build' => [
            'title' => 'Créez votre workflow',
            'description' => 'Ajoutez le nœud TryPost, choisissez Post > Create et sélectionnez un canal.',
        ],
        'zapier_open' => [
            'title' => 'Ouvrez TryPost sur Zapier',
            'description' => 'Acceptez l\'invitation, puis créez un nouveau Zap avec TryPost.',
        ],
        'zapier_connection' => [
            'title' => 'Connectez votre compte',
            'description' => 'Quand Zapier la demande, collez votre clé.',
        ],
        'zapier_build' => [
            'title' => 'Créez votre Zap',
            'description' => 'Choisissez un déclencheur ou une action TryPost.',
        ],
    ],
    'n8n' => [
        'tagline' => 'Automatisez vos posts avec n8n.',
        'intro' => 'Créez, programmez et publiez des posts depuis n\'importe quel workflow n8n avec le nœud officiel TryPost. L\'AI Agent de n8n peut aussi s\'en servir comme outil.',
        'examples' => [
            'sheet' => 'Programmer chaque ligne d\'un calendrier éditorial Google Sheets à sa date',
            'rss' => 'Ajouter chaque nouvel article de votre blog à la file d\'un canal',
            'notion' => 'Transformer chaque nouvelle page Notion en brouillon de post',
            'agent' => 'Laisser un AI Agent rédiger des posts et les enregistrer en brouillon pour relecture par l\'équipe',
        ],
    ],
    'zapier' => [
        'tagline' => 'Automatisez vos posts avec Zapier.',
        'intro' => 'Créez des posts et des idées depuis les apps que vous utilisez déjà, et lancez un Zap quand un post est publié, échoue ou attend une approbation.',
        'examples' => [
            'sheet' => 'Programmer chaque ligne d\'un calendrier éditorial Google Sheets à sa date',
            'wordpress' => 'Ajouter chaque nouvel article WordPress à la file d\'un canal',
            'slack' => 'Envoyer un message Slack quand la publication d\'un post échoue',
            'trello' => 'Transformer une nouvelle carte Trello en idée dans TryPost',
        ],
    ],
    'mcp' => [
        'name' => 'Autres apps',
        'tagline' => 'Connectez n\'importe quelle app compatible MCP.',
        'intro' => 'Utilisez TryPost depuis Cursor, Codex, Grok et toute autre app compatible MCP.',
    ],
    'base_url' => 'Base URL',

    'media_source_popup' => [
        'title_success' => 'Design reçu',
        'title_error' => 'Une erreur est survenue',
        'closing' => 'Cette fenêtre va se fermer automatiquement.',
        'manual_close' => 'Vous pouvez fermer cette fenêtre.',
        'canva_return' => 'Votre design est en route vers TryPost.',
        'title_connected' => 'Connecté',
        'google_drive_ready' => 'Google Drive est connecté. Choisissez votre fichier dans TryPost.',
        'google_photos_opening' => 'Ouverture de Google Photos…',
    ],
];
