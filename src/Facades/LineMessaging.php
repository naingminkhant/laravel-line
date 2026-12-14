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
 * @method static \Arga\LaravelLine\Data\Profile getProfile(string $userId)
 * @method static \Arga\LaravelLine\Data\GroupSummary getGroupSummary(string $groupId)
 * @method static \Arga\LaravelLine\Data\Profile getGroupMemberProfile(string $groupId, string $userId)
 * @method static \Arga\LaravelLine\Data\Profile getRoomMemberProfile(string $roomId, string $userId)
 * @method static string createRichMenu(array<string, mixed> $richMenu)
 * @method static void uploadRichMenuImage(string $richMenuId, string $imageContents, string $contentType = 'image/png')
 * @method static list<\Arga\LaravelLine\Data\RichMenu> getRichMenuList()
 * @method static \Arga\LaravelLine\Data\RichMenu getRichMenu(string $richMenuId)
 * @method static void deleteRichMenu(string $richMenuId)
 * @method static void setDefaultRichMenu(string $richMenuId)
 * @method static string|null getDefaultRichMenuId()
 * @method static void cancelDefaultRichMenu()
 * @method static void linkRichMenuToUser(string $userId, string $richMenuId)
 * @method static void unlinkRichMenuFromUser(string $userId)
 * @method static \Arga\LaravelLine\Data\StatelessAccessToken issueStatelessChannelAccessToken(?string $clientId = null, ?string $clientSecret = null)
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
