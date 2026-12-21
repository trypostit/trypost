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
            'channels' => ['monthly' => '$19'],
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
        'channels_tagline' => 'Paga solo por las cuentas que conectes.',
        'socials_tagline' => 'Ideal para creadores y marcas pequeñas.',
        'workspaces_tagline' => 'Ideal para agencias y negocios grandes.',
        'everything_included' => 'Todo incluido',
        'features' => [
            'networks_all' => 'Todas las redes sociales incluidas',
            'networks_all_tooltip' => 'Publica en todas desde un solo lugar.',
            'channels_included' => ':count cuentas sociales incluidas',
            'channels_included_tooltip' => '¿Necesitas más? Cada cuenta extra se suma a tu precio mensual, y ves el nuevo precio antes de confirmar.',
            'channels_capped' => 'Hasta :count cuentas sociales',
            'channels_capped_tooltip' => 'Tu plan cubre hasta :count cuentas. Para conectar más, pasas al plan que cobra por cuenta.',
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
        'payments' => 'Pagos',
        'balance' => 'Saldo',
    ],

    'payments' => [
        'columns' => [
            'date' => 'Fecha',
            'type' => 'Tipo',
            'amount' => 'Importe',
            'status' => 'Estado',
        ],
        'kinds' => [
            'subscription' => 'Suscripción',
            'wallet' => 'Recarga de saldo',
        ],
        'empty_title' => 'Aún no hay pagos',
        'empty_description' => 'Tus pagos aparecerán aquí después del primero.',
        'paid' => 'Pagado',
        'view' => 'Ver factura',
        'invoice_unavailable' => 'No se pudo abrir esta factura. Inténtalo de nuevo.',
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
        'subscription_required' => 'Todavía no tienes un plan. Para añadir saldo, suscríbete primero.',
        'subscribe' => 'Suscribirse ahora',
        'checkout_item' => 'Saldo de TryPost: US$ :amount',
        'balance' => [
            'title' => 'Saldo actual',
            'description' => 'Paga tus publicaciones y los Insights en X.',
        ],
        'add_funds' => [
            'button' => 'Añadir saldo',
            'description' => 'Elige un importe de :min a :max.',
            'custom' => 'Otro importe',
            'submit' => 'Añadir :amount',
            'rate_unavailable' => 'No se pudo cargar el precio en tu moneda. Inténtalo de nuevo.',
        ],
        'validation' => [
            'amount' => 'Elige un importe de :min a :max.',
            'threshold_required' => 'Indica el saldo en el que se recarga.',
            'threshold' => 'Indica un saldo de :min a :max.',
            'monthly_limit' => 'Indica un límite mensual de hasta :max.',
            'monthly_limit_below_amount' => 'El límite mensual debe ser al menos igual al importe que añades.',
        ],
        'auto_top_up' => [
            'needs_card' => 'Todavía no has guardado una tarjeta. Para activar la recarga automática, añade saldo una vez con tu tarjeta.',
            'title' => 'Recarga automática',
            'description' => 'Cargamos tu tarjeta cuando te queda poco saldo, para que tus publicaciones en X sigan saliendo.',
            'enabled' => 'Recargar automáticamente',
            'threshold' => 'Cuando el saldo baje de',
            'amount' => 'Añadir',
            'monthly_limit' => 'Límite mensual',
            'monthly_limit_help' => 'Déjalo vacío para no tener límite.',
            'save' => 'Guardar',
            'off' => 'La recarga automática está desactivada.',
            'rule' => 'Cuando tu saldo baje de :threshold, añadimos :amount desde tu tarjeta.',
            'rule_limit' => 'Hasta :limit al mes.',
            'failed' => 'Tu última recarga automática no se completó, así que la desactivamos. Revisa tu tarjeta o añade saldo con otra y guarda para volver a activarla.',
        ],
    ],
    'channels' => [
        'dialog' => [
            'add_title' => 'Añadir un canal a tu plan',
            'move_title' => 'Pasar al plan que cobra por canal',
            'add_description' => 'Tu plan incluye :included canales. Con este tendrás :count, por :monthly al mes.',
            'move_description' => 'Tu plan cubre hasta :included canales. Para conectar más, pasas al plan que cobra por canal: :count canales por :monthly al mes.',
            'due_now' => 'Pagas :amount hoy por el resto de este período.',
            'load_failed' => 'No se pudo cargar el nuevo precio. Inténtalo de nuevo.',
            'retry' => 'Reintentar',
            'add_confirm' => 'Añadir y pagar',
            'move_confirm' => 'Cambiar de plan',
        ],
        'errors' => [
            'charge_refused' => 'Tu tarjeta fue rechazada, así que el canal no se conectó. Actualiza la tarjeta en Facturación y vuelve a intentarlo.',
            'owner_must_add' => 'Tu plan no tiene espacio para otro canal. Para conectar más, :owner tiene que conectarlo.',
            'past_due' => 'Tu último pago falló, así que todavía no puedes añadir canales. Actualiza la tarjeta en Facturación y vuelve a intentarlo.',
            'subscribe' => 'Para conectar canales, suscríbete primero a un plan.',
        ],
    ],
];
