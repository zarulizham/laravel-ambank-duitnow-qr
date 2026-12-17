<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use ZarulIzham\DuitNowQR\Facades\DuitNowQR;
use ZarulIzham\DuitNowQR\Models\DuitNowQRTransaction;

/*
 * Guards apps that never call profile(): same credentials, same cache keys, same payloads, and no
 * dependency on the optional `profile` column.
 */
beforeEach(function () {
    setUpDuitNowQR();
});

it('generates a QR with the top level credentials', function () {
    $response = DuitNowQR::generateQR(12.5, 'Store', 'REF1', 'CON1', null, 7, 15, 'App\\Models\\Bill');

    expect($response['QRString'])->toBe('QR-MAIN-QR');

    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/api/oauth/v2.0/token')
        && $request->header('ClientID') === ['main-client']
        && $request->header('Authorization') === ['Basic '.base64_encode('main-client:main-secret')]);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://bank.test/api/DuitNowQR/v1.0/GenQR'
        && $request->header('Authorization') === ['Bearer token-main-client']
        && $request->header('Channel-Token') === ['main-channel']
        && $request->header('srcRefNo') === ['MAIN'.date('dmY').'000001']
        && $request->data() === [
            'QRId' => 'MAIN-QR',
            'PointInitiation' => '12',
            'TrxCurrency' => '458',
            'AdditionalDataFieldTemplate' => '1',
            'StoreLabel' => 'Store',
            'ReferenceLabel' => 'REF1',
            'ConsumerLabel' => 'CON1',
            'TerminalLabel' => null,
            'ExpiryMinutes' => 15,
            'TrxAmount' => '12.50',
        ]);
});

it('keeps the existing token cache key', function () {
    DuitNowQR::generateQR(1, 'Store', 'REF1', 'CON1', null);

    expect(Cache::get('duitnow_qr_token'))->toBe('token-main-client');
});

it('stores a transaction on a table without the profile column', function () {
    expect(Schema::hasColumn('duitnow_qr_transactions', 'profile'))->toBeFalse();

    DuitNowQR::generateQR(1, 'Store', 'REF1', 'CON1', null, 7, 15, 'App\\Models\\Bill');

    expect(DuitNowQRTransaction::sole())
        ->reference_id->toEqual(7)
        ->qr_string->toBe('QR-MAIN-QR')
        ->transaction_status->toBe('Created');
});

it('requeries with the top level api key and secret', function () {
    Carbon::setTestNow('2026-12-17 10:00:00');

    DuitNowQR::getStatus('QR-MAIN-QR', now());

    Http::assertSent(function (Request $request) {
        if (! str_contains($request->url(), '/api/MerchantQR/v1.0/GetQTNotification/')) {
            return false;
        }

        return $request->header('Authorization') === ['Bearer token-main-client']
            && $request->header('Channel-Token') === ['main-channel']
            && $request->header('Channel-APIKey') === ['main-key']
            && $request->header('Ambank-Signature') === [expectedSignature($request, 'main-api-secret')];
    });
});
