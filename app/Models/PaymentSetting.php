<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;

class PaymentSetting extends Model
{
    protected $table = 'payment_settings';

    protected $fillable = [
        'company_id',
        'is_enabled',
        'advance_payment_type',
        'advance_payment_value',
        'currency',
        'is_stripe_enabled',
        'stripe_mode',
        'stripe_publishable_key',
        'stripe_secret_key',
        'stripe_webhook_secret',
        'is_paypal_enabled',
        'paypal_mode',
        'paypal_client_id',
        'paypal_client_secret',
        'paypal_app_id',
        'is_pay_later_enabled',
    ];

    protected $casts = [
        'is_enabled'            => 'boolean',
        'is_stripe_enabled'     => 'boolean',
        'is_paypal_enabled'     => 'boolean',
        'is_pay_later_enabled'  => 'boolean',
        'advance_payment_value' => 'float',
    ];

    public const PAYPAL_SUPPORTED_CURRENCIES = [
        'AUD', 'BRL', 'CAD', 'CNY', 'CZK', 'DKK', 'EUR', 'HKD', 'HUF',
        'ILS', 'JPY', 'MYR', 'MXN', 'TWD', 'NZD', 'NOK', 'PHP', 'PLN',
        'GBP', 'RUB', 'SGD', 'SEK', 'CHF', 'THB', 'USD',
    ];

    /**
     * Determine whether the configured currency is supported by PayPal Checkout.
     */
    public function isPaypalCurrencySupported(): bool
    {
        return in_array($this->getCurrencyCode(), self::PAYPAL_SUPPORTED_CURRENCIES, true);
    }

    public function company()
    {
        return $this->belongsTo(\App\Company::class, 'company_id');
    }

    /**
     * Check if at least one online payment gateway or Pay Later option is enabled.
     */
    public function isAnyGatewayEnabled(): bool
    {
        $hasStripe   = $this->is_stripe_enabled && !empty($this->stripe_secret_key);
        $hasPaypal   = $this->is_paypal_enabled && !empty($this->paypal_client_id) && !empty($this->paypal_client_secret);
        $hasPayLater = (bool) $this->is_pay_later_enabled;

        return $hasStripe || $hasPaypal || $hasPayLater;
    }

    /**
     * Calculate required advance deposit based on total amount and company rules.
     */
    public function calculateAdvanceAmount(float $totalAmount): float
    {
        if ($totalAmount <= 0) {
            return 0.00;
        }

        switch ($this->advance_payment_type) {
            case 'full':
                return round($totalAmount, 2);

            case 'fixed':
                $fixed = (float) $this->advance_payment_value;
                return round(min($fixed, $totalAmount), 2);

            case 'percentage':
            default:
                $percent = (float) ($this->advance_payment_value ?: 20);
                if ($percent >= 100) {
                    return round($totalAmount, 2);
                }
                return round(($totalAmount * ($percent / 100)), 2);
        }
    }

    /**
     * Get currency code (e.g. USD, EUR, GBP).
     */
    public function getCurrencyCode(): string
    {
        return strtoupper($this->currency ?: 'USD');
    }

    /**
     * Get currency symbol.
     */
    public function getCurrencySymbol(): string
    {
        $symbols = [
            'USD' => '$',
            'EUR' => '€',
            'GBP' => '£',
            'CAD' => 'CA$',
            'AUD' => 'A$',
            'PKR' => 'Rs.',
            'INR' => '₹',
            'AED' => 'AED ',
            'SAR' => 'SAR ',
        ];

        return $symbols[$this->getCurrencyCode()] ?? ($this->getCurrencyCode() . ' ');
    }

    /**
     * PayPal API Base URL according to sandbox / live mode.
     */
    public function getPaypalBaseUrl(): string
    {
        return ($this->paypal_mode === 'live')
            ? 'https://api-m.paypal.com'
            : 'https://api-m.sandbox.paypal.com';
    }

    /**
     * Fetch OAuth2 access token from PayPal REST API.
     */
    public function getPaypalAccessToken(): ?string
    {
        $clientId     = trim($this->paypal_client_id ?? '');
        $clientSecret = trim($this->paypal_client_secret ?? '');

        if (empty($clientId) || empty($clientSecret)) {
            return null;
        }

        $cacheKey = "paypal_token_company_{$this->company_id}_{$this->paypal_mode}";

        return Cache::remember($cacheKey, 28000, function () use ($clientId, $clientSecret) {
            try {
                $response = Http::asForm()
                    ->withBasicAuth($clientId, $clientSecret)
                    ->post($this->getPaypalBaseUrl() . '/v1/oauth2/token', [
                        'grant_type' => 'client_credentials'
                    ]);

                if ($response->successful()) {
                    return $response->json()['access_token'] ?? null;
                }
            } catch (\Exception $e) {
                \Log::error('PayPal OAuth token error: ' . $e->getMessage());
            }

            return null;
        });
    }
}
