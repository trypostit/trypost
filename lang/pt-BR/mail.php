<?php

declare(strict_types=1);

return [

    'layout' => [
        'tagline' => 'Enviado pela equipe :brand',
        'manage_notifications' => 'Gerenciar notificações',
        'signoff' => 'Atenciosamente,',
        'team' => 'A equipe TryPost',
    ],

    'account_disconnected' => [
        'subject' => 'Sua conta do :platform em :workspace precisa ser reconectada',
        'title' => 'Sua conta do :platform precisa ser reconectada',
        'preview' => 'Reconecte sua conta do :platform em :workspace para continuar agendando publicações.',
        'heading' => 'Conta desconectada',
        'intro' => 'A conta abaixo foi desconectada da área de trabalho :workspace.',
        'reasons_title' => 'Isso pode ter acontecido porque:',
        'reason_expired' => 'Seu token de acesso expirou',
        'reason_revoked' => 'Você revogou o acesso do TryPost',
        'reason_error' => 'Ocorreu um erro de autenticação',
        'reconnect_cta' => 'Reconecte sua conta para continuar agendando e publicando.',
        'button' => 'Reconectar conta',
    ],

    'email_verification' => [
        'subject' => 'Confirme seu endereço de e-mail',
        'preview' => 'Confirme seu endereço de e-mail.',
        'greeting' => 'Olá :name,',
        'body' => 'Confirme seu endereço de e-mail clicando no botão abaixo:',
        'button' => 'Confirmar e-mail',
        'ignore' => 'Se você não criou uma conta, pode ignorar este e-mail com segurança.',
    ],

    'inbox_activity' => [
        'subject' => '{1} :count pessoa comentou sua publicação no :network|[0,*] :count pessoas comentaram sua publicação no :network',
        'title' => 'Novos comentários na sua publicação',
        'heading' => '{1} :count pessoa comentou sua publicação|[0,*] :count pessoas comentaram sua publicação',
        'subtitle' => 'Responda enquanto o assunto está quente para manter a conversa.',
        'published_at' => 'Publicado em :time (:timezone)',
        'post_without_text' => 'Publicação sem texto',
        'button' => 'Ver comentários',
        'review_subject_rated' => 'Nova avaliação :stars em :channel',
        'review_subject' => 'Nova avaliação em :channel',
        'review_title' => 'Nova avaliação',
        'review_heading_rated' => 'Nova avaliação :stars',
        'review_heading' => 'Nova avaliação',
        'review_subtitle' => 'Agradeça ou responda enquanto a avaliação é recente.',
        'reviewed_at' => 'Avaliado em :time (:timezone)',
        'review_without_text' => 'Nota sem comentário escrito',
        'review_button' => 'Ver avaliação',
    ],

    'password_reset' => [
        'subject' => 'Redefina sua senha',
        'preview' => 'Redefina sua senha.',
        'greeting' => 'Olá :name,',
        'body' => 'Recebemos um pedido para redefinir sua senha. Clique no botão abaixo para criar uma nova:',
        'button' => 'Redefinir senha',
        'expiry' => 'Este link expira em 60 minutos. Se você não pediu a redefinição, pode ignorar este e-mail com segurança.',
    ],

    'post_at_risk' => [
        'subject' => '{1} :count publicação em risco em :workspace|[0,*] :count publicações em risco em :workspace',
        'title' => 'Publicações podem falhar',
        'heading' => 'Publicações podem falhar',
        'intro' => 'As contas a seguir na área de trabalho :workspace precisam ser reconectadas antes que estas publicações agendadas possam ir ao ar:',
        'posts_label' => '{1} :count publicação agendada: :times (:timezone)|[0,*] :count publicações agendadas: :times (:timezone)',
        'reconnect_cta' => 'Reconecte estas contas agora para não perder suas publicações agendadas.',
        'button' => 'Reconectar contas',
    ],

    'post_note_added' => [
        'subject' => ':author adicionou uma nota a uma publicação',
        'title' => 'Nova nota de :author',
        'heading' => 'Nova nota em uma publicação',
        'body' => ':author adicionou uma nota a uma publicação na área de trabalho :workspace.',
        'post_title' => 'Publicação',
        'post_without_text' => 'Esta publicação ainda não tem texto.',
        'button' => 'Ver nota',
        'mention_everyone' => 'todos',
        'mention_unknown' => 'desconhecido',
    ],
    'post_note_mentioned' => [
        'subject' => ':author mencionou você em uma nota',
        'title' => ':author mencionou você',
        'heading' => 'Você foi mencionado em uma nota',
        'body' => ':author mencionou você em uma nota de uma publicação na área de trabalho :workspace.',
        'post_title' => 'Publicação',
        'post_without_text' => 'Esta publicação ainda não tem texto.',
        'button' => 'Ver nota',
        'mention_everyone' => 'todos',
        'mention_unknown' => 'desconhecido',
    ],
    'post_approval_requested' => [
        'subject' => ':name pediu sua aprovação em um post',
        'title' => 'Um post precisa da sua aprovação',
        'preview' => ':name pediu aprovação em :workspace.',
        'heading' => 'Um post precisa da sua aprovação',
        'body' => ':name (:email) pediu aprovação no workspace :workspace.',
        'channel' => 'Canal',
        'requested_time' => 'Horário pedido',
        'next_queue_slot' => 'Próximo horário da fila',
        'as_soon_as_approved' => 'Assim que for aprovado',
        'post_without_text' => 'Este post ainda não tem texto.',
        'button' => 'Ver posts aguardando aprovação',
    ],

    'post_approved' => [
        'subject' => ':name aprovou seu post',
        'title' => 'Seu post foi aprovado',
        'preview' => ':name aprovou seu post em :workspace.',
        'heading' => 'Seu post foi aprovado',
        'body' => ':name aprovou seu post no workspace :workspace.',
        'channel' => 'Canal',
        'goes_out' => 'Vai ser publicado',
        'channel_time' => ':channel: :time',
        'publishing_now' => 'Publicando agora',
        'button' => 'Ver na fila',
    ],

    'post_rejected' => [
        'subject' => ':name não aprovou seu post',
        'title' => 'Seu post não foi aprovado',
        'preview' => ':name devolveu seu post para os rascunhos.',
        'heading' => 'Seu post não foi aprovado',
        'body' => ':name devolveu seu post do workspace :workspace para os rascunhos.',
        'channel' => 'Canal',
        'button' => 'Ver nos rascunhos',
    ],

    'post_preview' => [
        'no_text' => 'Publicação sem texto',
        'error' => 'O que aconteceu',
    ],

    'post_publish_failed' => [
        'subject' => 'Sua publicação falhou em :workspace',
        'title' => 'Sua publicação falhou',
        'preview' => 'Sua publicação falhou',
        'heading' => 'Sua publicação falhou',
        'body' => 'Não foi possível publicar seu post em :workspace.',
        'button' => 'Ver publicação',
    ],

    'post_published' => [
        'subject' => 'Sua publicação foi ao ar em :workspace',
        'title' => 'Sua publicação foi ao ar',
        'preview' => 'Sua publicação foi publicada com sucesso.',
        'heading' => 'Sua publicação foi ao ar',
        'body' => 'Sua publicação na área de trabalho :workspace foi publicada com sucesso.',
        'button' => 'Ver na rede social',
        'open_in_app' => 'Abrir no TryPost',
    ],

    'webhook_paused' => [
        'subject' => 'Webhook pausado: :endpoint',
        'title' => 'Webhook pausado após falhas repetidas',
        'preview' => 'Pausamos um webhook após 5 falhas consecutivas de entrega.',
        'heading' => 'Webhook pausado após falhas repetidas',
        'body' => 'Pausamos um webhook após 5 falhas consecutivas de entrega.',
        'next_steps' => 'Revise o endpoint e reative-o na página de detalhes do webhook.',
        'button' => 'Ver webhook',
    ],

    'workspace_connections_disconnected' => [
        'subject' => '{1} :count conta precisa ser reconectada em :workspace|[0,*] :count contas precisam ser reconectadas em :workspace',
        'title' => 'Contas Precisam ser Reconectadas',
        'heading' => 'Contas Precisam ser Reconectadas',
        'intro' => 'As seguintes contas de redes sociais no seu workspace <strong>:workspace</strong> foram desconectadas e precisam ser reconectadas:',
        'reasons_title' => 'Isso pode ter acontecido porque:',
        'reason_expired' => 'Os tokens de acesso expiraram',
        'reason_revoked' => 'Você revogou o acesso ao TryPost na plataforma',
        'reason_changed' => 'A plataforma mudou os requisitos de autenticação',
        'reconnect_cta' => 'Por favor, reconecte essas contas para continuar agendando e publicando posts.',
        'button' => 'Reconectar Contas',
    ],

    'workspace_invite' => [
        'subject' => 'Você foi convidado para o :workspace',
        'title' => 'Você foi convidado para o :workspace',
        'preview' => 'Você foi convidado para o :workspace',
        'heading' => 'Você foi convidado!',
        'intro' => 'Você foi convidado para colaborar na área de trabalho <strong>:workspace</strong>.',
        'role' => 'Você foi convidado como <strong>:role</strong>.',
        'roles' => ['admin' => 'Administrador', 'member' => 'Membro', 'needs_approval' => 'Membro (posts precisam de aprovação)'],
        'button' => 'Aceitar convite',
        'expiry' => 'Este convite expira em 7 dias.',
    ],

    'wallet_topped_up' => [
        'subject' => 'Adicionamos :amount ao seu saldo',
        'title' => 'Saldo adicionado',
        'heading' => 'Saldo adicionado',
        'intro' => 'Adicionamos :amount ao seu saldo. Seu saldo agora é :balance.',
        'usage' => 'Seus posts e Insights no X são pagos com esse saldo. Cada cobrança aparece no seu histórico de saldo.',
        'button' => 'Ver saldo',
    ],

    'wallet_auto_topped_up' => [
        'subject' => 'Adicionamos :amount ao seu saldo automaticamente',
        'title' => 'Saldo recarregado automaticamente',
        'heading' => 'Saldo recarregado automaticamente',
        'intro' => 'Seu saldo estava baixo, então cobramos seu cartão :card e adicionamos :amount. Seu saldo agora é :balance.',
        'month_total_with_limit' => 'Recargas automáticas neste mês: :total de :limit.',
        'month_total' => 'Recargas automáticas neste mês: :total.',
        'manage' => 'Você pode alterar ou desativar a recarga automática quando quiser.',
        'button' => 'Alterar recarga automática',
    ],

    'wallet_auto_top_up_failed' => [
        'subject' => 'A recarga automática falhou: adicione saldo',
        'title' => 'A recarga automática falhou',
        'heading' => 'A recarga automática falhou',
        'intro' => 'Não conseguimos cobrar seu cartão para recarregar seu saldo, então a recarga automática foi desativada.',
        'balance' => 'Seu saldo é :balance. Quando acabar, seus posts e Insights no X param.',
        'cta' => 'Adicione saldo para mantê-los funcionando e depois ative a recarga automática de novo.',
        'button' => 'Adicionar saldo',
    ],

    'wallet_auto_top_up_limit_reached' => [
        'subject' => 'Recarga automática pausada: limite mensal atingido',
        'title' => 'Limite mensal de recarga automática atingido',
        'heading' => 'Limite mensal de recarga automática atingido',
        'intro' => 'As recargas automáticas deste mês somam :total do seu limite de :limit, então a próxima recarga de :amount passaria dele. Não cobraremos seu cartão de novo até o próximo mês.',
        'balance' => 'Seu saldo é :balance. Quando acabar, seus posts e Insights no X param.',
        'cta' => 'Adicione saldo agora ou aumente o limite mensal nas configurações de cobrança.',
        'button' => 'Adicionar saldo',
    ],

    'wallet_low_balance' => [
        'subject' => 'Seu saldo está baixo: :balance',
        'title' => 'Saldo baixo',
        'heading' => 'Saldo baixo',
        'intro' => 'Seu saldo é :balance. Seus posts e Insights no X são pagos com ele.',
        'cta' => 'Adicione saldo antes que acabe para seus posts e Insights no X continuarem funcionando.',
        'button' => 'Adicionar saldo',
    ],

    'wallet_posts_at_risk' => [
        'subject' => '{1} :count post agendado no X pode não ser publicado|[0,*] :count posts agendados no X podem não ser publicados',
        'title' => 'Posts agendados no X podem não ser publicados',
        'heading' => 'Posts agendados no X podem não ser publicados',
        'intro' => 'Publicar os posts do X agendados para as próximas 24 horas custa :cost, e seu saldo é :balance.',
        'posts_label' => '{1} :count post agendado: :times (:timezone)|[0,*] :count posts agendados: :times (:timezone)',
        'cta' => 'Adicione saldo para que sejam publicados no horário.',
        'button' => 'Adicionar saldo',
    ],

    'wallet_posts_blocked' => [
        'subject' => '{1} :count post do X não foi publicado: saldo insuficiente|[0,*] :count posts do X não foram publicados: saldo insuficiente',
        'title' => 'Posts do X não publicados',
        'heading' => 'Posts do X não publicados',
        'intro' => '{1} Seu saldo é :balance e publicar este post do X custa :cost, então ele não foi publicado.|[0,*] Seu saldo é :balance e publicar estes posts do X custa :cost, então eles não foram publicados.',
        'cta' => 'Adicione saldo, depois abra cada post e escolha Tentar de novo.',
        'button' => 'Adicionar saldo',
    ],

];
