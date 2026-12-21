<?php

declare(strict_types=1);

namespace Kikko\Paysera\Transfer;

use Kikko\Paysera\Exception\ValidationException;
use Kikko\Paysera\Http\ApiClient;

/**
 * Transfer API.
 *
 * Taban: https://wallet.paysera.com/transfer/rest/v1
 * Kimlik: MAC veya Paysera'nın kaydettiği SSL istemci sertifikası.
 * Kimlik bilgileri self-servis değildir; Paysera destek ekibi verir.
 * Yalnızca üretim vardır, gerçek para hareket eder.
 *
 * amount.amount resmi dokümanda string'dir. Bu istemci birim çevirmez;
 * Create Transfer sayfasındaki örnekle aynı ölçeği gönderin.
 */
final class TransferClient extends ApiClient
{
    /**
     * POST /transfers
     * Oluşan transfer görünmezdir; register/sign veya auto_process_to_done gerekir.
     *
     * @param array<string, mixed> $transfer
     * @return array<mixed>
     */
    public function createTransfer(array $transfer): array
    {
        foreach (['amount', 'beneficiary', 'payer'] as $field) {
            if (!isset($transfer[$field]) || !is_array($transfer[$field])) {
                throw new ValidationException($field . ' zorunlu nesne.');
            }
        }
        $amount = $transfer['amount'];
        if (!isset($amount['amount']) || !is_string($amount['amount']) || $amount['amount'] === '') {
            throw new ValidationException('amount.amount string olmalı. SDK bu alanı kuruşa çevirmez.');
        }
        if (!isset($amount['currency']) || !is_string($amount['currency']) || strlen($amount['currency']) !== 3) {
            throw new ValidationException('amount.currency ISO 4217 olmalı.');
        }

        return $this->request('POST', '/transfers', ['json' => $transfer]);
    }

    /**
     * GET /transfers/{id}
     *
     * @return array<mixed>
     */
    public function getTransfer(string $id): array
    {
        return $this->request('GET', '/transfers/' . rawurlencode($id));
    }

    /**
     * GET /transfers
     * debit_account_number veya credit_account_number zorunludur.
     *
     * @param array<string, mixed> $query
     * @return array<mixed>
     */
    public function listTransfers(array $query): array
    {
        $debit = $query['debit_account_number'] ?? null;
        $credit = $query['credit_account_number'] ?? null;
        $hasDebit = is_string($debit) && $debit !== '';
        $hasCredit = is_string($credit) && $credit !== '';
        if (!$hasDebit && !$hasCredit) {
            throw new ValidationException(
                'GET /transfers en az debit_account_number veya credit_account_number ister.'
            );
        }

        return $this->request('GET', '/transfers', ['query' => $query]);
    }

    /**
     * PUT /transfers/{id}/register
     *
     * @param array<string, mixed> $body convert_currency isteğe bağlıdır
     * @return array<mixed>
     */
    public function registerTransfer(string $id, array $body = []): array
    {
        return $this->sendAction($id, 'register', $body);
    }

    /**
     * PUT /transfers/{id}/reserve
     *
     * @param array<string, mixed> $body
     * @return array<mixed>
     */
    public function reserveTransfer(string $id, array $body = []): array
    {
        return $this->sendAction($id, 'reserve', $body);
    }

    /**
     * PUT /transfers/{id}/sign
     * İmza öncesi yanıttaki vop_check alanını okuyun. Eşleşme zayıfsa ödemeyi yapan kişiye gösterin.
     *
     * @param array<string, mixed> $body signature isteğe bağlıdır
     * @return array<mixed>
     */
    public function signTransfer(string $id, array $body = []): array
    {
        return $this->sendAction($id, 'sign', $body);
    }

    /**
     * DELETE /transfers/{id}
     * Durum rejected olur.
     *
     * @return array<mixed>
     */
    public function cancelTransfer(string $id): array
    {
        return $this->request('DELETE', '/transfers/' . rawurlencode($id));
    }

    /**
     * @param array<string, mixed> $body
     * @return array<mixed>
     */
    private function sendAction(string $id, string $action, array $body): array
    {
        $options = [];
        if ($body !== []) {
            $options['json'] = $body;
        }

        return $this->request('PUT', '/transfers/' . rawurlencode($id) . '/' . $action, $options);
    }
}
