<?php

declare(strict_types=1);

return [

    'layout' => [
        'tagline' => 'Enviado por el equipo de :brand',
        'manage_notifications' => 'Gestionar notificaciones',
        'signoff' => 'Un saludo,',
        'team' => 'El equipo de TryPost',
    ],

    'account_disconnected' => [
        'subject' => 'Tu cuenta de :platform en :workspace necesita reconectarse',
        'title' => 'Tu cuenta de :platform necesita reconectarse',
        'preview' => 'Reconecta tu cuenta de :platform en :workspace para seguir programando publicaciones.',
        'heading' => 'Cuenta desconectada',
        'intro' => 'La siguiente cuenta se desconectó del espacio de trabajo :workspace.',
        'reasons_title' => 'Esto puede haber ocurrido porque:',
        'reason_expired' => 'Tu token de acceso caducó',
        'reason_revoked' => 'Revocaste el acceso a TryPost',
        'reason_error' => 'Hubo un error de autenticación',
        'reconnect_cta' => 'Reconecta tu cuenta para seguir programando y publicando.',
        'button' => 'Reconectar cuenta',
    ],

    'email_verification' => [
        'subject' => 'Verifica tu dirección de correo',
        'preview' => 'Verifica tu dirección de correo.',
        'greeting' => 'Hola :name:',
        'body' => 'Confirma tu dirección de correo haciendo clic en el botón de abajo:',
        'button' => 'Verificar correo',
        'ignore' => 'Si no creaste una cuenta, puedes ignorar este correo sin problema.',
    ],

    'inbox_activity' => [
        'subject' => '{1} :count persona comentó tu publicación en :network|[0,*] :count personas comentaron tu publicación en :network',
        'title' => 'Nuevos comentarios en tu publicación',
        'heading' => '{1} :count persona comentó tu publicación|[0,*] :count personas comentaron tu publicación',
        'subtitle' => 'Responde mientras está reciente para mantener viva la conversación.',
        'published_at' => 'Publicado el :time (:timezone)',
        'post_without_text' => 'Publicación sin texto',
        'button' => 'Ver comentarios',
        'review_subject_rated' => 'Nueva reseña :stars en :channel',
        'review_subject' => 'Nueva reseña en :channel',
        'review_title' => 'Nueva reseña',
        'review_heading_rated' => 'Nueva reseña :stars',
        'review_heading' => 'Nueva reseña',
        'review_subtitle' => 'Agradece o responde mientras la reseña es reciente.',
        'reviewed_at' => 'Reseña del :time (:timezone)',
        'review_without_text' => 'Valoración sin reseña escrita',
        'review_button' => 'Ver reseña',
    ],

    'password_reset' => [
        'subject' => 'Restablece tu contraseña',
        'preview' => 'Restablece tu contraseña.',
        'greeting' => 'Hola :name:',
        'body' => 'Recibimos una solicitud para restablecer tu contraseña. Haz clic en el botón para crear una nueva:',
        'button' => 'Restablecer contraseña',
        'expiry' => 'Este enlace caduca en 60 minutos. Si no solicitaste el cambio, puedes ignorar este correo sin problema.',
    ],

    'post_at_risk' => [
        'subject' => '{1} :count publicación en riesgo en :workspace|[0,*] :count publicaciones en riesgo en :workspace',
        'title' => 'Tus publicaciones podrían fallar',
        'heading' => 'Tus publicaciones podrían fallar',
        'intro' => 'Las siguientes cuentas del espacio de trabajo :workspace necesitan reconectarse antes de que estas publicaciones programadas puedan salir:',
        'posts_label' => '{1} :count publicación programada: :times (:timezone)|[0,*] :count publicaciones programadas: :times (:timezone)',
        'reconnect_cta' => 'Reconecta estas cuentas ahora para no perder tus publicaciones programadas.',
        'button' => 'Reconectar cuentas',
    ],

    'post_note_added' => [
        'subject' => ':author añadió una nota a una publicación',
        'title' => 'Nueva nota de :author',
        'heading' => 'Nueva nota en una publicación',
        'body' => ':author añadió una nota a una publicación en el workspace :workspace.',
        'post_title' => 'Publicación',
        'post_without_text' => 'Esta publicación aún no tiene texto.',
        'button' => 'Ver nota',
        'mention_everyone' => 'todos',
        'mention_unknown' => 'desconocido',
    ],
    'post_note_mentioned' => [
        'subject' => ':author te mencionó en una nota',
        'title' => ':author te mencionó',
        'heading' => 'Te mencionaron en una nota',
        'body' => ':author te mencionó en una nota de una publicación en el workspace :workspace.',
        'post_title' => 'Publicación',
        'post_without_text' => 'Esta publicación aún no tiene texto.',
        'button' => 'Ver nota',
        'mention_everyone' => 'todos',
        'mention_unknown' => 'desconocido',
    ],
    'post_approval_requested' => [
        'subject' => ':name te pidió aprobar una publicación',
        'title' => 'Una publicación necesita tu aprobación',
        'preview' => ':name pidió aprobación en :workspace.',
        'heading' => 'Una publicación necesita tu aprobación',
        'body' => ':name (:email) pidió aprobación en el workspace :workspace.',
        'channel' => 'Canal',
        'requested_time' => 'Hora solicitada',
        'next_queue_slot' => 'Próximo hueco de la cola',
        'as_soon_as_approved' => 'En cuanto se apruebe',
        'post_without_text' => 'Esta publicación aún no tiene texto.',
        'button' => 'Ver publicaciones pendientes de aprobación',
    ],

    'post_approved' => [
        'subject' => ':name aprobó tu publicación',
        'title' => 'Tu publicación fue aprobada',
        'preview' => ':name aprobó tu publicación en :workspace.',
        'heading' => 'Tu publicación fue aprobada',
        'body' => ':name aprobó tu publicación en el workspace :workspace.',
        'channel' => 'Canal',
        'goes_out' => 'Se publicará',
        'channel_time' => ':channel: :time',
        'publishing_now' => 'Publicando ahora',
        'button' => 'Ver en la cola',
    ],

    'post_rejected' => [
        'subject' => ':name no aprobó tu publicación',
        'title' => 'Tu publicación no fue aprobada',
        'preview' => ':name devolvió tu publicación a borradores.',
        'heading' => 'Tu publicación no fue aprobada',
        'body' => ':name devolvió tu publicación del workspace :workspace a borradores.',
        'channel' => 'Canal',
        'button' => 'Ver en borradores',
    ],

    'post_preview' => [
        'no_text' => 'Publicación sin texto',
        'error' => 'Qué ocurrió',
    ],

    'post_publish_failed' => [
        'subject' => 'Tu publicación falló en :workspace',
        'title' => 'Tu publicación falló',
        'preview' => 'Tu publicación falló',
        'heading' => 'Tu publicación falló',
        'body' => 'No pudimos publicar tu post en :workspace.',
        'button' => 'Ver publicación',
    ],

    'post_published' => [
        'subject' => 'Tu publicación salió en :workspace',
        'title' => 'Tu publicación salió',
        'preview' => 'Tu publicación se publicó correctamente.',
        'heading' => 'Tu publicación salió',
        'body' => 'Tu publicación en el espacio de trabajo :workspace se publicó correctamente.',
        'button' => 'Ver en la red social',
        'open_in_app' => 'Abrir en TryPost',
    ],

    'webhook_paused' => [
        'subject' => 'Webhook pausado: :endpoint',
        'title' => 'Webhook pausado tras fallos repetidos',
        'preview' => 'Pausamos un webhook tras 5 fallos consecutivos de entrega.',
        'heading' => 'Webhook pausado tras fallos repetidos',
        'body' => 'Pausamos un webhook tras 5 fallos consecutivos de entrega.',
        'next_steps' => 'Revisa el endpoint y actívalo de nuevo en la página de detalles del webhook.',
        'button' => 'Ver webhook',
    ],

    'workspace_connections_disconnected' => [
        'subject' => '{1} :count cuenta necesita ser reconectada en :workspace|[0,*] :count cuentas necesitan ser reconectadas en :workspace',
        'title' => 'Cuentas necesitan reconexión',
        'heading' => 'Cuentas necesitan reconexión',
        'intro' => 'Las siguientes cuentas sociales en tu workspace <strong>:workspace</strong> se han desconectado y necesitan ser reconectadas:',
        'reasons_title' => 'Esto puede haber ocurrido porque:',
        'reason_expired' => 'Los tokens de acceso expiraron',
        'reason_revoked' => 'Revocaste el acceso a TryPost en la plataforma',
        'reason_changed' => 'La plataforma cambió sus requisitos de autenticación',
        'reconnect_cta' => 'Reconecta estas cuentas para seguir programando y publicando posts.',
        'button' => 'Reconectar cuentas',
    ],

    'workspace_invite' => [
        'subject' => 'Te han invitado a unirte a :workspace',
        'title' => 'Te han invitado a unirte a :workspace',
        'preview' => 'Te han invitado a unirte a :workspace',
        'heading' => '¡Te han invitado!',
        'intro' => 'Te han invitado a colaborar en el espacio de trabajo <strong>:workspace</strong>.',
        'role' => 'Te han invitado como <strong>:role</strong>.',
        'roles' => ['admin' => 'Administrador', 'member' => 'Miembro', 'needs_approval' => 'Miembro (sus publicaciones necesitan aprobación)'],
        'button' => 'Aceptar invitación',
        'expiry' => 'Esta invitación caduca en 7 días.',
    ],

    'wallet_topped_up' => [
        'subject' => 'Añadimos :amount a tu saldo',
        'title' => 'Saldo añadido',
        'heading' => 'Saldo añadido',
        'intro' => 'Añadimos :amount a tu saldo. Tu saldo ahora es :balance.',
        'usage' => 'Tus publicaciones y los Insights en X se pagan con este saldo. Cada cargo aparece en tu historial de saldo.',
        'button' => 'Ver saldo',
    ],

    'wallet_auto_topped_up' => [
        'subject' => 'Añadimos :amount a tu saldo automáticamente',
        'title' => 'Saldo recargado automáticamente',
        'heading' => 'Saldo recargado automáticamente',
        'intro' => 'Tu saldo estaba bajo, así que cobramos tu tarjeta :card y añadimos :amount. Tu saldo ahora es :balance.',
        'month_total_with_limit' => 'Recargas automáticas este mes: :total de :limit.',
        'month_total' => 'Recargas automáticas este mes: :total.',
        'manage' => 'Puedes cambiar o desactivar la recarga automática cuando quieras.',
        'button' => 'Cambiar recarga automática',
    ],

    'wallet_auto_top_up_failed' => [
        'subject' => 'Falló la recarga automática: añade saldo',
        'title' => 'Falló la recarga automática',
        'heading' => 'Falló la recarga automática',
        'intro' => 'No pudimos cobrar tu tarjeta para recargar tu saldo, así que la recarga automática quedó desactivada.',
        'balance' => 'Tu saldo es :balance. Cuando se agote, tus publicaciones y los Insights en X se detienen.',
        'cta' => 'Añade saldo para que sigan funcionando y vuelve a activar la recarga automática.',
        'button' => 'Añadir saldo',
    ],

    'wallet_auto_top_up_limit_reached' => [
        'subject' => 'Recarga automática en pausa: límite mensual alcanzado',
        'title' => 'Límite mensual de recarga automática alcanzado',
        'heading' => 'Límite mensual de recarga automática alcanzado',
        'intro' => 'Las recargas automáticas de este mes suman :total de tu límite de :limit, así que la próxima recarga de :amount lo superaría. No volveremos a cobrar tu tarjeta hasta el mes que viene.',
        'balance' => 'Tu saldo es :balance. Cuando se agote, tus publicaciones y los Insights en X se detienen.',
        'cta' => 'Añade saldo ahora o sube el límite mensual en los ajustes de facturación.',
        'button' => 'Añadir saldo',
    ],

    'wallet_low_balance' => [
        'subject' => 'Tu saldo está bajo: :balance',
        'title' => 'Saldo bajo',
        'heading' => 'Saldo bajo',
        'intro' => 'Tu saldo es :balance. Tus publicaciones y los Insights en X se pagan con él.',
        'cta' => 'Añade saldo antes de que se agote para que tus publicaciones y los Insights en X sigan funcionando.',
        'button' => 'Añadir saldo',
    ],

    'wallet_posts_at_risk' => [
        'subject' => '{1} :count publicación programada en X podría no publicarse|[0,*] :count publicaciones programadas en X podrían no publicarse',
        'title' => 'Publicaciones de X que podrían no publicarse',
        'heading' => 'Publicaciones de X que podrían no publicarse',
        'intro' => 'Publicar las publicaciones de X programadas para las próximas 24 horas cuesta :cost, y tu saldo es :balance.',
        'posts_label' => '{1} :count publicación programada: :times (:timezone)|[0,*] :count publicaciones programadas: :times (:timezone)',
        'cta' => 'Añade saldo para que se publiquen a tiempo.',
        'button' => 'Añadir saldo',
    ],

    'wallet_posts_blocked' => [
        'subject' => '{1} :count publicación de X no se publicó: saldo insuficiente|[0,*] :count publicaciones de X no se publicaron: saldo insuficiente',
        'title' => 'Publicaciones de X no publicadas',
        'heading' => 'Publicaciones de X no publicadas',
        'intro' => '{1} Tu saldo es :balance y publicar esta publicación de X cuesta :cost, así que no se publicó.|[0,*] Tu saldo es :balance y publicar estas publicaciones de X cuesta :cost, así que no se publicaron.',
        'cta' => 'Añade saldo, abre cada publicación y elige Reintentar.',
        'button' => 'Añadir saldo',
    ],

];
