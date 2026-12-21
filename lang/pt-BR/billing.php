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
            'channels' => ['monthly' => 'R$ 99'],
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
        'channels_tagline' => 'Pague só pelas contas que conectar.',
        'socials_tagline' => 'Indicado para criadores e pequenas marcas.',
        'workspaces_tagline' => 'Indicado para agências e grandes negócios.',
        'everything_included' => 'Tudo incluído',
        'features' => [
            'networks_all' => 'Todas as redes sociais incluídas',
            'networks_all_tooltip' => 'Publique em todas elas de um só lugar.',
            'channels_included' => ':count contas sociais incluídas',
            'channels_included_tooltip' => 'Precisa de mais? Cada conta extra entra no valor mensal, e você vê o novo valor antes de confirmar.',
            'channels_capped' => 'Até :count contas sociais',
            'channels_capped_tooltip' => 'Seu plano cobre até :count contas. Para conectar mais, você passa para o plano cobrado por conta.',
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
        'payments' => 'Pagamentos',
        'balance' => 'Saldo',
    ],

    'payments' => [
        'columns' => [
            'date' => 'Data',
            'type' => 'Tipo',
            'amount' => 'Valor',
            'status' => 'Status',
        ],
        'kinds' => [
            'subscription' => 'Assinatura',
            'wallet' => 'Recarga de saldo',
        ],
        'empty_title' => 'Nenhum pagamento ainda',
        'empty_description' => 'Seus pagamentos aparecem aqui depois do primeiro.',
        'paid' => 'Pago',
        'view' => 'Ver fatura',
        'invoice_unavailable' => 'Não foi possível abrir esta fatura. Tente novamente.',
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
        'subscription_required' => 'Você ainda não tem um plano. Para adicionar saldo, assine primeiro.',
        'subscribe' => 'Assinar agora',
        'checkout_item' => 'Saldo TryPost: US$ :amount',
        'balance' => [
            'title' => 'Saldo atual',
            'description' => 'Paga seus posts e Insights no X.',
        ],
        'add_funds' => [
            'button' => 'Adicionar saldo',
            'description' => 'Escolha um valor de :min a :max.',
            'custom' => 'Outro valor',
            'submit' => 'Adicionar :amount',
            'rate_unavailable' => 'Não conseguimos carregar o preço na sua moeda. Tente de novo.',
        ],
        'validation' => [
            'amount' => 'Escolha um valor de :min a :max.',
            'threshold_required' => 'Informe o saldo em que a recarga acontece.',
            'threshold' => 'Informe um saldo de :min a :max.',
            'monthly_limit' => 'Informe um limite mensal de até :max.',
            'monthly_limit_below_amount' => 'O limite mensal precisa ser pelo menos igual ao valor que você adiciona.',
        ],
        'auto_top_up' => [
            'needs_card' => 'Você ainda não salvou um cartão. Para ativar a recarga automática, adicione saldo uma vez com seu cartão.',
            'title' => 'Recarga automática',
            'description' => 'Cobramos seu cartão quando seu saldo ficar baixo, para seus posts no X continuarem saindo.',
            'enabled' => 'Recarregar automaticamente',
            'threshold' => 'Saldo abaixo de',
            'amount' => 'Adicionar',
            'monthly_limit' => 'Limite mensal',
            'monthly_limit_help' => 'Deixe vazio para não ter limite.',
            'save' => 'Salvar',
            'off' => 'A recarga automática está desligada.',
            'rule' => 'Quando seu saldo ficar abaixo de :threshold, adicionamos :amount do seu cartão.',
            'rule_limit' => 'Até :limit por mês.',
            'failed' => 'Sua última recarga automática não foi concluída, então a desativamos. Confira seu cartão ou adicione saldo com outro, depois salve para reativá-la.',
        ],
    ],
    'channels' => [
        'dialog' => [
            'add_title' => 'Adicionar um canal ao seu plano',
            'move_title' => 'Mudar para o plano cobrado por canal',
            'add_description' => 'Seu plano inclui :included canais. Com este, você terá :count, por :monthly ao mês.',
            'move_description' => 'Seu plano cobre até :included canais. Para conectar mais, você muda para o plano cobrado por canal: :count canais por :monthly ao mês.',
            'due_now' => 'Você paga :amount hoje pelo restante deste período.',
            'load_failed' => 'Não foi possível carregar o novo valor. Tente de novo.',
            'retry' => 'Tentar de novo',
            'add_confirm' => 'Adicionar e pagar',
            'move_confirm' => 'Mudar de plano',
        ],
        'errors' => [
            'charge_refused' => 'Seu cartão foi recusado, então o canal não foi conectado. Atualize o cartão em Cobrança e tente de novo.',
            'owner_must_add' => 'Seu plano não tem espaço para outro canal. Para conectar mais, :owner precisa conectá-lo.',
            'past_due' => 'Seu último pagamento falhou, então ainda não dá para adicionar canais. Atualize o cartão em Cobrança e tente de novo.',
            'subscribe' => 'Para conectar canais, assine um plano primeiro.',
        ],
    ],
];
