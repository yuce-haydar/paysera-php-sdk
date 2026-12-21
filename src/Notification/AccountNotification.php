<?php

declare(strict_types=1);

namespace Kikko\Paysera\Notification;

/**
 * Doğrulanmış hesap hareketi bildirimi.
 *
 * Resmi örneklerde görülen alanlar: type, amount, currency, account, statement_id,
 * details, created_at, credit, transfer_id. Gelen her anahtar all() içindedir.
 */
final class AccountNotification
{
    /**
     * @param array<string, string> $parameters
     */
    public function __construct(private readonly array $parameters)
    {
    }

    /**
     * @return array<string, string>
     */
    public function all(): array
    {
        return $this->parameters;
    }

    public function get(string $key): ?string
    {
        return $this->parameters[$key] ?? null;
    }

    public function statementId(): ?string
    {
        return $this->get('statement_id');
    }

    public function type(): ?string
    {
        return $this->get('type');
    }

    public function amount(): ?string
    {
        return $this->get('amount');
    }

    public function currency(): ?string
    {
        return $this->get('currency');
    }

    public function account(): ?string
    {
        return $this->get('account');
    }

    public function isCredit(): bool
    {
        return $this->get('credit') === '1';
    }
}
