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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'firebase' => [
        'auth_enabled' => env('FIREBASE_AUTH_ENABLED', false),
    ],

    'shipping' => [
        'key' => env('SHIPPING_API_KEY'),
        'base_url' => env('SHIPPING_BASE_URL'),
    ],

    'emailjs' => [
        'enabled' => (bool) env('EMAILJS_ENABLED', false),
        'url' => env('EMAILJS_URL', 'https://api.emailjs.com/api/v1.0/email/send'),
        'service_id' => env('EMAILJS_SERVICE_ID'),
        'template_id' => env('EMAILJS_TEMPLATE_ID'),
        'public_key' => env('EMAILJS_PUBLIC_KEY'),
        'access_token' => env('EMAILJS_ACCESS_TOKEN'),
        'from_email' => env('EMAILJS_FROM_EMAIL', env('MAIL_FROM_ADDRESS')),
        'from_name' => env('EMAILJS_FROM_NAME', env('MAIL_FROM_NAME', 'Fashionku')),
    ],

    'turnstile' => [
        'enabled' => (bool) env('TURNSTILE_ENABLED', false),
        'secret' => env('TURNSTILE_SECRET_KEY'),
        'sitekey' => env('TURNSTILE_SITE_KEY', env('VITE_TURNSTILE_SITE_KEY')),

        // Mode uji resmi Cloudflare: widget & secret "always pass".
        // Dipakai untuk local/CI karena sitekey produksi hanya bisa dipakai di
        // domain yang terdaftar di dashboard Turnstile. Otomatis diabaikan saat
        // APP_ENV=production.
        'test_mode' => (bool) env('TURNSTILE_TEST_MODE', false),
        'test_sitekey' => env('TURNSTILE_TEST_SITE_KEY', '1x00000000000000000000AA'),
        'test_secret' => env('TURNSTILE_TEST_SECRET_KEY', '1x0000000000000000000000000000000AA'),

        // Daftar hostname yang diizinkan mengirim token (dipisah koma).
        // Kosong = otomatis memakai hostname app.url + hostname request aktif.
        'hostnames' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('TURNSTILE_HOSTNAMES', ''))
        ))),

        // Action yang dikirim widget dan wajib divalidasi di siteverify.
        'actions' => [
            'otp_request' => 'otp_request',
            'otp_resend' => 'otp_resend',
            'otp_verify' => 'otp_verify',
            'password_change' => 'password_change',
        ],

        // Batas waktu (detik) request ke Cloudflare Siteverify.
        'timeout' => (int) env('TURNSTILE_TIMEOUT', 5),
        // TTL cache penanda token sudah dipakai (anti replay), detik.
        'replay_ttl' => (int) env('TURNSTILE_REPLAY_TTL', 600),

        // Login panel admin tidak memakai CAPTCHA (dan tidak memakai OTP).
        // Set false bila admin tetap harus menyelesaikan verifikasi keamanan.
        'skip_for_admin' => (bool) env('TURNSTILE_SKIP_ADMIN', true),
    ],

];
