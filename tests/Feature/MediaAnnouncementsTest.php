<?php

declare(strict_types=1);

use TelegramBotEssentials\Announcements\Models\Announcement;

dataset('media', [
    'photo' => [['photo' => [['file_id' => 'a', 'file_unique_id' => 'b', 'width' => 1, 'height' => 1]]]],
    'video' => [['video' => ['file_id' => 'a', 'file_unique_id' => 'b', 'width' => 1, 'height' => 1, 'duration' => 1]]],
    'document' => [['document' => ['file_id' => 'a', 'file_unique_id' => 'b']]],
]);

it('creates an announcement from a forwarded media post', function (array $media) {
    $bot = $this->adminInStep('createAnnouncement', ['lastPage' => 1]);

    $this->postWebhookUpdate($bot, $this->forwardedPost([...$media, 'caption' => 'Yalda sale {$typo}']))->assertOk();

    $announcement = Announcement::query()->sole();
    expect($announcement->message_id)->toBe(321)
        ->and($announcement->from_chat_id)->toBe(7000)
        ->and($announcement->message_text)->toBe('Yalda sale {$typo}')
        ->and($announcement->label)->toStartWith('Yalda')
        ->and($announcement->method)->toBe('copy')
        ->and($announcement->has_media)->toBeTrue();
})->with('media');

it('labels a post without a caption', function () {
    $bot = $this->adminInStep('createAnnouncement', ['lastPage' => 1]);

    $this->postWebhookUpdate($bot, $this->forwardedPost(['photo' => [['file_id' => 'a', 'file_unique_id' => 'b', 'width' => 1, 'height' => 1]]]))->assertOk();

    $announcement = Announcement::query()->sole();
    expect($announcement->message_text)->toBeNull()
        ->and($announcement->label)->toBe(__('tbe-announcements::announcements.main.values.media'));
});

it('replaces a text with a photo, moving off the text method', function (string $before, string $after) {
    $bot = $this->makeBot();
    $announcement = Announcement::factory()->create(['bot_id' => $bot->id, 'method' => $before]);
    $this->adminInStep('setMessage', ['announcement' => $announcement->id, 'lastPage' => 1], $bot);

    $this->postWebhookUpdate($bot, $this->forwardedPost([
        'photo' => [['file_id' => 'a', 'file_unique_id' => 'b', 'width' => 1, 'height' => 1]],
        'caption' => 'new',
    ]))->assertOk();

    $announcement->refresh();
    expect($announcement->message_id)->toBe(321)
        ->and($announcement->message_text)->toBe('new')
        ->and($announcement->has_media)->toBeTrue()
        ->and($announcement->method)->toBe($after);
})->with([['html', 'copy'], ['forward', 'forward']]);

it('offers the text method again once the photo is replaced with text', function () {
    $bot = $this->makeBot();
    $announcement = Announcement::factory()->create(['bot_id' => $bot->id, 'method' => 'copy', 'has_media' => true]);
    $this->adminInStep('setMessage', ['announcement' => $announcement->id, 'lastPage' => 1], $bot);

    $this->postWebhookUpdate($bot, $this->makeMessageUpdate('just text', peerId: 7000))->assertOk();

    expect($announcement->refresh()->has_media)->toBeFalse()
        ->and($announcement->message_text)->toBe('just text');
});

it('skips the text method for media', function (bool $hasMedia, string $next) {
    $bot = $this->makeBot();
    $announcement = Announcement::factory()->create(['bot_id' => $bot->id, 'method' => 'forward', 'has_media' => $hasMedia]);
    $this->grant($this->makeBotUser($bot, 7000), 'announcements.manage');

    $this->postWebhookUpdate($bot, $this->makeCallbackQueryUpdate(
        encodeCallback('ANNOUNCEMENTS', 'changeMethod', [$announcement->id, 'forward', 1]),
        peerId: 7000,
    ))->assertOk();

    expect($announcement->refresh()->method)->toBe($next);
})->with([[true, 'copy'], [false, 'html']]);

it('still refuses a photo where a label is expected', function () {
    $bot = $this->makeBot();
    $announcement = Announcement::factory()->create(['bot_id' => $bot->id, 'label' => 'old']);
    $this->adminInStep('change', ['announcement' => $announcement->id, 'target' => 'label', 'lastPage' => 1], $bot);

    $this->postWebhookUpdate($bot, $this->forwardedPost([
        'photo' => [['file_id' => 'a', 'file_unique_id' => 'b', 'width' => 1, 'height' => 1]],
        'caption' => 'new',
    ]))->assertOk();

    expect($announcement->refresh()->label)->toBe('old');
});
