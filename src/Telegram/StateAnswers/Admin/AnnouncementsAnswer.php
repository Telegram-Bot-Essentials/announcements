<?php

namespace TelegramBotEssentials\Announcements\Telegram\StateAnswers\Admin;

use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Support\Str;
use Telegram\Bot\Exceptions\TelegramSDKException;
use TelegramBotEssentials\Announcements\Models\Announcement;
use TelegramBotEssentials\Announcements\Telegram\Features\Admin\AnnouncementsFeature;
use TelegramBotEssentials\Essence\Enums\AllowableFields;
use TelegramBotEssentials\Essence\Exceptions\InvalidPageNumber;
use TelegramBotEssentials\Essence\Exceptions\LogicException;
use TelegramBotEssentials\Essence\Services\TelegramPaginator;
use TelegramBotEssentials\Essence\Telegram\StateAnswers\StateAnswer;

class AnnouncementsAnswer extends StateAnswer
{
    protected string $type = 'ANNOUNCEMENTS';

    protected ?string $ability = 'announcements.manage';

    /** @var array<string> */
    protected array $allowedFields = [
        AllowableFields::TEXT->value,
    ];

    /** The media a message can carry, as Telegram names the fields. */
    private const array MEDIA_FIELDS = [
        'photo',
        'video',
        'animation',
        'document',
        'audio',
        'voice',
        'video_note',
        'sticker',
    ];

    /**
     * The announcement itself may be any post; labels and page numbers are text.
     *
     * @return array<string>
     */
    public function getAllowedFields(): array
    {
        return in_array($this->method, ['createAnnouncement', 'setMessage'], true)
            ? [...$this->allowedFields, ...self::MEDIA_FIELDS]
            : $this->allowedFields;
    }

    public function createAnnouncement(int $lastPage): void
    {
        $message = $this->messageAttributes();

        $announcement = Announcement::create([
            ...$message,
            'bot_user_id' => wHook()->user()->id,
            'label' => $message['message_text'] === null
                ? __('tbe-announcements::announcements.main.values.media')
                : Str::limit($message['message_text'], 8),
        ])->refresh();

        wHook()->conversation()->changeState();

        wHook()->api()->sendMessage([
            'chat_id' => wHook()->user()->telegramUser->peer_id,
            'text' => __('tbe-announcements::announcements.main.answers.created'),
            'reply_markup' => replyKeyboard(),
        ]);

        $this->requireMessageMeta()->updateAndContinueAction(
            AnnouncementsFeature::show($announcement, $lastPage)
        );
    }

    public function change(Announcement $announcement, string $target, int $lastPage = 1): void
    {
        $answer = wHook()->update()->message->text;
        $announcement->$target = $answer;
        $announcement->save();
        wHook()->conversation()->changeState();

        wHook()->api()->sendMessage([
            'chat_id' => wHook()->peerId(),
            'text' => __('tbe-announcements::announcements.main.answers.updated'),
            'parse_mode' => 'HTML',
            'reply_markup' => replyKeyboard(),
        ]);
        $this->requireMessageMeta()->updateAndContinueAction(
            AnnouncementsFeature::show($announcement, $lastPage)
        );
    }

    public function setMessage(Announcement $announcement, int $lastPage = 1): void
    {
        $announcement->fill($this->messageAttributes());

        // The text method would send the caption without its media.
        if ($announcement->has_media && $announcement->method === 'html') {
            $announcement->method = 'copy';
        }

        $announcement->save();

        wHook()->conversation()->changeState();

        wHook()->api()->sendMessage([
            'chat_id' => wHook()->peerId(),
            'text' => __('tbe-announcements::announcements.main.answers.updated'),
            'parse_mode' => 'HTML',
            'reply_markup' => replyKeyboard(),
        ]);
        $this->requireMessageMeta()->updateAndContinueAction(
            AnnouncementsFeature::show($announcement, $lastPage)
        );
    }

    /**
     * What an announcement keeps of the message the admin just sent. The
     * caption of a media post is its text, and is not checked for
     * placeholders: media is copied or forwarded, which never fills them in.
     *
     * @return array{from_chat_id: int, message_id: int, message_text: ?string, has_media: bool}
     */
    private function messageAttributes(): array
    {
        $message = wHook()->update()->message;
        if ($message === null || $message->from === null) {
            throw new LogicException('An announcement needs a message from an admin.');
        }

        $hasMedia = ! $message->has('text');

        if (! $hasMedia) {
            AnnouncementsFeature::assertPlaceholdersKnown($message->text);
        }

        return [
            'from_chat_id' => $message->from->id,
            'message_id' => $message->messageId,
            'message_text' => $hasMedia ? $message->caption : $message->text,
            'has_media' => $hasMedia,
        ];
    }

    /**
     * @throws LogicException
     * @throws TelegramSDKException
     * @throws BindingResolutionException
     * @throws InvalidPageNumber
     */
    public function setStartPage(): void
    {
        $page = wHook()->update()->message->text;
        $lastPage = Announcement::query()->paginate(perPage: 10)->lastPage();

        TelegramPaginator::validatePageInput($page, $lastPage);

        $data = AnnouncementsFeature::menu(intval($page));

        wHook()->conversation()->changeState();
        wHook()->api()->sendMessage([
            'chat_id' => wHook()->peerId(),
            'text' => __('tbe-announcements::announcements.main.answers.pageLoaded', ['page' => $page]),
            'reply_markup' => replyKeyboard(),
        ]);

        $this->requireMessageMeta()->updateAndContinueAction($data);
    }

    /**
     * @throws LogicException
     * @throws TelegramSDKException
     * @throws BindingResolutionException
     * @throws InvalidPageNumber
     */
    public function sendingSetPage(Announcement $announcement): void
    {
        $page = wHook()->update()->message->text;
        $lastPage = $announcement->targets()->paginate(perPage: 10)->lastPage();

        TelegramPaginator::validatePageInput($page, $lastPage);

        $data = AnnouncementsFeature::sendingAnnouncement($announcement, intval($page));

        wHook()->conversation()->changeState();
        wHook()->api()->sendMessage([
            'chat_id' => wHook()->peerId(),
            'text' => __('tbe-announcements::announcements.main.answers.pageLoaded', ['page' => $page]),
            'reply_markup' => replyKeyboard(),
        ]);

        $this->requireMessageMeta()->updateAndContinueAction($data);
    }
}
