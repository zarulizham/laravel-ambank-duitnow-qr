<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use ZarulIzham\DuitNowQR\Tests\TestCase;

uses(TestCase::class)->in(__DIR__);

/**
 * Main credentials, the published tables, and a fake bank that echoes the caller's client id in the
 * token and its QR id in the QR string.
 */
function setUpDuitNowQR(): void
{
    config()->set('cache.default', 'array');
    config()->set('duitnowqr', array_merge(config('duitnowqr'), [
        'url' => 'https://bank.test',
        'client_id' => 'main-client',
        'client_secret' => 'main-secret',
        'channel_token' => 'main-channel',
        'prefix_id' => 'MAIN',
        'qr_id' => 'MAIN-QR',
        'api_key' => 'main-key',
        'api_secret' => 'main-api-secret',
        'version' => 1,
    ]));

    (include __DIR__.'/../database/migrations/create_duitnow_qr_transactions.php.stub')->up();

    Http::preventStrayRequests();
    Http::fake([
        '*/api/oauth/v2.0/token' => fn (Request $request) => Http::response([
            'access_token' => 'token-'.$request->header('ClientID')[0],
        ]),
        '*/GenQR*' => fn (Request $request) => Http::response([
            'QRString' => 'QR-'.$request['QRId'],
            'QRCode' => 'base64',
        ]),
        '*/GetQTNotification/*' => Http::response([]),
    ]);
}

function expectedSignature(Request $request, string $secret): string
{
    $strip = fn (string $value) => str_replace('=', '', base64_encode($value));
    $header = json_encode([
        'alg' => 'HS256',
        'typ' => 'JWT',
        'uri' => parse_url($request->url(), PHP_URL_PATH),
        'iat' => $request->header('AmBank-Timestamp')[0],
    ], JSON_UNESCAPED_SLASHES);
    $body = json_encode($request->data(), JSON_UNESCAPED_SLASHES);

    return $strip(hash_hmac('sha256', $strip($header).'.'.$strip($body), $secret, true));
}
