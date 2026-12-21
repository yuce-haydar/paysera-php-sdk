<?php

declare(strict_types=1);

namespace PayseraSdk\Laravel\Facades;

use Illuminate\Support\Facades\Facade;
use PayseraSdk\Checkout\Classic\CheckoutClassicClient;
use PayseraSdk\Checkout\Modern\CheckoutModernClient;
use PayseraSdk\Delivery\DeliveryClient;
use PayseraSdk\Notification\AccountNotificationParser;
use PayseraSdk\OpenBanking\OpenBankingClient;
use PayseraSdk\Pos\PosClient;
use PayseraSdk\Recurring\RecurringBillingClient;
use PayseraSdk\Sms\LightSmsClient;
use PayseraSdk\Transfer\TransferClient;
use PayseraSdk\Wallet\WalletClient;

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
 * @see \PayseraSdk\PayseraClient
 */
final class Paysera extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \PayseraSdk\PayseraClient::class;
    }
}
