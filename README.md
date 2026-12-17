# AmBank Malaysia's National QR Payment repository for Laravel

## Installation

You can install the package via composer:

```bash
composer require zarulizham/laravel-duitnow-qr
```

You can publish and run the migrations with:

```bash
php artisan vendor:publish --tag="laravel-duitnow-qr-migrations"
php artisan migrate
```

You can publish the config file with:

```bash
php artisan vendor:publish --tag="laravel-duitnow-qr-config"
```

This is the contents of the `.env` file:

```env
DUITNOW_QR_CLIENT_ID=
DUITNOW_QR_CLIENT_SECRET=
DUITNOW_QR_CHANNEL_TOKEN=
DUITNOW_QR_PREFIX_ID=
DUITNOW_QR_QR_ID=
```

Optionally, you can publish the views using

```bash
php artisan vendor:publish --tag="laravel-duitnow-qr-views"
```

You can also publish the callback controller stub to your app:

```bash
php artisan vendor:publish --tag="laravel-duitnow-qr-controllers"
```

## Usage

```php
$duitNowQR = new ZarulIzham\DuitNowQR();
```

### Multiple profiles

Use a profile when one app collects into more than one AmBank account. Calls without `profile()` keep using the top level config, so existing apps need no change.

Add the profile to `config/duitnowqr.php`:

```php
'profiles' => [
	'hawker' => [
		'client_id' => env('DUITNOW_QR_HAWKER_CLIENT_ID'),
		'client_secret' => env('DUITNOW_QR_HAWKER_CLIENT_SECRET'),
		'channel_token' => env('DUITNOW_QR_HAWKER_CHANNEL_TOKEN'),
		'prefix_id' => env('DUITNOW_QR_HAWKER_PREFIX_ID'),
		'qr_id' => env('DUITNOW_QR_HAWKER_QR_ID'),
		'api_key' => env('DUITNOW_QR_HAWKER_API_KEY'),
		'api_secret' => env('DUITNOW_QR_HAWKER_API_SECRET'),
	],
],
```

All seven keys are required. A missing one throws `InvalidProfile`; it never falls back to the top level value. Other keys (`url`, `version`, `colour_type`, `token_expiry`, `store_qr_code`) are optional and fall back to the top level config.

Publish and run the migrations again to add the `profile` column to `duitnow_qr_transactions`. Only apps that use a named profile need it.

```php
DuitNowQR::profile('hawker')->generateQR(...);

// Requery with the profile that generated the QR. Null means the top level config.
DuitNowQR::profile($transaction->profile)->getStatus($transaction->qr_string, $transaction->created_at);
```

### Dashboard SPA (Transactions & Payments)

This package now provides a gated dashboard with Vue.js components and Bootstrap 5.3.

- Transactions page: list all transactions and open a transaction details page (with related payments).
- Payments page: list all payments with optional filters by `biz_id` or `end_id`.

Default URL:

```text
/duitnow-qr/dashboard
```

Set your access gate (for example in `AppServiceProvider::boot`):

```php
use DuitNowQR;

DuitNowQR::auth(function ($request) {
	return $request->user()
		&& $request->user()->role('Programmer');
});
```

> Dashboard and dashboard API access are denied by default. You must configure `DuitNowQR::auth(...)` and return `true` for authorized users. Dashboard API endpoints still require an authenticated user.

Dashboard route settings are configurable in `config/duitnowqr.php`:

```php
'dashboard' => [
	'path' => env('DUITNOW_QR_DASHBOARD_PATH', 'duitnow-qr/dashboard'),
	'middleware' => ['web'],
],
```

## Security Vulnerabilities

Please review [our security policy](../../security/policy) on how to report security vulnerabilities.

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.
