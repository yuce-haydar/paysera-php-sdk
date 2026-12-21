<?php

declare(strict_types=1);

namespace Kikko\Paysera\Wallet;

use Kikko\Paysera\Exception\ValidationException;
use Kikko\Paysera\Http\ApiClient;

/**
 * Wallet API.
 *
 * Taban: https://wallet.paysera.com/rest/v1
 * Kimlik: MAC. Birçok okuma ek scope ister (balance, statements).
 * Ödeme `price` alanı kuruş cinsinden tam sayıdır. `price_decimal` ana birim stringidir.
 * Hata kodları: invalid_request 400, unauthorized 401, forbidden 403, not_found 404, invalid_state 409.
 * Ödeme callback'i 200 bekler ve idempotent olmalıdır.
 */
final class WalletClient extends ApiClient
{
    /**
     * GET /wallet/{walletId}
     * walletId sayı veya "me" olabilir.
     *
     * @return array<mixed>
     */
    public function getWallet(string $walletId = 'me'): array
    {
        return $this->request('GET', '/wallet/' . rawurlencode($walletId));
    }

    /**
     * GET /wallet?email=... veya phone, account_number ve dokümandaki diğer tekil aramalar.
     * Yalnızca bir sorgu parametresi gönderilmelidir.
     *
     * @param array<string, scalar> $query
     * @return array<mixed>
     */
    public function findWallet(array $query): array
    {
        $present = array_filter($query, static fn (mixed $value): bool => $value !== null && $value !== '');
        if (count($present) !== 1) {
            throw new ValidationException('GET /wallet aramasında tam olarak bir parametre olmalı.');
        }

        return $this->request('GET', '/wallet', ['query' => $query]);
    }

    /**
     * GET /wallets
     *
     * @param array<string, mixed> $query
     * @return array<mixed>
     */
    public function listWallets(array $query = []): array
    {
        return $this->request('GET', '/wallets', ['query' => $query]);
    }

    /**
     * GET /wallet/{walletId}/balance
     * Scope: balance veya balance_offline.
     *
     * @param array<string, mixed> $query convert_to, show_historical_currencies
     * @return array<mixed>
     */
    public function getBalance(string $walletId, array $query = []): array
    {
        return $this->request('GET', '/wallet/' . rawurlencode($walletId) . '/balance', ['query' => $query]);
    }

    /**
     * GET /wallet/{walletId}/statements
     * Scope: statements veya recent statements. limit 1–200.
     *
     * @param array<string, mixed> $query
     * @return array<mixed>
     */
    public function getStatements(string $walletId, array $query = []): array
    {
        return $this->request('GET', '/wallet/' . rawurlencode($walletId) . '/statements', ['query' => $query]);
    }

    /**
     * GET /wallet/{walletId}/reservation-statements
     *
     * @param array<string, mixed> $query
     * @return array<mixed>
     */
    public function getReservationStatements(string $walletId, array $query = []): array
    {
        return $this->request(
            'GET',
            '/wallet/' . rawurlencode($walletId) . '/reservation-statements',
            ['query' => $query]
        );
    }

    /**
     * GET /wallet/{walletId}/sufficient-amount?amount={kuruş}&currency={kod}
     * Scope: check_has_sufficient_balance.
     *
     * @return array<mixed>
     */
    public function hasSufficientAmount(string $walletId, int $amountCents, string $currency): array
    {
        if ($amountCents < 1) {
            throw new ValidationException('amount kuruş olarak 1 veya daha büyük olmalı.');
        }
        if (!preg_match('/^[A-Za-z]{3}$/', $currency)) {
            throw new ValidationException('currency ISO 4217 olmalı.');
        }

        return $this->request('GET', '/wallet/' . rawurlencode($walletId) . '/sufficient-amount', [
            'query' => [
                'amount' => $amountCents,
                'currency' => strtoupper($currency),
            ],
        ]);
    }

    /**
     * PUT /wallet/{walletId}
     * Scope: manage_account. Açıklama güncellemesi.
     *
     * @param array<string, mixed> $body
     * @return array<mixed>
     */
    public function updateWallet(string $walletId, array $body): array
    {
        return $this->request('PUT', '/wallet/' . rawurlencode($walletId), ['json' => $body]);
    }

    /**
     * POST /payment
     * price kuruştur. beneficiary verilmezse ödeme istemcinin kendi hesabına gider.
     * status=new kayıtlar bir ay sonra silinir.
     *
     * @param array<string, mixed> $payment
     * @return array<mixed>
     */
    public function createPayment(array $payment): array
    {
        return $this->request('POST', '/payment', ['json' => $payment]);
    }

    /**
     * POST /transaction
     *
     * @param array<string, mixed> $transaction
     * @return array<mixed>
     */
    public function createTransaction(array $transaction): array
    {
        return $this->request('POST', '/transaction', ['json' => $transaction]);
    }

    /**
     * POST /allowance
     * Kullanıcı etkileşimi olmadan tahsilat yetkisi. Aynı cüzdanda tek aktif allowance olur.
     *
     * @param array<string, mixed> $allowance
     * @return array<mixed>
     */
    public function createAllowance(array $allowance): array
    {
        return $this->request('POST', '/allowance', ['json' => $allowance]);
    }

    /**
     * POST /currency-conversion
     * Scope: CLIENT_CONVERT_CURRENCY (Paysera) ve CONVERT_CURRENCY (cüzdan sahibi).
     *
     * @param array<string, mixed> $conversion
     * @return array<mixed>
     */
    public function convertCurrency(array $conversion): array
    {
        foreach (['account_number', 'from_currency', 'to_currency'] as $field) {
            if (!isset($conversion[$field]) || !is_string($conversion[$field]) || $conversion[$field] === '') {
                throw new ValidationException($field . ' zorunlu.');
            }
        }
        $amountKeys = ['from_amount', 'from_amount_decimal', 'to_amount', 'to_amount_decimal'];
        $present = 0;
        foreach ($amountKeys as $key) {
            if (array_key_exists($key, $conversion) && $conversion[$key] !== null && $conversion[$key] !== '') {
                $present++;
            }
        }
        if ($present !== 1) {
            throw new ValidationException('Kur çevriminde from_amount, from_amount_decimal, to_amount veya to_amount_decimal alanlarından tam biri olmalı.');
        }

        return $this->request('POST', '/currency-conversion', ['json' => $conversion]);
    }
}
