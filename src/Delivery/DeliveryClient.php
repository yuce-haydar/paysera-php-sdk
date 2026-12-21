<?php

declare(strict_types=1);

namespace Kikko\Paysera\Delivery;

use Kikko\Paysera\Exception\ValidationException;
use Kikko\Paysera\Http\ApiClient;

/**
 * Delivery API. Yalnızca Litvanya, Letonya ve Estonya.
 *
 * Taban: https://delivery-api.paysera.com/rest/v1
 * MAC id = project_id, MAC secret = sign_password.
 */
final class DeliveryClient extends ApiClient
{
    /**
     * POST /orders
     *
     * @param array<string, mixed> $order
     * @return array<mixed>
     */
    public function createOrder(array $order): array
    {
        if (!isset($order['project_id']) || !is_string($order['project_id']) || $order['project_id'] === '') {
            throw new ValidationException('project_id zorunlu.');
        }
        if (!isset($order['shipments']) || !is_array($order['shipments']) || $order['shipments'] === []) {
            throw new ValidationException('shipments zorunlu.');
        }
        $hasSender = isset($order['sender_id']) || isset($order['sender']);
        $hasReceiver = isset($order['receiver_id']) || isset($order['receiver']);
        if (!$hasSender || !$hasReceiver) {
            throw new ValidationException('Gönderici ve alıcı için sender/sender_id ve receiver/receiver_id gerekli.');
        }

        return $this->request('POST', '/orders', ['json' => $order]);
    }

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
     * PUT /gateways
     * from_country_code, to_country_code ve shipments zorunludur.
     *
     * @param array<string, mixed> $filter
     * @return array<mixed>
     */
    public function getGateways(array $filter): array
    {
        foreach (['from_country_code', 'to_country_code'] as $field) {
            if (!isset($filter[$field]) || !is_string($filter[$field]) || $filter[$field] === '') {
                throw new ValidationException($field . ' zorunlu.');
            }
        }
        if (!isset($filter['shipments']) || !is_array($filter['shipments'])) {
            throw new ValidationException('shipments zorunlu.');
        }

        return $this->request('PUT', '/gateways', ['json' => $filter]);
    }

    /**
     * GET /gateways/{id}
     *
     * @return array<mixed>
     */
    public function getGateway(int|string $id): array
    {
        return $this->request('GET', '/gateways/' . rawurlencode((string) $id));
    }

    /**
     * POST /orders/{id}/label
     *
     * @return array<mixed>
     */
    public function generateLabel(string $orderId): array
    {
        return $this->request('POST', '/orders/' . rawurlencode($orderId) . '/label');
    }

    /**
     * GET /orders/{id}/label
     * PDF gövdesini döndürür.
     */
    public function downloadLabel(string $orderId): string
    {
        return $this->requestRaw('GET', '/orders/' . rawurlencode($orderId) . '/label', [
            'accept' => 'application/pdf, application/json, */*',
        ]);
    }
}
