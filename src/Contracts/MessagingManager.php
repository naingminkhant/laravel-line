<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Contracts;

use Arga\LaravelLine\Data\GroupSummary;
use Arga\LaravelLine\Data\MessageQuota;
use Arga\LaravelLine\Data\Profile;
use Arga\LaravelLine\Data\QuotaConsumption;
use Arga\LaravelLine\Data\RichMenu;
use Arga\LaravelLine\Data\SendResult;
use Arga\LaravelLine\Data\StatelessAccessToken;
use Arga\LaravelLine\Exceptions\InvalidConfigurationException;
use Arga\LaravelLine\Exceptions\LineApiException;
use Arga\LaravelLine\Messages\Message;
use Illuminate\Http\Client\ConnectionException;
use InvalidArgumentException;

/**
 * A LINE Messaging API client.
 *
 * Every method that takes messages accepts 1 to 5 of them. Each one is a Message object
 * (TextMessage, StickerMessage) or a plain LINE message array.
 *
 * It also gets user and group profiles, manages rich menus and issues stateless channel access tokens.
 *
 * @see https://developers.line.biz/en/reference/messaging-api/
 */
interface MessagingManager
{
    /**
     * Reply to a webhook event, with the reply token from that event.
     *
     * @param  array<int, Message|array<string, mixed>>  $messages
     *
     * @throws InvalidArgumentException When the reply token is empty or there are not 1 to 5 valid messages.
     * @throws InvalidConfigurationException
     * @throws LineApiException
     * @throws ConnectionException
     */
    public function reply(string $replyToken, array $messages, bool $notificationDisabled = false): SendResult;

    /**
     * Send messages to one user, group chat or multi-person chat.
     *
     * @param  string  $to  A user ID, group ID or room ID.
     * @param  array<int, Message|array<string, mixed>>  $messages
     * @param  string|null  $retryKey  A UUID (see retryKey()). Send the same key again to retry safely.
     *
     * @throws InvalidArgumentException When the recipient is empty, the retry key is not a UUID,
     *                                  or there are not 1 to 5 valid messages.
     * @throws InvalidConfigurationException
     * @throws LineApiException
     * @throws ConnectionException
     */
    public function push(string $to, array $messages, ?string $retryKey = null, bool $notificationDisabled = false): SendResult;

    /**
     * Send the same messages to up to 500 users.
     *
     * @param  array<int, string>  $to  User IDs. Max 500.
     * @param  array<int, Message|array<string, mixed>>  $messages
     * @param  string|null  $retryKey  A UUID (see retryKey()). Send the same key again to retry safely.
     *
     * @throws InvalidArgumentException When there are not 1 to 500 user IDs, the retry key is not a UUID,
     *                                  or there are not 1 to 5 valid messages.
     * @throws InvalidConfigurationException
     * @throws LineApiException
     * @throws ConnectionException
     */
    public function multicast(array $to, array $messages, ?string $retryKey = null, bool $notificationDisabled = false): SendResult;

    /**
     * Send messages to every user who added your LINE Official Account as a friend.
     *
     * @param  array<int, Message|array<string, mixed>>  $messages
     * @param  string|null  $retryKey  A UUID (see retryKey()). Send the same key again to retry safely.
     *
     * @throws InvalidArgumentException When the retry key is not a UUID or there are not 1 to 5 valid messages.
     * @throws InvalidConfigurationException
     * @throws LineApiException
     * @throws ConnectionException
     */
    public function broadcast(array $messages, ?string $retryKey = null, bool $notificationDisabled = false): SendResult;

    /**
     * Show a loading animation in a one-on-one chat. It disappears after the given time
     * or when your next message arrives.
     *
     * @param  string  $chatId  The user ID. Group chats and multi-person chats are not supported.
     * @param  int  $loadingSeconds  5 to 60, in steps of 5.
     *
     * @throws InvalidArgumentException When the chat ID is empty or the time is not 5 to 60 in steps of 5.
     * @throws InvalidConfigurationException
     * @throws LineApiException
     * @throws ConnectionException
     */
    public function showLoadingAnimation(string $chatId, int $loadingSeconds = 20): void;

    /**
     * Mark the messages in a chat as read, up to the message the token belongs to.
     *
     * @param  string  $markAsReadToken  From the markAsReadToken property of a message webhook event.
     *
     * @throws InvalidArgumentException When the token is empty.
     * @throws InvalidConfigurationException
     * @throws LineApiException
     * @throws ConnectionException
     */
    public function markAsRead(string $markAsReadToken): void;

    /**
     * Get the target limit for sending messages this month.
     *
     * @throws InvalidConfigurationException
     * @throws LineApiException
     * @throws ConnectionException
     */
    public function getQuota(): MessageQuota;

    /**
     * Get how many messages were sent this month.
     *
     * @throws InvalidConfigurationException
     * @throws LineApiException
     * @throws ConnectionException
     */
    public function getQuotaConsumption(): QuotaConsumption;

    /**
     * Make a new retry key (a UUID v4) for push, multicast or broadcast.
     *
     * Keep it, for example in a queued job, and send the same key on every retry of the same request.
     * LINE then sends the messages only once.
     */
    public function retryKey(): string;

    /**
     * Get the profile of a user who added your LINE Official Account as a friend, or who sent it a message.
     *
     * @param  string  $userId  The user ID, from a webhook event. Not the LINE ID the user shows in the app.
     *
     * @throws InvalidArgumentException When the user ID is empty.
     * @throws InvalidConfigurationException
     * @throws LineApiException With status 404 when the user is not a friend, blocked the account,
     *                          or did not agree to share the profile.
     * @throws ConnectionException
     */
    public function getProfile(string $userId): Profile;

    /**
     * Get the name and icon of a group chat that your LINE Official Account is in.
     *
     * @throws InvalidArgumentException When the group ID is empty.
     * @throws InvalidConfigurationException
     * @throws LineApiException
     * @throws ConnectionException
     */
    public function getGroupSummary(string $groupId): GroupSummary;

    /**
     * Get the profile of a member of a group chat. It has no status message or language.
     *
     * @throws InvalidArgumentException When the group ID or user ID is empty.
     * @throws InvalidConfigurationException
     * @throws LineApiException With status 404 when the group or the member is not found.
     * @throws ConnectionException
     */
    public function getGroupMemberProfile(string $groupId, string $userId): Profile;

    /**
     * Get the profile of a member of a multi-person chat. It has no status message or language.
     *
     * @throws InvalidArgumentException When the room ID or user ID is empty.
     * @throws InvalidConfigurationException
     * @throws LineApiException With status 404 when the room or the member is not found.
     * @throws ConnectionException
     */
    public function getRoomMemberProfile(string $roomId, string $userId): Profile;

    /**
     * Create a rich menu. It has no image yet: upload one with uploadRichMenuImage().
     *
     * @param  array<string, mixed>  $richMenu  A LINE rich menu object: size, selected, name, chatBarText and areas.
     * @return string The ID of the new rich menu.
     *
     * @throws InvalidArgumentException When the rich menu is empty.
     * @throws InvalidConfigurationException
     * @throws LineApiException With status 400 and details when LINE does not accept the rich menu.
     * @throws ConnectionException
     */
    public function createRichMenu(array $richMenu): string;

    /**
     * Upload the image of a rich menu. Each rich menu takes one image, and it cannot be replaced.
     *
     * LINE wants a JPEG or PNG image, 800 to 2500 pixels wide, at least 250 pixels high, at least 1.45 times
     * as wide as it is high, and at most 1 MB.
     *
     * @param  string  $imageContents  The image file's contents, for example from file_get_contents().
     * @param  string  $contentType  "image/png" or "image/jpeg".
     *
     * @throws InvalidArgumentException When the rich menu ID or the image is empty, or the type is not PNG or JPEG.
     * @throws InvalidConfigurationException
     * @throws LineApiException With status 400 when the image breaks LINE's rules or the rich menu already has one.
     * @throws ConnectionException
     */
    public function uploadRichMenuImage(string $richMenuId, string $imageContents, string $contentType = 'image/png'): void;

    /**
     * Get the rich menus created with the Messaging API.
     *
     * @return list<RichMenu>
     *
     * @throws InvalidConfigurationException
     * @throws LineApiException
     * @throws ConnectionException
     */
    public function getRichMenuList(): array;

    /**
     * Get one rich menu.
     *
     * @throws InvalidArgumentException When the rich menu ID is empty.
     * @throws InvalidConfigurationException
     * @throws LineApiException With status 404 when there is no such rich menu.
     * @throws ConnectionException
     */
    public function getRichMenu(string $richMenuId): RichMenu;

    /**
     * Delete a rich menu.
     *
     * @throws InvalidArgumentException When the rich menu ID is empty.
     * @throws InvalidConfigurationException
     * @throws LineApiException With status 404 when there is no such rich menu.
     * @throws ConnectionException
     */
    public function deleteRichMenu(string $richMenuId): void;

    /**
     * Show a rich menu to every user who has no rich menu of their own. The rich menu needs an image.
     *
     * @throws InvalidArgumentException When the rich menu ID is empty.
     * @throws InvalidConfigurationException
     * @throws LineApiException
     * @throws ConnectionException
     */
    public function setDefaultRichMenu(string $richMenuId): void;

    /**
     * Get the ID of the default rich menu set with the Messaging API, or null when none is set.
     *
     * @throws InvalidConfigurationException
     * @throws LineApiException With status 403 when the default rich menu was set by another channel,
     *                          such as LINE Official Account Manager.
     * @throws ConnectionException
     */
    public function getDefaultRichMenuId(): ?string;

    /**
     * Remove the default rich menu set with the Messaging API.
     *
     * @throws InvalidConfigurationException
     * @throws LineApiException
     * @throws ConnectionException
     */
    public function cancelDefaultRichMenu(): void;

    /**
     * Show a rich menu to one user, in place of the default rich menu. The rich menu needs an image.
     *
     * @throws InvalidArgumentException When the user ID or rich menu ID is empty.
     * @throws InvalidConfigurationException
     * @throws LineApiException
     * @throws ConnectionException
     */
    public function linkRichMenuToUser(string $userId, string $richMenuId): void;

    /**
     * Remove the rich menu linked to one user. The user then sees the default rich menu, if there is one.
     *
     * @throws InvalidArgumentException When the user ID is empty.
     * @throws InvalidConfigurationException
     * @throws LineApiException
     * @throws ConnectionException
     */
    public function unlinkRichMenuFromUser(string $userId): void;

    /**
     * Issue a new stateless channel access token. It is valid for 15 minutes and cannot be revoked.
     *
     * Each call asks LINE for a new token. To have the client issue and cache tokens for you,
     * set the messaging.auth_mode setting to "stateless".
     *
     * @param  string|null  $clientId  The Messaging API channel ID. Defaults to the messaging.channel_id setting.
     * @param  string|null  $clientSecret  The channel secret. Defaults to the messaging.channel_secret setting.
     *
     * @throws InvalidConfigurationException When no channel ID or secret is given or set.
     * @throws LineApiException With status 400 when the channel ID or secret is wrong.
     * @throws ConnectionException
     */
    public function issueStatelessChannelAccessToken(?string $clientId = null, ?string $clientSecret = null): StatelessAccessToken;
}
