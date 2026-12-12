<?php

declare(strict_types=1);

return [
    'failed' => 'Estas credenciales no coinciden con nuestros registros.',
    'password' => 'La contraseña proporcionada es incorrecta.',
    'throttle' => 'Demasiados intentos de inicio de sesión. Inténtalo de nuevo en :seconds segundos.',
    'blocked' => 'Esta cuenta ha sido suspendida. Contacta con soporte si crees que es un error.',
    'blocked_title' => 'Tu cuenta está suspendida',
    'blocked_help' => 'Contacta con soporte si crees que es un error.',
    'blocked_contact' => 'Contactar con soporte',

    'flash' => [
        'welcome' => '¡Bienvenido a TryPost!',
        'welcome_trial' => '¡Bienvenido a TryPost! Tu prueba ha comenzado.',
    ],

    'legal' => 'Al continuar, aceptas nuestros <a href=":terms_url" target="_blank">Términos de Servicio</a> y <a href=":privacy_url" target="_blank">Política de Privacidad</a>.',

    'reviews' => [
        'eyebrow' => '5/5 en G2',
        'heading' => 'Amado por quienes publican cada día',
        'paulo_dantas' => [
            'role' => 'Fundador, chatadv.com.br',
            'quote' => 'La simplicidad de crear, organizar y distribuir contenido en todas las redes sociales. Con MCP podemos usar la IA que preferimos, como Claude o ChatGPT, para crear contenido y programarlo desde ahí.',
        ],
        'diego' => [
            'role' => 'CEO, Globalfy.com',
            'quote' => 'Me gusta lo fácil que es usar TryPost. Puedo crear una publicación directamente en Claude y luego usar el MCP para publicarla y programarla. Lo configuré en cinco minutos.',
        ],
        'luiz' => [
            'role' => 'Creador de contenido',
            'quote' => 'Me encanta lo fácil que es conectar mis herramientas y agentes de IA y programar mis publicaciones en 9 redes sociales en pocos minutos.',
        ],
        'pedro' => [
            'role' => 'Fundador, templated.io',
            'quote' => 'Muy fácil de usar e integrar. Con el MCP solo necesito la interfaz para conectar las cuentas de redes sociales.',
        ],
        'paulo_castellano' => [
            'role' => 'Fundador, changelogfy.com',
            'quote' => 'Me encanta la integración con MCP porque me permite organizar todas mis cuentas de redes sociales desde Claude o ChatGPT.',
        ],
    ],

    'or_continue_with' => 'O continuar con',
    'or_continue_with_email' => 'O continúa con correo',
    'google_login' => 'Iniciar sesión con Google',
    'google_signup' => 'Registrarse con Google',
    'github_login' => 'Iniciar sesión con GitHub',
    'github_signup' => 'Registrarse con GitHub',
    'oidc_login' => 'Iniciar sesión con :provider',
    'oidc_signup' => 'Registrarse con :provider',
    'oidc_group_denied' => 'Tu cuenta no pertenece a ningún grupo autorizado a usar esta aplicación.',
    'oidc_email_missing' => 'Tu proveedor de identidad no ha devuelto ninguna dirección de correo.',
    'oidc_email_unverified' => 'Tu dirección de correo no está verificada en tu proveedor de identidad.',
    'oidc_failed' => 'El inicio de sesión ha fallado. Inténtalo de nuevo.',
    'github_email_unavailable' => 'No fue posible obtener tu correo de GitHub. Haz tu correo público en GitHub o concede el permiso de correo y vuelve a intentar.',

    'login' => [
        'title' => 'Inicia sesión en TryPost',
        'page_title' => 'Iniciar sesión',
        'email' => 'Correo electrónico',
        'password' => 'Contraseña',
        'show_password' => 'Mostrar contraseña',
        'hide_password' => 'Ocultar contraseña',
        'forgot_password' => '¿Olvidaste tu contraseña?',
        'remember_me' => 'Recuérdame',
        'submit' => 'Iniciar sesión',
        'no_account' => '¿No tienes una cuenta?',
        'sign_up' => 'Regístrate',
    ],

    'register' => [
        'title' => 'Crea una cuenta de TryPost',
        'page_title' => 'Registro',
        'name' => 'Nombre',
        'name_placeholder' => 'Nombre completo',
        'email' => 'Correo electrónico',
        'password' => 'Contraseña',
        'show_password' => 'Mostrar contraseña',
        'hide_password' => 'Ocultar contraseña',
        'submit' => 'Crear cuenta',
        'has_account' => '¿Ya tienes una cuenta?',
        'log_in' => 'Iniciar sesión',
        'password_requirements' => [
            'min' => 'Al menos :count caracteres',
            'mixed_case' => 'Mayúsculas y minúsculas',
            'number' => 'Al menos 1 número',
            'symbol' => 'Al menos 1 símbolo',
        ],
    ],

    'forgot_password' => [
        'title' => 'Olvidé mi contraseña',
        'description' => 'Introduce tu correo para recibir un enlace de restablecimiento',
        'page_title' => 'Olvidé mi contraseña',
        'email' => 'Correo electrónico',
        'submit' => 'Enviar enlace de restablecimiento',
        'return_to' => 'O vuelve a',
        'log_in' => 'iniciar sesión',
    ],

    'reset_password' => [
        'title' => 'Restablecer contraseña',
        'description' => 'Introduce tu nueva contraseña',
        'page_title' => 'Restablecer contraseña',
        'email' => 'Correo electrónico',
        'password' => 'Contraseña',
        'confirm_password' => 'Confirmar contraseña',
        'confirm_placeholder' => 'Confirmar contraseña',
        'submit' => 'Restablecer contraseña',
    ],

    'verify_email' => [
        'title' => 'Verificar correo',
        'description' => 'Verifica tu correo electrónico haciendo clic en el enlace que acabamos de enviarte.',
        'page_title' => 'Verificación de correo',
        'link_sent' => 'Se ha enviado un nuevo enlace de verificación al correo electrónico proporcionado durante el registro.',
        'resend' => 'Reenviar correo de verificación',
        'log_out' => 'Cerrar sesión',
    ],

    'accept_invite' => [
        'page_title' => 'Aceptar invitación',
        'title' => '¡Has sido invitado!',
        'description' => 'Has sido invitado a unirte al workspace :workspace.',
        'workspace' => 'Workspace',
        'your_role' => 'Tu rol',
        'email' => 'Correo electrónico',
        'accept' => 'Aceptar invitación',
        'decline' => 'Rechazar invitación',
        'login_prompt' => 'Inicia sesión o crea una cuenta para aceptar esta invitación.',
        'log_in' => 'Iniciar sesión',
        'create_account' => 'Crear cuenta',
        'expired_title' => 'Esta invitación ya no es válida',
        'expired_description' => 'El workspace de esta invitación fue eliminado. Pide al propietario de la cuenta una nueva invitación si aún necesitas acceso.',
        'expired_action' => 'Ir al inicio',
    ],

];
