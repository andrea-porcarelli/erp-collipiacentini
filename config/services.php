<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'stripe' => [
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
    ],

    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_ID'),
        'group_id' => env('TELEGRAM_GROUP_ID'),
        'error_chat_id' => env('TELEGRAM_ERROR_CHAT_ID'),
    ],

    'fatture_in_cloud' => [
        'access_token' => env('FIC_ACCESS_TOKEN'),
        'company_id' => env('FIC_COMPANY_ID'),
        'api_base' => env('FIC_API_BASE', 'https://api-v2.fattureincloud.it'),
        // ID del "Conto di saldo" di FIC su cui registrare l'incasso Stripe.
        // Si prende da GET /c/{company}/info/payment_accounts (o da Impostazioni → Conti di saldo
        // sull'interfaccia FIC). Senza questo valore la bozza viene creata come "non pagata"
        // per evitare il 422 di FIC ("necessario impostare il conto di saldo").
        'payment_account_id' => env('FIC_PAYMENT_ACCOUNT_ID'),
        // Codice SdI del metodo di pagamento per la fattura elettronica (MP01..MP23).
        // Default MP08 = carta di credito (Stripe). Ammessi anche MP05 (bonifico), MP01 (contanti), ecc.
        // FIC convalida questo campo anche quando la fattura è salvata come bozza.
        'ei_payment_method' => env('FIC_EI_PAYMENT_METHOD', 'MP08'),
    ],

];
