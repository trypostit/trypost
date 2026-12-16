<?php

declare(strict_types=1);

return [

    'layout' => [
        'tagline' => 'Envoyé par l’équipe :brand',
        'manage_notifications' => 'Gérer les notifications',
        'signoff' => 'Cordialement,',
        'team' => 'L\'équipe TryPost',
    ],

    'account_disconnected' => [
        'subject' => 'Votre compte :platform dans :workspace doit être reconnecté',
        'title' => 'Votre compte :platform doit être reconnecté',
        'preview' => 'Reconnectez votre compte :platform dans :workspace pour continuer à planifier vos publications.',
        'heading' => 'Compte déconnecté',
        'intro' => 'Le compte ci-dessous a été déconnecté de l’espace de travail :workspace.',
        'reasons_title' => 'Cela peut être dû à :',
        'reason_expired' => 'Votre jeton d’accès a expiré',
        'reason_revoked' => 'Vous avez révoqué l’accès de TryPost',
        'reason_error' => 'Une erreur d’authentification est survenue',
        'reconnect_cta' => 'Reconnectez votre compte pour continuer à planifier et publier.',
        'button' => 'Reconnecter le compte',
    ],

    'email_verification' => [
        'subject' => 'Vérifiez votre adresse e-mail',
        'preview' => 'Veuillez vérifier votre adresse e-mail.',
        'greeting' => 'Bonjour :name,',
        'body' => 'Confirmez votre adresse e-mail en cliquant sur le bouton ci-dessous :',
        'button' => 'Vérifier mon e-mail',
        'ignore' => 'Si vous n’avez pas créé de compte, vous pouvez ignorer cet e-mail.',
    ],

    'inbox_activity' => [
        'subject' => '{1} :count personne a commenté votre publication :network|[0,*] :count personnes ont commenté votre publication :network',
        'title' => 'Nouveaux commentaires sur votre publication',
        'heading' => '{1} :count personne a commenté votre publication|[0,*] :count personnes ont commenté votre publication',
        'subtitle' => 'Répondez tant que c’est frais pour faire vivre la conversation.',
        'published_at' => 'Publiée le :time (:timezone)',
        'post_without_text' => 'Publication sans texte',
        'button' => 'Voir les commentaires',
        'review_subject_rated' => 'Nouvel avis :stars sur :channel',
        'review_subject' => 'Nouvel avis sur :channel',
        'review_title' => 'Nouvel avis',
        'review_heading_rated' => 'Nouvel avis :stars',
        'review_heading' => 'Nouvel avis',
        'review_subtitle' => 'Remerciez ou répondez tant que l’avis est récent.',
        'reviewed_at' => 'Avis du :time (:timezone)',
        'review_without_text' => 'Note sans avis écrit',
        'review_button' => 'Voir l’avis',
    ],

    'password_reset' => [
        'subject' => 'Réinitialisez votre mot de passe',
        'preview' => 'Réinitialisez votre mot de passe.',
        'greeting' => 'Bonjour :name,',
        'body' => 'Nous avons reçu une demande de réinitialisation de votre mot de passe. Cliquez sur le bouton pour en créer un nouveau :',
        'button' => 'Réinitialiser le mot de passe',
        'expiry' => 'Ce lien expire dans 60 minutes. Si vous n’êtes pas à l’origine de cette demande, vous pouvez ignorer cet e-mail.',
    ],

    'post_at_risk' => [
        'subject' => '{1} :count publication menacée dans :workspace|[0,*] :count publications menacées dans :workspace',
        'title' => 'Vos publications risquent d’échouer',
        'heading' => 'Vos publications risquent d’échouer',
        'intro' => 'Les comptes suivants de l’espace de travail :workspace doivent être reconnectés avant que ces publications planifiées puissent partir :',
        'posts_label' => '{1} :count publication planifiée : :times (:timezone)|[0,*] :count publications planifiées : :times (:timezone)',
        'reconnect_cta' => 'Reconnectez ces comptes dès maintenant pour ne pas manquer vos publications planifiées.',
        'button' => 'Reconnecter les comptes',
    ],

    'post_note_added' => [
        'subject' => ':author a ajouté une note à une publication',
        'title' => 'Nouvelle note de :author',
        'heading' => 'Nouvelle note sur une publication',
        'body' => ':author a ajouté une note à une publication dans l\'espace de travail :workspace.',
        'post_title' => 'Publication',
        'post_without_text' => 'Cette publication n\'a pas encore de texte.',
        'button' => 'Voir la note',
        'mention_everyone' => 'tous',
        'mention_unknown' => 'inconnu',
    ],
    'post_note_mentioned' => [
        'subject' => ':author vous a mentionné dans une note',
        'title' => ':author vous a mentionné',
        'heading' => 'Vous avez été mentionné dans une note',
        'body' => ':author vous a mentionné dans une note sur une publication de l\'espace de travail :workspace.',
        'post_title' => 'Publication',
        'post_without_text' => 'Cette publication n\'a pas encore de texte.',
        'button' => 'Voir la note',
        'mention_everyone' => 'tous',
        'mention_unknown' => 'inconnu',
    ],
    'post_approval_requested' => [
        'subject' => ':name vous demande d\'approuver une publication',
        'title' => 'Une publication attend votre approbation',
        'preview' => ':name demande une approbation dans :workspace.',
        'heading' => 'Une publication attend votre approbation',
        'body' => ':name (:email) demande une approbation dans l\'espace de travail :workspace.',
        'channel' => 'Canal',
        'requested_time' => 'Heure demandée',
        'next_queue_slot' => 'Prochain créneau de la file d\'attente',
        'as_soon_as_approved' => 'Dès son approbation',
        'post_without_text' => 'Cette publication n\'a pas encore de texte.',
        'button' => 'Voir les publications en attente d\'approbation',
    ],

    'post_approved' => [
        'subject' => ':name a approuvé votre publication',
        'title' => 'Votre publication a été approuvée',
        'preview' => ':name a approuvé votre publication dans :workspace.',
        'heading' => 'Votre publication a été approuvée',
        'body' => ':name a approuvé votre publication dans l\'espace de travail :workspace.',
        'channel' => 'Canal',
        'goes_out' => 'Publication prévue',
        'channel_time' => ':channel : :time',
        'publishing_now' => 'Publication en cours',
        'button' => 'Voir dans la file d\'attente',
    ],

    'post_rejected' => [
        'subject' => ':name n\'a pas approuvé votre publication',
        'title' => 'Votre publication n\'a pas été approuvée',
        'preview' => ':name a remis votre publication dans les brouillons.',
        'heading' => 'Votre publication n\'a pas été approuvée',
        'body' => ':name a remis votre publication de l\'espace de travail :workspace dans les brouillons.',
        'channel' => 'Canal',
        'button' => 'Voir dans les brouillons',
    ],

    'post_preview' => [
        'no_text' => 'Publication sans texte',
        'error' => 'Ce qui s’est passé',
    ],

    'post_publish_failed' => [
        'subject' => 'Votre publication a échoué dans :workspace',
        'title' => 'Votre publication a échoué',
        'preview' => 'Votre publication a échoué',
        'heading' => 'Votre publication a échoué',
        'body' => 'Nous n’avons pas pu publier votre post dans :workspace.',
        'button' => 'Voir la publication',
    ],

    'post_published' => [
        'subject' => 'Votre publication est en ligne dans :workspace',
        'title' => 'Votre publication est en ligne',
        'preview' => 'Votre publication a bien été publiée.',
        'heading' => 'Votre publication est en ligne',
        'body' => 'Votre publication dans l’espace de travail :workspace a bien été publiée.',
        'button' => 'Voir sur le réseau',
        'open_in_app' => 'Ouvrir dans TryPost',
    ],

    'webhook_paused' => [
        'subject' => 'Webhook en pause : :endpoint',
        'title' => 'Webhook mis en pause après des échecs répétés',
        'preview' => 'Nous avons mis un webhook en pause après 5 échecs de livraison consécutifs.',
        'heading' => 'Webhook mis en pause après des échecs répétés',
        'body' => 'Nous avons mis un webhook en pause après 5 échecs de livraison consécutifs.',
        'next_steps' => 'Vérifiez l\'endpoint et réactivez-le depuis la page de détails du webhook.',
        'button' => 'Voir le webhook',
    ],

    'workspace_connections_disconnected' => [
        'subject' => '{1} :count compte doit être reconnecté dans :workspace|[0,*] :count comptes doivent être reconnectés dans :workspace',
        'title' => 'Des comptes doivent être reconnectés',
        'heading' => 'Des comptes doivent être reconnectés',
        'intro' => 'Les comptes sociaux suivants de votre espace de travail <strong>:workspace</strong> ont été déconnectés et doivent être reconnectés :',
        'reasons_title' => 'Cela peut être dû à l\'une des raisons suivantes :',
        'reason_expired' => 'Les jetons d\'accès ont expiré',
        'reason_revoked' => 'Vous avez révoqué l\'accès de TryPost sur la plateforme',
        'reason_changed' => 'La plateforme a modifié ses exigences d\'authentification',
        'reconnect_cta' => 'Veuillez reconnecter ces comptes pour continuer à programmer et publier vos publications.',
        'button' => 'Reconnecter les comptes',
    ],

    'workspace_invite' => [
        'subject' => 'Vous êtes invité à rejoindre :workspace',
        'title' => 'Vous êtes invité à rejoindre :workspace',
        'preview' => 'Vous êtes invité à rejoindre :workspace',
        'heading' => 'Vous êtes invité !',
        'intro' => 'Vous êtes invité à collaborer sur l’espace de travail <strong>:workspace</strong>.',
        'role' => 'Vous êtes invité en tant que <strong>:role</strong>.',
        'roles' => ['admin' => 'Administrateur', 'member' => 'Membre', 'needs_approval' => 'Membre (ses publications doivent être approuvées)'],
        'button' => 'Accepter l’invitation',
        'expiry' => 'Cette invitation expire dans 7 jours.',
    ],

    'wallet_topped_up' => [
        'subject' => 'Nous avons ajouté :amount à votre solde',
        'title' => 'Fonds ajoutés',
        'heading' => 'Fonds ajoutés',
        'intro' => 'Nous avons ajouté :amount à votre solde. Votre solde est maintenant de :balance.',
        'usage' => 'Vos posts et vos Insights sur X sont payés avec ce solde. Chaque débit apparaît dans l’historique de votre solde.',
        'button' => 'Voir le solde',
    ],

    'wallet_auto_topped_up' => [
        'subject' => 'Nous avons ajouté :amount à votre solde automatiquement',
        'title' => 'Solde rechargé automatiquement',
        'heading' => 'Solde rechargé automatiquement',
        'intro' => 'Votre solde était bas : nous avons débité votre carte :card et ajouté :amount. Votre solde est maintenant de :balance.',
        'month_total_with_limit' => 'Recharges automatiques ce mois-ci : :total sur :limit.',
        'month_total' => 'Recharges automatiques ce mois-ci : :total.',
        'manage' => 'Vous pouvez modifier ou désactiver la recharge automatique à tout moment.',
        'button' => 'Modifier la recharge auto',
    ],

    'wallet_auto_top_up_failed' => [
        'subject' => 'Échec de la recharge automatique : ajoutez des fonds',
        'title' => 'Échec de la recharge automatique',
        'heading' => 'Échec de la recharge automatique',
        'intro' => 'Nous n’avons pas pu débiter votre carte pour recharger votre solde : la recharge automatique est désormais désactivée.',
        'balance' => 'Votre solde est de :balance. Quand il sera épuisé, vos posts et vos Insights sur X s’arrêteront.',
        'cta' => 'Ajoutez des fonds pour qu’ils continuent, puis réactivez la recharge automatique.',
        'button' => 'Ajouter des fonds',
    ],

    'wallet_auto_top_up_limit_reached' => [
        'subject' => 'Recharge automatique en pause : limite mensuelle atteinte',
        'title' => 'Limite mensuelle de recharge atteinte',
        'heading' => 'Limite mensuelle de recharge atteinte',
        'intro' => 'Vos recharges automatiques de ce mois atteignent :total sur votre limite de :limit : la prochaine recharge de :amount la dépasserait. Nous ne débiterons plus votre carte avant le mois prochain.',
        'balance' => 'Votre solde est de :balance. Quand il sera épuisé, vos posts et vos Insights sur X s’arrêteront.',
        'cta' => 'Ajoutez des fonds maintenant ou augmentez la limite mensuelle dans vos réglages de facturation.',
        'button' => 'Ajouter des fonds',
    ],

    'wallet_low_balance' => [
        'subject' => 'Votre solde est bas : :balance',
        'title' => 'Solde bas',
        'heading' => 'Solde bas',
        'intro' => 'Votre solde est de :balance. Vos posts et vos Insights sur X sont payés avec ce solde.',
        'cta' => 'Ajoutez des fonds avant qu’il soit épuisé pour que vos posts et vos Insights sur X continuent.',
        'button' => 'Ajouter des fonds',
    ],

    'wallet_posts_at_risk' => [
        'subject' => '{1} :count post X programmé risque de ne pas être publié|[0,*] :count posts X programmés risquent de ne pas être publiés',
        'title' => 'Des posts X risquent de ne pas être publiés',
        'heading' => 'Des posts X risquent de ne pas être publiés',
        'intro' => 'Publier les posts X programmés dans les prochaines 24 heures coûte :cost, et votre solde est de :balance.',
        'posts_label' => '{1} :count post programmé : :times (:timezone)|[0,*] :count posts programmés : :times (:timezone)',
        'cta' => 'Ajoutez des fonds pour qu’ils soient publiés à l’heure.',
        'button' => 'Ajouter des fonds',
    ],

    'wallet_posts_blocked' => [
        'subject' => '{1} :count post X n’a pas été publié : fonds insuffisants|[0,*] :count posts X n’ont pas été publiés : fonds insuffisants',
        'title' => 'Posts X non publiés',
        'heading' => 'Posts X non publiés',
        'intro' => '{1} Votre solde est de :balance et publier ce post X coûte :cost : il n’a pas été publié.|[0,*] Votre solde est de :balance et publier ces posts X coûte :cost : ils n’ont pas été publiés.',
        'cta' => 'Ajoutez des fonds, puis ouvrez chaque post et choisissez Réessayer.',
        'button' => 'Ajouter des fonds',
    ],

];
