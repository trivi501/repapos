<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    // API de WhatsApp Cloud (Meta). El token y el número de cada taller se capturan en Configuración.
    'whatsapp' => [
        'version' => env('WHATSAPP_GRAPH_VERSION', 'v23.0'),
    ],

    // Evolution API (open source, WhatsApp por QR) instalada en el mismo VPS. Ver deploy/EVOLUTION-API.md
    'evolution' => [
        'url' => env('EVOLUTION_URL'),            // ej. http://127.0.0.1:8080
        'key' => env('EVOLUTION_API_KEY'),        // la AUTHENTICATION_API_KEY de Evolution
        // dirección con la que Evolution llega a RepaPOS para avisar de los mensajes que llegan (autocontestador);
        // vacío = la de APP_URL
        'webhook_url' => env('EVOLUTION_WEBHOOK_URL'),
    ],

    // Cobro en pesos de la suscripción de los talleres. Sin la clave no se muestra. Ver deploy/MERCADO-PAGO.md
    'mercadopago' => [
        'token' => env('MERCADOPAGO_ACCESS_TOKEN'),
        // mientras se prueba: el único taller (número de cuenta) que ve los botones de pago
        'taller_prueba' => env('MERCADOPAGO_TALLER_PRUEBA'),
        // correo de la cuenta de comprador de prueba (con uno real, Mercado Pago rechaza el pago de prueba)
        'correo_prueba' => env('MERCADOPAGO_CORREO_PRUEBA'),
    ],

    // Cobro en dólares (y en pesos si no hay Mercado Pago). Sin las dos claves no se muestra. Ver deploy/STRIPE.md
    'stripe' => [
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        // con claves de prueba en producción, el único taller (número de cuenta) que ve los botones de pago
        'taller_prueba' => env('STRIPE_TALLER_PRUEBA'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
