<?php

namespace ZarulIzham\DuitNowQR;

use Carbon\Carbon;
use DateTime;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use ZarulIzham\DuitNowQR\Exceptions\BadRequest;
use ZarulIzham\DuitNowQR\Exceptions\InvalidProfile;
use ZarulIzham\DuitNowQR\Models\DuitNowQRTransaction;

class DuitNowQR
{
    protected static $authCallback;

    /**
     * Keys a profile must define itself. They decide which account is paid, so they never fall back
     * to the top level config.
     */
    protected const PROFILE_CREDENTIALS = [
        'client_id',
        'client_secret',
        'channel_token',
        'prefix_id',
        'qr_id',
        'api_key',
        'api_secret',
    ];

    protected ?string $profile = null;

    /**
     * Get an instance that uses the credentials in `duitnowqr.profiles.{profile}`. Null means the
     * top level config. The current instance is not changed.
     *
     * @throws InvalidProfile
     */
    public function profile(?string $profile): static
    {
        if ($profile !== null) {
            $missing = array_filter(
                self::PROFILE_CREDENTIALS,
                fn ($key) => blank(config("duitnowqr.profiles.$profile.$key"))
            );

            if ($missing) {
                throw InvalidProfile::missing($profile, $missing);
            }
        }

        $instance = clone $this;
        $instance->profile = $profile;

        return $instance;
    }

    protected function setting(string $key)
    {
        if ($this->profile === null) {
            return config("duitnowqr.$key");
        }

        return config("duitnowqr.profiles.{$this->profile}.$key") ?? config("duitnowqr.$key");
    }

    protected function tokenCacheKey(): string
    {
        return $this->profile === null ? 'duitnow_qr_token' : "duitnow_qr_token:{$this->profile}";
    }

    public function hasDashboardAuthCallback(): bool
    {
        return (bool) static::$authCallback;
    }

    public function auth(callable $callback): void
    {
        static::$authCallback = $callback;
    }

    public function authorizeDashboard(Request $request): bool
    {
        if (! static::$authCallback) {
            return false;
        }

        return (bool) call_user_func(static::$authCallback, $request);
    }

    public function authenticate()
    {
        $url = $this->setting('url') . '/api/oauth/v2.0/token';

        $response = Http::asForm()
            ->timeout(10)
            ->retry(3, 1000)
            ->withBasicAuth($this->setting('client_id'), $this->setting('client_secret'))
            ->withHeaders([
                'ClientID' => $this->setting('client_id'),
            ])->post($url, [
                'grant_type' => 'client_credentials',
                'scope' => 'resource.READ,resource.WRITE',
            ]);

        if (isset($response->object()->ResponseCode)) {
            throw new Exception($response->object()->ResponseMessage, 400);
        }

        return $response->object()->access_token;
    }

    public function generateQR($amount, $storeLabel, $referenceLabel, $consumerLabel, $terminalLabel, $referenceId = null, $expiryMinutes = 60, $referenceType = null, $pointInitiation = '12')
    {
        $token = Cache::remember($this->tokenCacheKey(), $this->setting('token_expiry'), fn() => $this->authenticate());

        $sourceReferenceNumber = $this->getSrcRefNo();

        if ($this->setting('version') == 2) {
            $url = $this->setting('url') . '/api/DuitNowQR/v2.0/GenQR/' . $sourceReferenceNumber;
        } else {
            $url = $this->setting('url') . '/api/DuitNowQR/v1.0/GenQR';
        }

        $headers = [
            'Authorization' => 'Bearer ' . $token,
            'Authentication' => $token,
            'AmBank-Timestamp' => now()->format('dmYHis'),
            'Channel-Token' => $this->setting('channel_token'),
            'srcRefNo' => $sourceReferenceNumber,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'ColourType' => $this->setting('colour_type'),
            'QRWidth' => 512,
            'QRHeight' => 512,
        ];

        $body = [
            'QRId' => $this->setting('qr_id'),
            'PointInitiation' => $pointInitiation,
            'TrxCurrency' => '458',
            'AdditionalDataFieldTemplate' => '1',
            'StoreLabel' => $storeLabel,
            'ReferenceLabel' => $referenceLabel,
            'ConsumerLabel' => $consumerLabel,
            'TerminalLabel' => $terminalLabel,
            'ExpiryMinutes' => $expiryMinutes,
        ];

        if ($amount) {
            $body['TrxAmount'] = number_format($amount, 2, '.', '');
        }

        $response = Http::withHeaders($headers)->withOptions([
            'debug' => false,
        ])
            ->timeout(10)
            ->retry(3, 1000)
            ->withBody(json_encode($body), 'application/json')
            ->post($url);

        if ($response->status() != 200) {
            throw new BadRequest($response['ResponseMessage']);
        }

        $this->saveTransaction($body, $response['QRString'], $response['QRCode'], $sourceReferenceNumber, $referenceId, $referenceType);

        return $response->json();
    }

    protected function getSrcRefNo()
    {
        $sequence = str_pad(Cache::increment('duitnow_qr_sequence'), 6, '0', STR_PAD_LEFT);

        return $this->setting('prefix_id') . date('dmY') . $sequence;
    }

    public function saveTransaction($body, $qrString, $qrCode, $sourceReferenceNumber, $referenceId = null, $referenceType = null)
    {
        return DuitNowQRTransaction::create([
            'request_payload' => $body,
            'amount' => $body['TrxAmount'] ?? null,
            'reference_id' => $referenceId,
            'reference_type' => $referenceType,
            'qr_string' => $qrString,
            'qr_code' => $this->setting('store_qr_code') ? $qrCode : null,
            'source_reference_number' => $sourceReferenceNumber,
            'transaction_status' => 'Created',
            // Only written for a named profile: apps without profiles may not have the column.
            ...($this->profile === null ? [] : ['profile' => $this->profile]),
        ]);
    }

    public function getStatus($qrString, $transactionDate)
    {
        $token = Cache::remember($this->tokenCacheKey(), $this->setting('token_expiry'), fn() => $this->authenticate());

        $sourceReferenceNumber = $this->getSrcRefNo();
        if ($this->setting('version') == 2) {
            $url = $this->setting('url') . "/api/MerchantQR/v2.0/GetQRNotification/$sourceReferenceNumber";
        } else {
            $url = $this->setting('url') . "/api/MerchantQR/v1.0/GetQTNotification/$sourceReferenceNumber";
        }

        $ambankTimestamp = now()->format('dmYHis');

        $headers = [
            'Authorization' => 'Bearer ' . $token,
            'Authentication' => $token,
            'AmBank-Timestamp' => $ambankTimestamp,
            'Channel-Token' => $this->setting('channel_token'),
            'srcRefNo' => $sourceReferenceNumber,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'Channel-APIKey' => $this->setting('api_key'),
        ];

        if (! $transactionDate instanceof DateTime) {
            try {
                $transactionDate = Carbon::createFromFormat('Y-m-d', $transactionDate);
            } catch (\Throwable $th) {
                throw new Exception('Failed to read transaction date. Please use format Y-m-d (Eg: 2024-12-31)');
            }
        }

        $body = [
            'QueryBy' => 'q',
            'QRString' => $qrString,
            'TrxDate' => $transactionDate->format('d/m/Y'),
            'TrxTimeStart' => $transactionDate->clone()->setTime(0, 1, 0)->format('H:i'),
            'TrxTimeEnd' => $transactionDate->clone()->setTime(23, 59, 59)->format('H:i'),
        ];

        $bodyEscaped = str_replace('\\', '', json_encode($body));

        if ($this->setting('version') == 2) {
            $headers['Ambank-Signature'] = $this->signature('/api/MerchantQR/v2.0/GetQRNotification/' . $sourceReferenceNumber, $ambankTimestamp, $body);
        } else {
            $headers['Ambank-Signature'] = $this->signature('/api/MerchantQR/v1.0/GetQTNotification/' . $sourceReferenceNumber, $ambankTimestamp, $body);
        }
        $response = Http::withHeaders($headers)->withOptions([
            'debug' => false,
        ])
            ->withBody($bodyEscaped, 'application/json')
            ->post($url);

        return $response->json();
    }

    public function getStatusByTransaction(DuitNowQRTransaction $duitNowQRTransaction, Carbon $transactionDate, $transactionTimeStart, $transactionTimeEnd)
    {
        $token = Cache::remember($this->tokenCacheKey(), $this->setting('token_expiry'), fn() => $this->authenticate());

        $sourceReferenceNumber = $this->getSrcRefNo();
        if ($this->setting('version') == 2) {
            $url = $this->setting('url') . "/api/MerchantQR/v2.0/GetQRNotification/$sourceReferenceNumber";
        } else {
            $url = $this->setting('url') . "/api/MerchantQR/v1.0/GetQTNotification/$sourceReferenceNumber";
        }

        $ambankTimestamp = now()->format('dmYHis');

        $headers = [
            'Authorization' => 'Bearer ' . $token,
            'Authentication' => $token,
            'AmBank-Timestamp' => $ambankTimestamp,
            'Channel-Token' => $this->setting('channel_token'),
            'srcRefNo' => $sourceReferenceNumber,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'Channel-APIKey' => $this->setting('api_key'),
        ];

        try {
            $transactionTimeStart = $transactionDate->clone()->setTimeFromTimeString($transactionTimeStart);
            $transactionTimeEnd = $transactionDate->clone()->setTimeFromTimeString($transactionTimeEnd);
        } catch (\Throwable $th) {
            throw new Exception('Failed to read transaction time. Please use format H:i (Eg: 23:00)');
        }

        $body = [
            'QueryBy' => 'q',
            'QRString' => $duitNowQRTransaction->qr_string,
            'TrxDate' => $transactionDate->format('d/m/Y'),
            'TrxTimeStart' => $transactionTimeStart->format('H:i'),
            'TrxTimeEnd' => $transactionTimeEnd->format('H:i'),
        ];

        $bodyEscaped = str_replace('\\', '', json_encode($body));

        if ($this->setting('version') == 2) {
            $headers['Ambank-Signature'] = $this->signature('/api/MerchantQR/v2.0/GetQRNotification/' . $sourceReferenceNumber, $ambankTimestamp, $body);
        } else {
            $headers['Ambank-Signature'] = $this->signature('/api/MerchantQR/v1.0/GetQTNotification/' . $sourceReferenceNumber, $ambankTimestamp, $body);
        }

        $response = null;
        try {
            $response = Http::withHeaders($headers)->withOptions([
                'debug' => false,
            ])
                ->withBody($bodyEscaped, 'application/json')
                ->post($url);
        } catch (\Throwable $th) {
        }

        return $this->storeRequeryStatus($duitNowQRTransaction, $sourceReferenceNumber, $transactionTimeStart, $transactionTimeEnd, $response);
    }

    public function signature($uri, $ambankTimestamp, $body): string
    {
        $header = [
            'alg' => 'HS256',
            'typ' => 'JWT',
            'uri' => $uri,
            'iat' => $ambankTimestamp,
        ];

        $headerString = preg_replace('/\s+/', '', json_encode($header, JSON_UNESCAPED_SLASHES));
        $bodyString = preg_replace('/\s+/', '', json_encode($body, JSON_UNESCAPED_SLASHES));

        $stringToHashBase64 = base64_encode($headerString) . '.' . base64_encode($bodyString);
        $stringToHashBase64 = str_replace('=', '', $stringToHashBase64);

        $hash_hmac = hash_hmac('sha256', $stringToHashBase64, $this->setting('api_secret'));
        $signatureHex = hex2bin($hash_hmac);
        $base64 = str_replace('=', '', base64_encode($signatureHex));

        return $base64;
    }

    public function storeRequeryStatus($duitNowQRTransaction, $sourceReferenceNumber, $transactionTimeStart, $transactionTimeEnd, $response)
    {
        $duitNowQRTransaction->requeries()->create([
            'source_reference_number' => $sourceReferenceNumber,
            'status_code' => $response?->status(),
            'response_payload' => $response?->body(),
            'transaction_date' => $transactionTimeStart->format('Y-m-d'),
            'transaction_time_start' => $transactionTimeStart->format('H:i:s'),
            'transaction_time_end' => $transactionTimeEnd->format('H:i:s'),
        ]);
    }
}
