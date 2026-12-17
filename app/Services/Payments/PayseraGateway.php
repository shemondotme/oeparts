<?php

namespace App\Services\Payments;

use App\Services\Instance\Capability;
use App\Services\Instance\SafeMode;
use App\Services\SettingsService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * The HTTP side of Paysera Checkout Modern, with no knowledge of orders or invoices.
 *
 * Checkout Modern is a two-step flow: POST /orders first, then POST /payment-links against the returned
 * order_id. Paysera hosts the payment form, so the caller only needs the returned `payment_URL`.
 * Extracted from PaymentService so the same code can serve a storefront order, a custom invoice or a
 * free-standing payment link (see PaymentLinkService).
 */
class PayseraGateway
{
    // Paysera's docs list a single base URL for both sandbox and live — environment is distinguished only by
    // which client_id/client_secret pair is configured, not by a different host.
    public const API_BASE = 'https://api.paysera.com';

    public const TOKEN_URL = 'https://api.paysera.com/auth/realms/Paysera/protocol/openid-connect/token';

    public function __construct(private SettingsService $settings) {}

    /**
     * Refuse (SafeMode) or fail (no credentials) BEFORE any request is made. Paysera has no sandbox host, so a
     * copy of the shop must not reach it at all.
     *
     * @throws \RuntimeException
     */
    public function assertUsable(): void
    {
        app(SafeMode::class)->assertPaymentAllowed(Capability::UsePaysera);

        if ($this->clientId() === '' || $this->clientSecret() === '') {
            throw new \RuntimeException('Paysera credentials not configured.');
        }
    }

    /** Can a payment be opened right now? (credentials set, and this is not a copy of the shop). Never throws. */
    public function isReady(): bool
    {
        return app(SafeMode::class)->allows(Capability::UsePaysera)
            && $this->clientId() !== ''
            && $this->clientSecret() !== '';
    }

    /**
     * Create a Paysera order plus a hosted payment link for it.
     *
     * @param  array{
     *     reference: string,
     *     amount_minor: int,
     *     currency: string,
     *     name: string,
     *     locale: string,
     *     success_url: string,
     *     failure_url: string,
     *     email?: ?string,
     *     wallet?: ?string,
     *     log?: array<string, mixed>,
     * }  $params
     * @return array{order_id: string, payment_url: string, order: mixed, link: mixed}
     *
     * @throws \RuntimeException
     */
    public function createHostedLink(array $params): array
    {
        $this->assertUsable();

        $log = $params['log'] ?? [];
        $token = $this->authToken();

        $orderResponse = Http::withToken($token)
            ->timeout(15)->retry(3, 1000)
            ->post(self::API_BASE.'/merchant-order/integration/v1/orders', [
                'redirect_urls' => [
                    'success_url' => $params['success_url'],
                    'failure_url' => $params['failure_url'],
                    'callback_url' => route('webhooks.paysera'),
                ],
                'purchase' => [
                    'reference' => $params['reference'],
                    'amount' => $params['amount_minor'],
                    'currency' => $params['currency'],
                ],
            ]);

        $orderData = $orderResponse->json();

        // Paysera's own docs are inconsistent about the identifier's key: the response schema lists `id` (UUID)
        // while their PHP sample reads `$order['order_id']`. Accept either rather than fail every payment on
        // whichever one the API really returns.
        $payseraOrderId = is_array($orderData) ? ($orderData['order_id'] ?? $orderData['id'] ?? null) : null;

        if (! $orderResponse->successful() || ! $payseraOrderId) {
            Log::error('Paysera order creation failed', $log + ['response' => $orderData]);
            throw new \RuntimeException('Failed to create Paysera order.');
        }

        $linkPayload = [
            'order_id' => $payseraOrderId,
            'name' => $params['name'],
            'experience' => [
                'language' => $this->language($params['locale']),
            ],
            'purchase' => [
                'amount' => $params['amount_minor'],
            ],
            'payer_information' => array_filter([
                'email' => $params['email'] ?? null,
            ]),
        ];

        // Apple Pay / Google Pay are Paysera payment methods (keys `apple-pay`, `google-pay`);
        // `payment_details.key` pre-selects one and skips Paysera's method-selection screen. It is only a
        // preference: Paysera answers a validation error when the method is not enabled for this project (they
        // need the merchant's MCC / a card agreement, and never offer wallets in test mode), so that case falls
        // back to the normal hosted page below.
        $walletKey = $this->walletKey($params['wallet'] ?? null);
        if ($walletKey !== null) {
            $linkPayload['payment_details'] = ['key' => $walletKey];
        }

        // Retry only what is worth retrying (a dropped connection, a 5xx) — and hand a 4xx back as a response
        // instead of throwing: a "method not available" answer must reach the fallback below, not be retried.
        $sendLink = fn (array $payload) => Http::withToken($token)
            ->timeout(15)
            ->retry(
                3,
                1000,
                fn ($e) => $e instanceof ConnectionException
                    || ($e instanceof RequestException && $e->response->serverError()),
                throw: false,
            )
            ->post(self::API_BASE.'/checkout-payment-link/integration/v1/payment-links', $payload);

        $linkResponse = $sendLink($linkPayload);

        if ($walletKey !== null && $linkResponse->failed() && $linkResponse->status() < 500) {
            Log::warning('Paysera rejected the pre-selected wallet — falling back to the normal payment page', $log + [
                'wallet' => $walletKey,
                'status' => $linkResponse->status(),
                'response' => $linkResponse->json(),
            ]);

            unset($linkPayload['payment_details']);
            $linkResponse = $sendLink($linkPayload);
        }

        $linkData = $linkResponse->json();

        if (! $linkResponse->successful() || ! isset($linkData['payment_URL'])) {
            Log::error('Paysera payment link creation failed', $log + ['response' => $linkData]);
            throw new \RuntimeException('Failed to create Paysera payment link.');
        }

        return [
            'order_id' => (string) $payseraOrderId,
            'payment_url' => (string) $linkData['payment_URL'],
            'order' => $orderData,
            'link' => $linkData,
        ];
    }

    /**
     * Exchange the configured Client ID / Secret for a bearer token via Paysera's OAuth2 client-credentials
     * flow. Tokens last 3600s per Paysera's docs (no refresh token issued); cached for 55 minutes to stay
     * safely inside that expiry while avoiding a token round trip on every checkout.
     */
    public function authToken(): string
    {
        return $this->authTokenFor($this->clientId(), $this->clientSecret());
    }

    public function authTokenFor(string $clientId, string $clientSecret): string
    {
        $cacheKey = 'paysera_auth_token:'.md5($clientId.$clientSecret);

        return Cache::remember($cacheKey, now()->addMinutes(55), function () use ($clientId, $clientSecret) {
            $response = Http::asForm()->timeout(15)->post(self::TOKEN_URL, [
                'grant_type' => 'client_credentials',
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
            ]);

            if (! $response->successful() || ! $response->json('access_token')) {
                throw new \RuntimeException('Paysera authentication failed: HTTP '.$response->status());
            }

            return $response->json('access_token');
        });
    }

    /**
     * The Paysera payment-method key for a wallet the customer picked — only if the admin switched that wallet
     * on. Anything else means "let Paysera show its normal method list".
     */
    public function walletKey(?string $wallet): ?string
    {
        $setting = match ($wallet) {
            'apple-pay' => 'checkout.paysera_apple_pay_enabled',
            'google-pay' => 'checkout.paysera_google_pay_enabled',
            default => null,
        };

        if ($setting === null || ! filter_var($this->settings->get($setting, false), FILTER_VALIDATE_BOOLEAN)) {
            return null;
        }

        return $wallet;
    }

    /**
     * `experience.language` is REQUIRED on a Paysera payment link, and their docs only document ISO 639-1 codes
     * with "en" and "lt" as the examples — they never enumerate the supported set. This site also serves
     * de/fr/es; sending one Paysera doesn't recognise risks a 422 that blocks the whole payment, while falling
     * back to English merely shows the hosted page in English. Extend the list once a code is confirmed.
     */
    public function language(string $locale): string
    {
        return in_array($locale, ['en', 'lt'], true) ? $locale : 'en';
    }

    private function clientId(): string
    {
        return (string) $this->settings->get('payment.paysera_client_id', '');
    }

    private function clientSecret(): string
    {
        return (string) $this->settings->get('payment.paysera_client_secret', '');
    }
}
