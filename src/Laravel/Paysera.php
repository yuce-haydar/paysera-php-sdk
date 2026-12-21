<?php

declare(strict_types=1);

namespace Kikko\Paysera\Laravel;

use Illuminate\Support\Facades\Facade;
use Kikko\Paysera\Checkout\Classic\CheckoutClassicClient;
use Kikko\Paysera\Checkout\Modern\CheckoutModernClient;
use Kikko\Paysera\Delivery\DeliveryClient;
use Kikko\Paysera\Notification\AccountNotificationParser;
use Kikko\Paysera\OpenBanking\OpenBankingClient;
use Kikko\Paysera\Pos\PosClient;
use Kikko\Paysera\Recurring\RecurringBillingClient;
use Kikko\Paysera\Sms\LightSmsClient;
use Kikko\Paysera\Transfer\TransferClient;
use Kikko\Paysera\Wallet\WalletClient;

/**
 * @method static CheckoutClassicClient classic()
 * @method static CheckoutModernClient modern()
 * @method static TransferClient transfers()
 * @method static WalletClient wallet()
 * @method static RecurringBillingClient recurring()
 * @method static DeliveryClient delivery()
 * @method static PosClient pos()
 * @method static LightSmsClient sms()
 * @method static OpenBankingClient openBanking()
 * @method static AccountNotificationParser notifications()
 *
 * @see \Kikko\Paysera\PayseraClient
 */
final class Paysera extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Kikko\Paysera\PayseraClient::class;
    }
}
