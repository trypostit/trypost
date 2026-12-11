<?php

declare(strict_types=1);

return [
    'title' => 'Facturación',

    'past_due_notice' => [
        'title' => 'Pago vencido',
        'description' => 'Actualiza tu método de pago para mantener tu suscripción activa.',
        'cta' => 'Actualizar pago',
    ],

    'subscribe' => [
        'billed_monthly' => 'Facturado mensualmente',
        'prices' => [
            'socials' => ['monthly' => '$19', 'yearly_per_month' => '$15.83', 'yearly' => '$190'],
            'workspaces' => ['monthly' => '$99', 'yearly_per_month' => '$82.50', 'yearly' => '$990'],
        ],
    ],

    'plans' => [
        'description' => 'Mejora o cambia de plan cuando quieras.',
        'monthly' => 'Mensual',
        'yearly' => 'Anual',
        'save_two_months' => '2 meses gratis',
        'per_month' => '/mes',
        'per_year' => '/año',
        'workspaces_one' => 'Un workspace',
        'workspaces_unlimited' => 'Workspaces ilimitados',
        'workspaces_tooltip' => 'Un workspace es una marca o cliente, separado del resto: con sus propias redes sociales, firmas, etiquetas, analíticas, permisos de miembros y conexión MCP.',
        'current' => 'Plan actual',
        'switch_to_yearly' => 'Cambiar a anual',
        'switch_to_monthly' => 'Cambiar a mensual',
        'select' => 'Elegir :plan',
        'upgrade' => 'Mejorar a :plan',
        'downgrade' => 'Bajar a :plan',
        'billed_yearly_total' => 'Facturación anual · :price (2 meses gratis)',
        'socials_tagline' => 'Ideal para creadores y marcas pequeñas.',
        'workspaces_tagline' => 'Ideal para agencias y negocios grandes.',
        'everything_included' => 'Todo incluido',
        'features' => [
            'networks_all' => 'Todas las redes sociales incluidas',
            'networks_all_tooltip' => 'Publica en todas desde un solo lugar.',
            'accounts_unlimited' => 'Cuentas sociales ilimitadas',
            'accounts_unlimited_tooltip' => 'Conecta todas las cuentas que quieras, incluso varias de la misma red. Tres Instagrams, por ejemplo.',
            'calendar' => 'Calendario de contenido',
            'ideas' => 'Planificación de contenido',
            'ideas_tooltip' => 'Anota tus ideas, organízalas en un solo lugar y convierte las mejores en contenido cuando quieras.',
            'calendar_tooltip' => 'Ve todos tus posts programados y publicados en un solo lugar, por mes o por semana.',
            'ai' => 'Asistente de IA para escribir',
            'ai_tooltip' => 'Escribe, reescribe y ajusta el tono de tus posts con IA, en tu idioma.',
            'mcp' => 'Usa TryPost desde Claude o ChatGPT',
            'mcp_tooltip' => 'Conecta Claude, ChatGPT u otra IA. Pídele crear y programar posts, llenar tu cola, organizar ideas y mostrar tu crecimiento.',
            'repurpose' => 'Republicación automática de videos',
            'repurpose_tooltip' => '¿Publicaste un video en Instagram? TryPost lo republica automáticamente en TikTok, YouTube, Facebook y tus otras redes.',
            'analytics' => 'Analíticas avanzadas',
            'analytics_tooltip' => 'Ve todas tus redes juntas, como el total de seguidores, o filtra por red y por post. Vistas, alcance, me gusta, comentarios y más, para saber qué funciona.',
            'team' => 'Miembros de equipo ilimitados',
            'team_tooltip' => 'Invita a todas las personas que quieras a tu equipo, sin coste extra. Define qué puede hacer cada una y aprueba los posts antes de publicarlos.',
        ],
    ],

    'current_plan' => [
        'statuses' => [
            'active' => 'Activo',
            'trial' => 'Prueba gratis',
            'cancelling' => 'Cancelado',
            'past_due' => 'Vencido',
        ],
        'change' => 'Cambiar plan',
        'subscribe' => 'Suscribirse ahora',
        'trial_until' => 'Prueba hasta el :date',
        'cancelled' => 'Cancelado, termina el :date',
        'discount_until' => ':discount de descuento hasta el :date',
        'discount_forever' => ':discount de descuento en todos los pagos',
        'discount_once' => ':discount de descuento en tu próximo pago',
    ],

    'subscription' => [
        'title' => 'Métodos de pago',
        'default' => 'Predeterminado',
        'description' => 'Actualiza tu tarjeta o datos de facturación en Stripe.',
        'no_payment_method' => 'Aún no hay método de pago registrado.',
        'expires_on' => 'Vence el :date',
        'manage_stripe' => 'Gestionar en Stripe',
    ],

    'tabs' => [
        'plan' => 'Plan',
        'invoices' => 'Facturas',
        'balance' => 'Saldo',
    ],

    'invoices' => [
        'columns' => [
            'date' => 'Fecha',
            'amount' => 'Importe',
            'status' => 'Estado',
        ],
        'empty_title' => 'Aún no hay facturas',
        'empty_description' => 'Tus facturas aparecerán aquí después de tu primer pago.',
        'paid' => 'Pagado',
        'download' => 'Descargar factura',
    ],

    'flash' => [
        'plan_changed' => 'Ahora estás en el plan :plan.',
        'cannot_manage' => 'Solo el propietario de la cuenta puede gestionar la facturación.',
        'too_many_workspaces' => 'Tienes :count workspaces. Este plan incluye :limit — elimina los extra antes de cambiar.',
        'subscription_required' => 'Se requiere una suscripción activa para usar las funciones de IA.',
    ],

    'processing' => [
        'page_title' => 'Procesando...',
        'title' => 'Procesando tu suscripción',
        'description' => 'Espera mientras configuramos tu cuenta. Solo tomará un momento.',
    ],
    'wallet' => [
        'subscription_required' => 'Todavía no tienes una suscripción activa. Para añadir saldo para tus publicaciones en X, suscríbete a tu plan.',
        'subscribe' => 'Suscribirse ahora',
        'banner' => [
            'owner_unsubscribed' => 'Tu saldo se ha agotado, así que tus publicaciones en X no pueden salir. Para añadir saldo, suscríbete primero.',
            'subscribe' => 'Suscribirse ahora',
            'owner' => 'Tu saldo se ha agotado, así que tus publicaciones en X no pueden salir.',
            'member' => 'El saldo se ha agotado, así que las publicaciones en X no pueden salir. :owner puede añadir saldo.',
            'add_funds' => 'Añadir saldo',
        ],
        'checkout_item' => 'Saldo de TryPost: US$ :amount',
        'balance' => [
            'title' => 'Saldo actual',
            'description' => 'Paga tus publicaciones y los Insights en X.',
        ],
        'add_funds' => [
            'button' => 'Añadir saldo',
            'description' => 'Elige un importe de :min a :max. Pagarás con tarjeta en Stripe.',
            'custom' => 'Otro importe',
            'submit' => 'Añadir :amount',
            'charge_in_reais' => 'Pagarás :amount.',
            'rate_unavailable' => 'No se pudo obtener el tipo de cambio para cobrar en reales. Inténtalo de nuevo.',
        ],
        'validation' => [
            'amount' => 'Elige un importe de :min a :max.',
            'threshold_required' => 'Indica el saldo que activa la recarga.',
            'threshold' => 'Indica un saldo de :min a :max.',
            'monthly_limit' => 'Indica un límite mensual de hasta :max.',
            'monthly_limit_below_amount' => 'El límite mensual debe ser al menos igual al importe que añades.',
        ],
        'auto_top_up' => [
            'needs_card' => 'Todavía no has guardado una tarjeta. Para activar la recarga automática, añade saldo una vez con tu tarjeta.',
            'title' => 'Recarga automática',
            'description' => 'Añade saldo desde tu tarjeta cuando te queda poco saldo, para que tus publicaciones en X sigan saliendo.',
            'enabled' => 'Recargar automáticamente',
            'threshold' => 'Cuando el saldo baje de',
            'amount' => 'Añadir',
            'monthly_limit' => 'Límite mensual',
            'monthly_limit_help' => 'Déjalo vacío para no tener límite.',
            'save' => 'Guardar',
            'rule' => 'Cuando tu saldo baje de :threshold, se añaden :amount desde tu tarjeta.',
            'rule_limit' => 'Hasta :limit al mes.',
            'failed' => 'La última recarga automática no se completó, así que la recarga automática está desactivada. Para volver a activarla, revisa tu tarjeta o añade saldo con otra tarjeta y guarda de nuevo estos ajustes.',
        ],
        'ledger' => [
            'title' => 'Actividad',
            'columns' => [
                'date' => 'Fecha',
                'description' => 'Descripción',
                'amount' => 'Importe',
                'balance' => 'Saldo',
            ],
            'empty_title' => 'Aún no hay actividad',
            'empty_description' => 'Aquí aparecen el saldo que añades y lo que gastas en X.',
            'quantity' => ':description × :count',
        ],
        'types' => [
            'top_up' => 'Saldo añadido',
            'auto_top_up' => 'Recarga automática',
            'charge' => 'Cargo',
            'refund' => 'Reembolso',
            'refund_of' => 'Reembolso: :operation',
            'adjustment' => 'Ajuste',
            'card_refund' => 'Reembolso a la tarjeta',
            'refund_canceled' => 'Reembolso cancelado',
            'chargeback' => 'Contracargo',
        ],
        'operations' => [
            'x_post_create' => 'Publicación en X',
            'x_post_create_with_url' => 'Publicación con enlace en X',
            'x_post_read' => 'Insights de publicaciones de X',
            'x_user_read' => 'Insights de perfil de X',
            'x_media_metadata_create' => 'Texto alternativo en X',
        ],
    ],
];
