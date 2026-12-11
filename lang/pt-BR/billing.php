<?php

declare(strict_types=1);

return [
    'title' => 'Faturamento',

    'past_due_notice' => [
        'title' => 'Pagamento em atraso',
        'description' => 'Atualize sua forma de pagamento para manter sua assinatura ativa.',
        'cta' => 'Atualizar pagamento',
    ],

    'subscribe' => [
        'billed_monthly' => 'Cobrança mensal',
        'prices' => [
            'socials' => ['monthly' => 'R$ 99', 'yearly_per_month' => 'R$ 82,50', 'yearly' => 'R$ 990'],
            'workspaces' => ['monthly' => 'R$ 499', 'yearly_per_month' => 'R$ 415,83', 'yearly' => 'R$ 4.990'],
        ],
    ],

    'plans' => [
        'description' => 'Faça upgrade ou downgrade a qualquer momento.',
        'monthly' => 'Mensal',
        'yearly' => 'Anual',
        'save_two_months' => '2 meses grátis',
        'per_month' => '/mês',
        'per_year' => '/ano',
        'workspaces_one' => 'Um workspace',
        'workspaces_unlimited' => 'Workspaces ilimitados',
        'workspaces_tooltip' => 'Um workspace é uma marca ou cliente, separado dos demais: com suas próprias redes sociais, assinaturas, labels, analytics, permissões de membros e conexão MCP.',
        'current' => 'Plano atual',
        'switch_to_yearly' => 'Mudar para anual',
        'switch_to_monthly' => 'Mudar para mensal',
        'select' => 'Escolher :plan',
        'upgrade' => 'Fazer upgrade para :plan',
        'downgrade' => 'Fazer downgrade para :plan',
        'billed_yearly_total' => 'Cobrança anual · :price (2 meses grátis)',
        'socials_tagline' => 'Indicado para criadores e pequenas marcas.',
        'workspaces_tagline' => 'Indicado para agências e grandes negócios.',
        'everything_included' => 'Tudo incluído',
        'features' => [
            'networks_all' => 'Todas as redes sociais incluídas',
            'networks_all_tooltip' => 'Publique em todas elas de um só lugar.',
            'accounts_unlimited' => 'Contas sociais ilimitadas',
            'accounts_unlimited_tooltip' => 'Conecte quantas contas quiser, inclusive várias da mesma rede. Três Instagrams, por exemplo.',
            'calendar' => 'Calendário de conteúdo',
            'ideas' => 'Planejamento de conteúdo',
            'ideas_tooltip' => 'Anote suas ideias, organize tudo num só lugar e transforme as melhores em conteúdo quando quiser.',
            'calendar_tooltip' => 'Veja todos os posts agendados e publicados num só lugar, por mês ou por semana.',
            'ai' => 'Assistente de IA para escrever',
            'ai_tooltip' => 'Escreva, reescreva e ajuste o tom dos seus posts com a IA, no seu idioma.',
            'mcp' => 'Use o TryPost pelo Claude ou ChatGPT',
            'mcp_tooltip' => 'Conecte o Claude, o ChatGPT ou outra IA. Peça para criar e agendar posts, encher a fila, organizar ideias e mostrar seu crescimento.',
            'repurpose' => 'Republicação automática de vídeos',
            'repurpose_tooltip' => 'Postou um vídeo no Instagram? O TryPost republica ele automaticamente no TikTok, no YouTube, no Facebook e nas suas outras redes.',
            'analytics' => 'Análises avançadas',
            'analytics_tooltip' => 'Veja todas as suas redes juntas, como o total de seguidores, ou filtre por rede e por post. Views, alcance, curtidas, comentários e mais, para saber o que dá resultado.',
            'team' => 'Membros de equipe ilimitados',
            'team_tooltip' => 'Convide quantas pessoas quiser para o seu time, sem custo extra. Defina o que cada uma pode fazer e aprove os posts antes de publicar.',
        ],
    ],

    'current_plan' => [
        'statuses' => [
            'active' => 'Ativo',
            'trial' => 'Teste grátis',
            'cancelling' => 'Cancelado',
            'past_due' => 'Em atraso',
        ],
        'change' => 'Mudar plano',
        'subscribe' => 'Assinar agora',
        'trial_until' => 'Seu período de teste vai até :date',
        'cancelled' => 'Cancelado, termina em :date',
        'discount_until' => ':discount de desconto até :date',
        'discount_forever' => ':discount de desconto em todos os pagamentos',
        'discount_once' => ':discount de desconto no próximo pagamento',
    ],

    'subscription' => [
        'title' => 'Métodos de pagamento',
        'default' => 'Padrão',
        'description' => 'Atualize seu cartão ou dados de cobrança no Stripe.',
        'no_payment_method' => 'Nenhum método de pagamento cadastrado.',
        'expires_on' => 'Expira em :date',
        'manage_stripe' => 'Gerenciar no Stripe',
    ],

    'tabs' => [
        'plan' => 'Plano',
        'invoices' => 'Faturas',
        'balance' => 'Saldo',
    ],

    'invoices' => [
        'columns' => [
            'date' => 'Data',
            'amount' => 'Valor',
            'status' => 'Status',
        ],
        'empty_title' => 'Nenhuma fatura ainda',
        'empty_description' => 'Suas faturas aparecem aqui depois do primeiro pagamento.',
        'paid' => 'Pago',
        'download' => 'Baixar fatura',
    ],

    'flash' => [
        'plan_changed' => 'Você está agora no plano :plan.',
        'cannot_manage' => 'Apenas o owner da conta pode gerenciar a cobrança.',
        'too_many_workspaces' => 'Você tem :count workspaces. Este plano inclui :limit — apague os extras antes de trocar.',
        'subscription_required' => 'É necessária uma assinatura ativa para usar os recursos de IA.',
    ],

    'processing' => [
        'page_title' => 'Processando...',
        'title' => 'Processando sua assinatura',
        'description' => 'Aguarde enquanto configuramos sua conta. Isso levará apenas um momento.',
    ],
    'wallet' => [
        'subscription_required' => 'Você ainda não tem uma assinatura ativa. Para adicionar saldo para seus posts no X, assine seu plano.',
        'subscribe' => 'Assinar agora',
        'banner' => [
            'owner_unsubscribed' => 'Seu saldo acabou, então seus posts no X não podem sair. Para adicionar saldo, assine primeiro.',
            'subscribe' => 'Assinar agora',
            'owner' => 'Seu saldo acabou, então seus posts no X não podem sair.',
            'member' => 'O saldo acabou, então os posts no X não podem sair. :owner pode adicionar saldo.',
            'add_funds' => 'Adicionar saldo',
        ],
        'checkout_item' => 'Saldo TryPost: US$ :amount',
        'balance' => [
            'title' => 'Saldo atual',
            'description' => 'Paga seus posts e Insights no X.',
        ],
        'add_funds' => [
            'button' => 'Adicionar saldo',
            'description' => 'Escolha um valor de :min a :max. Você paga com cartão no Stripe.',
            'custom' => 'Outro valor',
            'submit' => 'Adicionar :amount',
            'charge_in_reais' => 'Você vai pagar :amount.',
            'rate_unavailable' => 'Não conseguimos obter a cotação para cobrar em reais. Tente de novo.',
        ],
        'validation' => [
            'amount' => 'Escolha um valor de :min a :max.',
            'threshold_required' => 'Informe o saldo que dispara a recarga.',
            'threshold' => 'Informe um saldo de :min a :max.',
            'monthly_limit' => 'Informe um limite mensal de até :max.',
            'monthly_limit_below_amount' => 'O limite mensal precisa ser pelo menos igual ao valor que você adiciona.',
        ],
        'auto_top_up' => [
            'needs_card' => 'Você ainda não salvou um cartão. Para ativar a recarga automática, adicione saldo uma vez com seu cartão.',
            'title' => 'Recarga automática',
            'description' => 'Adiciona saldo com seu cartão quando o seu saldo ficar baixo, para os posts no X continuarem saindo.',
            'enabled' => 'Recarregar automaticamente',
            'threshold' => 'Quando o saldo ficar abaixo de',
            'amount' => 'Adicionar',
            'monthly_limit' => 'Limite mensal',
            'monthly_limit_help' => 'Deixe vazio para não ter limite.',
            'save' => 'Salvar',
            'rule' => 'Quando seu saldo ficar abaixo de :threshold, :amount é adicionado do seu cartão.',
            'rule_limit' => 'Até :limit por mês.',
            'failed' => 'A última recarga automática não foi concluída, então a recarga automática foi desativada. Para reativá-la, confira seu cartão ou adicione saldo com outro cartão e salve estas configurações de novo.',
        ],
        'ledger' => [
            'title' => 'Atividade',
            'columns' => [
                'date' => 'Data',
                'description' => 'Descrição',
                'amount' => 'Valor',
                'balance' => 'Saldo',
            ],
            'empty_title' => 'Nenhuma atividade ainda',
            'empty_description' => 'O saldo que você adiciona e o que você gasta no X aparecem aqui.',
            'quantity' => ':description × :count',
        ],
        'types' => [
            'top_up' => 'Saldo adicionado',
            'auto_top_up' => 'Recarga automática',
            'charge' => 'Cobrança',
            'refund' => 'Reembolso',
            'refund_of' => 'Reembolso: :operation',
            'adjustment' => 'Ajuste',
            'card_refund' => 'Reembolso no cartão',
            'refund_canceled' => 'Reembolso cancelado',
            'chargeback' => 'Contestação',
        ],
        'operations' => [
            'x_post_create' => 'Post no X',
            'x_post_create_with_url' => 'Post com link no X',
            'x_post_read' => 'Insights de posts do X',
            'x_user_read' => 'Insights de perfil do X',
            'x_media_metadata_create' => 'Texto alternativo no X',
        ],
    ],
];
