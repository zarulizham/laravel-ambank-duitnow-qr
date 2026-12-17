<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use ZarulIzham\DuitNowQR\Exceptions\InvalidProfile;
use ZarulIzham\DuitNowQR\Facades\DuitNowQR;
use ZarulIzham\DuitNowQR\Models\DuitNowQRTransaction;

beforeEach(function () {
    setUpDuitNowQR();

    config()->set('duitnowqr.profiles.second', [
        'client_id' => 'second-client',
        'client_secret' => 'second-secret',
        'channel_token' => 'second-channel',
        'prefix_id' => 'SEC',
        'qr_id' => 'SECOND-QR',
        'api_key' => 'second-key',
        'api_secret' => 'second-api-secret',
    ]);

    (include __DIR__.'/../database/migrations/add_profile_to_duitnow_qr_transactions.php.stub')->up();
});

it('generates a QR with the credentials of the profile', function () {
    $response = DuitNowQR::profile('second')->generateQR(5, 'Store', 'REF1', 'CON1', null);

    expect($response['QRString'])->toBe('QR-SECOND-QR');

    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/api/oauth/v2.0/token')
        && $request->header('ClientID') === ['second-client']
        && $request->header('Authorization') === ['Basic '.base64_encode('second-client:second-secret')]);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://bank.test/api/DuitNowQR/v1.0/GenQR'
        && $request->header('Authorization') === ['Bearer token-second-client']
        && $request->header('Channel-Token') === ['second-channel']
        && str_starts_with($request->header('srcRefNo')[0], 'SEC'.date('dmY'))
        && $request['QRId'] === 'SECOND-QR');
});

it('caches one token per profile', function () {
    DuitNowQR::generateQR(1, 'Store', 'REF1', 'CON1', null);
    DuitNowQR::profile('second')->generateQR(1, 'Store', 'REF2', 'CON2', null);

    expect(Cache::get('duitnow_qr_token'))->toBe('token-main-client')
        ->and(Cache::get('duitnow_qr_token:second'))->toBe('token-second-client');
});

it('does not leak the profile into later calls', function () {
    DuitNowQR::profile('second')->generateQR(1, 'Store', 'REF1', 'CON1', null);

    expect(DuitNowQR::generateQR(1, 'Store', 'REF2', 'CON2', null)['QRString'])->toBe('QR-MAIN-QR');
});

it('stores the profile on the transaction', function () {
    DuitNowQR::profile('second')->generateQR(1, 'Store', 'REF1', 'CON1', null);
    DuitNowQR::generateQR(1, 'Store', 'REF2', 'CON2', null);

    expect(DuitNowQRTransaction::orderBy('id')->pluck('profile')->all())->toBe(['second', null]);
});

it('requeries with the api key and secret of the profile', function () {
    Carbon::setTestNow('2026-12-17 10:00:00');

    DuitNowQR::profile('second')->getStatus('QR-SECOND-QR', now());

    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/GetQTNotification/')
        && $request->header('Authorization') === ['Bearer token-second-client']
        && $request->header('Channel-Token') === ['second-channel']
        && $request->header('Channel-APIKey') === ['second-key']
        && $request->header('Ambank-Signature') === [expectedSignature($request, 'second-api-secret')]);
});

it('treats a null profile as the top level credentials', function () {
    expect(DuitNowQR::profile(null)->generateQR(1, 'Store', 'REF1', 'CON1', null)['QRString'])->toBe('QR-MAIN-QR');
});

it('lets a profile override the shared settings', function () {
    config()->set('duitnowqr.profiles.second.url', 'https://other-bank.test');

    DuitNowQR::profile('second')->generateQR(1, 'Store', 'REF1', 'CON1', null);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://other-bank.test/api/DuitNowQR/v1.0/GenQR');
});

it('refuses an unknown profile', function () {
    DuitNowQR::profile('missing');
})->throws(InvalidProfile::class);

it('refuses a profile with a blank credential instead of using the top level one', function (string $key) {
    config()->set("duitnowqr.profiles.second.$key", '');

    expect(fn () => DuitNowQR::profile('second'))->toThrow(InvalidProfile::class, $key);

    Http::assertNothingSent();
})->with(['client_id', 'client_secret', 'channel_token', 'prefix_id', 'qr_id', 'api_key', 'api_secret']);

it('can roll the profile column back', function () {
    (include __DIR__.'/../database/migrations/add_profile_to_duitnow_qr_transactions.php.stub')->down();

    expect(Schema::hasColumn('duitnow_qr_transactions', 'profile'))->toBeFalse();
});
