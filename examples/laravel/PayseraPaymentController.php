<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Kikko\Paysera\Checkout\Classic\CallbackResponse;
use Kikko\Paysera\Checkout\Classic\PaymentStatus;
use Kikko\Paysera\Exception\PayseraException;
use Kikko\Paysera\Laravel\Paysera;
use Kikko\Paysera\Support\Money;

/**
 * Kopyalayın: app/Http/Controllers/PayseraPaymentController.php
 *
 * Classic: başlat, callback, tarayıcı dönüşü.
 * Modern: ödeme linki ve ham gövdeli webhook.
 *
 * Sipariş tutarı bu örnekte önbellekte durur. Kendi tablonuz varsa
 * callback içindeki Cache::add satırını, paid_at boş olan tek satırı
 * güncelleyen bir UPDATE ile değiştirin. Aynı orderid ikinci kez kapanmasın.
 */
final class PayseraPaymentController
{
    public function start(Request $request): RedirectResponse|Response
    {
        $orderId = $this->orderId($request);
        if ($orderId instanceof Response) {
            return $orderId;
        }
        $amountMinor = $this->amountMinor($request);
        if ($amountMinor instanceof Response) {
            return $amountMinor;
        }

        $currency = 'EUR';
        $test = $this->testMode();
        Cache::put($this->orderKey($orderId), [
            'amount' => $amountMinor,
            'currency' => $currency,
            'test' => $test,
        ], now()->addDays(2));

        try {
            $signed = Paysera::classic()->paymentRequest([
                'orderid' => $orderId,
                'amount' => $amountMinor,
                'currency' => $currency,
                'accepturl' => route('paysera.accept'),
                'cancelurl' => route('paysera.cancel'),
                'callbackurl' => route('paysera.callback'),
                'paytext' => 'Sipariş ' . $orderId,
                'test' => $test,
            ]);
        } catch (PayseraException $e) {
            return $this->plain($e->getMessage(), 500);
        }

        return redirect()->away($signed->redirectUrl());
    }

    public function callback(Request $request): Response
    {
        try {
            $data = Paysera::classic()->parseCallback($this->classicPayload($request));
        } catch (PayseraException $e) {
            return $this->plain($e->getMessage(), 400);
        }

        $orderId = $data->orderId();
        if ($orderId === null || $orderId === '') {
            return $this->plain('Callback orderid içermiyor.', 400);
        }

        $expected = Cache::get($this->orderKey($orderId));
        if (!is_array($expected) || !isset($expected['amount'], $expected['currency'])) {
            return $this->plain('Bu orderid için bekleyen sipariş yok.', 404);
        }

        $amount = $expected['amount'];
        $currency = $expected['currency'];
        if ((!is_int($amount) && !(is_string($amount) && ctype_digit((string) $amount))) || !is_string($currency)) {
            return $this->plain('Sipariş kaydı bozuk.', 500);
        }

        $test = filter_var($expected['test'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if ($data->confirmsPayment($orderId, (int) $amount, $currency, $test)) {
            $first = Cache::add($this->paidKey($orderId), now()->toIso8601String(), now()->addDays(45));
            if ($first) {
                // İlk kapanış. Stok, fatura ve e-posta burada bir kez çalışır.
                // Order::query()->where('public_id', $orderId)->whereNull('paid_at')->update(['paid_at' => now()]);
            }

            return $this->ok();
        }

        if ($data->status() === PaymentStatus::Paid) {
            return $this->plain('İmza geçerli ancak tutar, para birimi veya test bayrağı uyuşmuyor.', 409);
        }

        return $this->ok();
    }

    public function accept(): Response
    {
        return response(
            'Tarayıcı ödeme sayfasından döndü. Sipariş, callback ss2 doğrulaması ve tutar kontrolünden sonra kapanır.',
            200,
            ['Content-Type' => 'text/plain; charset=UTF-8']
        );
    }

    public function cancel(): Response
    {
        return response(
            'Ödeme iptal edildi. Bu dönüş siparişi kapatmaz.',
            200,
            ['Content-Type' => 'text/plain; charset=UTF-8']
        );
    }

    public function modern(Request $request): RedirectResponse|Response
    {
        $orderId = $this->orderId($request);
        if ($orderId instanceof Response) {
            return $orderId;
        }
        $amountMinor = $this->amountMinor($request);
        if ($amountMinor instanceof Response) {
            return $amountMinor;
        }

        try {
            $checkout = Paysera::modern()->startCheckout(
                [
                    'purchase' => [
                        'reference' => $orderId,
                        'amount' => $amountMinor,
                        'currency' => 'EUR',
                    ],
                    'redirect_urls' => [
                        'success_url' => route('paysera.accept'),
                        'failure_url' => route('paysera.cancel'),
                        'callback_url' => route('paysera.modern.webhook'),
                    ],
                ],
                [
                    'name' => 'Sipariş ' . $orderId,
                    'experience' => ['language' => 'lit'],
                ]
            );
        } catch (PayseraException $e) {
            return $this->plain($e->getMessage(), 500);
        }

        $link = $checkout['payment_link'];
        $url = null;
        foreach (['payment_URL', 'payment_url', 'url'] as $key) {
            if (isset($link[$key]) && is_string($link[$key]) && $link[$key] !== '') {
                $url = $link[$key];
                break;
            }
        }
        if ($url === null) {
            return $this->plain('Ödeme bağlantısı üretilemedi.', 502);
        }

        return redirect()->away($url);
    }

    public function modernWebhook(Request $request): Response
    {
        try {
            $event = Paysera::modern()->parseWebhook($request->getContent(), $request->headers->all());
        } catch (PayseraException $e) {
            return $this->plain($e->getMessage(), 400);
        }

        $callbackId = $event->callbackId();
        if ($callbackId !== null && $callbackId !== '') {
            Cache::add('paysera.modern.callback.' . $callbackId, $event->qualifiedName(), now()->addDays(14));
        }

        return response()->noContent();
    }

    private function ok(): Response
    {
        return $this->plain(CallbackResponse::ok(), 200);
    }

    private function plain(string $body, int $status): Response
    {
        return response($body, $status, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    private function orderId(Request $request): string|Response
    {
        $orderId = $request->query('orderid', 'SIP-' . now()->format('YmdHis'));
        if (!is_string($orderId) || !preg_match('/^[A-Za-z0-9_-]{1,40}$/', $orderId)) {
            return $this->plain('orderid en fazla 40 karakter olabilir ve yalnızca harf, rakam, _ ve - içerebilir.', 400);
        }

        return $orderId;
    }

    private function amountMinor(Request $request): int|Response
    {
        $major = $request->query('amount', '10.00');
        if (!is_string($major) || !preg_match('/^\d+\.\d{2}$/', $major)) {
            return $this->plain('amount 10.00 biçiminde verilmelidir.', 400);
        }

        return Money::fromDecimal($major, 'EUR');
    }

    /**
     * (bool) "false" PHP'de true olur. Ortam dizgesi filter_var ile okunur.
     */
    private function testMode(): bool
    {
        return filter_var(config('paysera.checkout.classic.test'), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @return array<string, mixed>
     */
    private function classicPayload(Request $request): array
    {
        /** @var array<string, mixed> $payload */
        $payload = array_merge($request->query->all(), $request->request->all());

        return $payload;
    }

    private function orderKey(string $orderId): string
    {
        return 'paysera.order.' . $orderId;
    }

    private function paidKey(string $orderId): string
    {
        return 'paysera.paid.' . $orderId;
    }
}
