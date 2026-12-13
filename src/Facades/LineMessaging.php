<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Facades;

use Arga\LaravelLine\Contracts\MessagingManager;
use Arga\LaravelLine\MessagingService;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \Arga\LaravelLine\Data\SendResult reply(string $replyToken, array<int, \Arga\LaravelLine\Messages\Message|array<string, mixed>> $messages, bool $notificationDisabled = false)
 * @method static \Arga\LaravelLine\Data\SendResult push(string $to, array<int, \Arga\LaravelLine\Messages\Message|array<string, mixed>> $messages, ?string $retryKey = null, bool $notificationDisabled = false)
 * @method static \Arga\LaravelLine\Data\SendResult multicast(array<int, string> $to, array<int, \Arga\LaravelLine\Messages\Message|array<string, mixed>> $messages, ?string $retryKey = null, bool $notificationDisabled = false)
 * @method static \Arga\LaravelLine\Data\SendResult broadcast(array<int, \Arga\LaravelLine\Messages\Message|array<string, mixed>> $messages, ?string $retryKey = null, bool $notificationDisabled = false)
 * @method static void showLoadingAnimation(string $chatId, int $loadingSeconds = 20)
 * @method static void markAsRead(string $markAsReadToken)
 * @method static \Arga\LaravelLine\Data\MessageQuota getQuota()
 * @method static \Arga\LaravelLine\Data\QuotaConsumption getQuotaConsumption()
 * @method static string retryKey()
 *
 * @see MessagingManager
 * @see MessagingService
 */
class LineMessaging extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return MessagingManager::class;
    }
}
