<?php

declare(strict_types=1);

namespace Kikko\Paysera\Pos;

use Kikko\Paysera\Exception\ValidationException;
use Kikko\Paysera\Http\ApiClient;

/**
 * POS API.
 *
 * Üretim: https://pos.paysera.com/eapi/v1
 * Demo: https://pos-demo.paysera.com/eapi/v1
 * Kimlik: Personal Access Token, Authorization: Bearer.
 * Token, POS hesabında /user/settings altından üretilir.
 *
 * Tutar örnekleri ana birim stringdir ("74.99"). Minor birime çevirmeyin.
 * Sayfalama: page (>=1) ve pageSize (1–100).
 */
final class PosClient extends ApiClient
{
    /**
     * GET /orders
     *
     * @param array<string, mixed> $query
     * @return array<mixed>
     */
    public function listOrders(array $query = []): array
    {
        return $this->request('GET', '/orders', ['query' => $query]);
    }

    /**
     * POST /orders
     * orderPositions en az bir kalem içermelidir.
     *
     * @param array<string, mixed> $order
     * @return array<mixed>
     */
    public function createOrder(array $order): array
    {
        if (!isset($order['orderPositions']) || !is_array($order['orderPositions']) || $order['orderPositions'] === []) {
            throw new ValidationException('orderPositions en az bir kalem içermeli.');
        }

        return $this->request('POST', '/orders', ['json' => $order]);
    }

    /**
     * GET /orders/{id}
     *
     * @return array<mixed>
     */
    public function getOrder(string $id): array
    {
        return $this->request('GET', '/orders/' . rawurlencode($id));
    }

    /**
     * PATCH /orders/{id}
     *
     * @param array<string, mixed> $patch
     * @return array<mixed>
     */
    public function updateOrder(string $id, array $patch): array
    {
        if ($patch === []) {
            throw new ValidationException('Güncellenecek en az bir alan gerekli.');
        }

        return $this->request('PATCH', '/orders/' . rawurlencode($id), ['json' => $patch]);
    }

    /**
     * POST /orders/{id}/cancel
     * Başarı 204 ve boş gövdedir. İptal geri alınamaz.
     *
     * @return array<mixed>
     */
    public function cancelOrder(string $id): array
    {
        return $this->request('POST', '/orders/' . rawurlencode($id) . '/cancel');
    }

    /**
     * GET /cash-registers
     *
     * @return array<mixed>
     */
    public function listCashRegisters(): array
    {
        return $this->request('GET', '/cash-registers');
    }

    /**
     * GET /invoices
     *
     * @param array<string, mixed> $query
     * @return array<mixed>
     */
    public function listInvoices(array $query = []): array
    {
        return $this->request('GET', '/invoices', ['query' => $query]);
    }
}
