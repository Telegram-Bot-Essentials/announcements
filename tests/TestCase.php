<?php

declare(strict_types=1);

namespace TelegramBotEssentials\Announcements\Tests;

use TelegramBotEssentials\Announcements\TbeAnnouncementsServiceProvider;
use TelegramBotEssentials\Essence\Models\Bot;
use TelegramBotEssentials\Essence\Models\MessageMeta;
use TelegramBotEssentials\Essence\Testing\TestCase as EssenceTestCase;
use TelegramBotEssentials\Settings\TbeSettingsServiceProvider;

abstract class TestCase extends EssenceTestCase
{
    protected function getPackageProviders($app): array
    {
        return array_merge(parent::getPackageProviders($app), [
            TbeSettingsServiceProvider::class,
            TbeAnnouncementsServiceProvider::class,
        ]);
    }

    /**
     * An admin in the middle of the given step, with the message it resumes.
     *
     * @param  array<string, mixed>  $params
     */
    protected function adminInStep(string $method, array $params = [], ?Bot $bot = null): Bot
    {
        $bot ??= $this->makeBot();
        $meta = MessageMeta::query()->create(['chat_id' => 7000, 'message_id' => 5, 'message_text' => 'menu']);

        $this->grant($this->makeBotUser($bot, 7000, [
            'state' => encodeAnswerState('ANNOUNCEMENTS', $method, [...$params, 'message_meta' => $meta->id]),
        ]), 'announcements.manage');

        return $bot;
    }

    /**
     * A channel post forwarded to the bot, carrying $content instead of text.
     *
     * @param  array<string, mixed>  $content
     * @return array<string, mixed>
     */
    protected function forwardedPost(array $content): array
    {
        $update = $this->makeMessageUpdate('', peerId: 7000);
        unset($update['message']['text']);
        $update['message'] = [
            ...$update['message'],
            'message_id' => 321,
            'forward_origin' => [
                'type' => 'channel',
                'chat' => ['id' => -1001, 'type' => 'channel', 'title' => 'News'],
                'message_id' => 9,
                'date' => now()->timestamp,
            ],
            ...$content,
        ];

        return $update;
    }
}
