<?php

declare(strict_types=1);

use Src\Payments\Payments\Infrastructure\Gateways\OnvoGateway;
use Src\Payments\Payments\Infrastructure\Gateways\PayPalGateway;

return [

    /*
    | Provider used for a new charge when the barbershop has not chosen a gateway (PA-02): "onvo" or "paypal".
    */
    'default_gateway' => env('PAYMENTS_DEFAULT_GATEWAY', 'onvo'),

    /*
    | Provider the platform charges the monthly rent with (RF-59): "onvo" or "paypal". It is one for the whole platform and does not depend on the
    | barbershop; it uses the same adapters and credentials as below, always in test mode (PA-09). The gateways of the reservations are the ones
    | each barbershop chose.
    */
    'rent_gateway' => env('RENT_PAYMENT_GATEWAY', 'onvo'),

    /*
    | Adapter of each provider, by the value of PaymentProvider. The adapters arrive with their own issues (ONVO Pay, PayPal)
    | and register themselves here; a provider without an adapter fails with PaymentGatewayNotConfiguredException.
    */
    'gateways' => [
        'onvo' => OnvoGateway::class,
        'paypal' => PayPalGateway::class,
    ],

    /*
    | ONVO Pay (RF-20). Only a test key (onvo_test_) is accepted: the adapter refuses a live one (PA-09). The return URL is where
    | the customer comes back after a 3DS check; the SINPE Móvil destination is the number ONVO Pay gives for the transfers.
    */
    'onvo' => [
        'secret_key' => env('ONVO_SECRET_KEY', ''),
        'base_url' => env('ONVO_BASE_URL') ?: 'https://api.onvopay.com/v1',
        'return_url' => env('ONVO_RETURN_URL', ''),
        'sinpe_destination' => env('ONVO_SINPE_DESTINATION') ?: '+506 70196686',
        // Signing secret (whsec_...) of the webhook endpoint registered in the ONVO Pay dashboard (RF-22). Empty: notices are refused with 503.
        'webhook_secret' => env('ONVO_WEBHOOK_SECRET', ''),
    ],

    /*
    | PayPal (RF-20), Orders API v2. Only the sandbox is accepted: the adapter refuses the live API (PA-09). PayPal charges in
    | dollars, so the adapter converts the colones with crc_per_usd (colones per dollar). The return and cancel URLs are where
    | PayPal sends the customer back; the system trusts nothing of what arrives there and asks PayPal for the state instead.
    */
    'paypal' => [
        'client_id' => env('PAYPAL_CLIENT_ID', ''),
        'client_secret' => env('PAYPAL_CLIENT_SECRET', ''),
        'base_url' => env('PAYPAL_BASE_URL') ?: 'https://api-m.sandbox.paypal.com',
        'return_url' => env('PAYPAL_RETURN_URL', ''),
        'cancel_url' => env('PAYPAL_CANCEL_URL', ''),
        'crc_per_usd' => env('PAYPAL_CRC_PER_USD') ?: '500',
        // Identifier of the webhook registered in the PayPal developer dashboard, which PayPal needs to verify a notice (RF-22). Empty: notices are refused with 503.
        'webhook_id' => env('PAYPAL_WEBHOOK_ID', ''),
    ],

];
