<?php

namespace TelegramBotEssentials\Announcements\Telegram\CallbackQueries\Admin;

use Telegram\Bot\Exceptions\TelegramSDKException;
use TelegramBotEssentials\Announcements\Models\Announcement;
use TelegramBotEssentials\Announcements\Models\AnnouncementTarget;
use TelegramBotEssentials\Announcements\Services\Broadcasts;
use TelegramBotEssentials\Announcements\Telegram\Features\Admin\AlertsFeature;
use TelegramBotEssentials\Announcements\Telegram\Features\Admin\AnnouncementsFeature;
use TelegramBotEssentials\Essence\Exceptions\InvalidPageNumber;
use TelegramBotEssentials\Essence\Models\MessageMeta;
use TelegramBotEssentials\Essence\Telegram\CallbackQueries\CallbackQuery;
use Throwable;

class AnnouncementsQuery extends CallbackQuery
{
    protected string $type = 'ANNOUNCEMENTS';

    protected ?string $ability = 'announcements.manage';

    /**
     * @throws InvalidPageNumber
     * @throws TelegramSDKException
     */
    public function start(int $page = 1, int $currentPage = 0): void
    {
        AnnouncementsFeature::menu(max(1, $page), $currentPage)->update();
    }

    public function createAnnouncement(int $lastPage = 1): void
    {
        $messageMeta = MessageMeta::makeWithCurrentMessage();
        $messageMeta->lockAction(__('tbe-announcements::announcements.main.lock-keys.creatingAnnouncement'));
        wHook()->conversation()->changeState(encodeAnswerState($this->type, 'createAnnouncement', [
            'lastPage' => $lastPage,
            'message_meta' => $messageMeta->id,
        ]));

        wHook()->api()->sendMessage([
            'chat_id' => wHook()->peerId(),
            'text' => AnnouncementsFeature::messagePrompt(),
            'reply_markup' => replyKeyboard(),
            'parse_mode' => 'HTML',
        ]);

        $this->answer(__('tbe-announcements::announcements.main.answers.creatingAnnouncement'));
    }

    /**
     * @throws TelegramSDKException
     */
    public function show(Announcement $announcement, int $lastPage = 1): void
    {
        AnnouncementsFeature::show($announcement, $lastPage)->update();
    }

    public function preview(Announcement $announcement): void
    {
        $announcement->sendTo(wHook()->peerId(), wHook()->user());

        $this->answer(__('tbe-announcements::announcements.main.answers.previewSent'));
    }

    public function change(Announcement $announcement, string $target, int $lastPage = 1): void
    {
        $messageMeta = MessageMeta::makeWithCurrentMessage();
        wHook()->conversation()->changeState(encodeAnswerState($this->type, 'change', [
            'announcement' => $announcement->id,
            'target' => $target,
            'lastPage' => $lastPage,
            'message_meta' => $messageMeta->id,
        ]));
        $messageMeta->lockAction(__('tbe-announcements::announcements.main.lock-keys.changingField', [
            'field' => __('tbe-announcements::announcements.main.fields.'.$target),
        ]));

        wHook()->api()->sendMessage([
            'chat_id' => wHook()->peerId(),
            'text' => __('tbe-announcements::announcements.main.text.enterField', [
                'field' => __('tbe-announcements::announcements.main.fields.'.$target),
            ]),
            'parse_mode' => 'HTML',
            'reply_markup' => replyKeyboard(),
        ]);
    }

    public function setMessage(Announcement $announcement, int $lastPage = 1): void
    {
        $messageMeta = MessageMeta::makeWithCurrentMessage();

        wHook()->conversation()->changeState(encodeAnswerState($this->type, 'setMessage', [
            'announcement' => $announcement->id,
            'lastPage' => $lastPage,
            'message_meta' => $messageMeta->id,
        ]));

        $messageMeta->lockAction(__('tbe-announcements::announcements.main.lock-keys.settingMessage'));

        wHook()->api()->sendMessage([
            'chat_id' => wHook()->peerId(),
            'text' => AnnouncementsFeature::messagePrompt(),
            'parse_mode' => 'HTML',
            'reply_markup' => replyKeyboard(),
        ]);
    }

    /**
     * @throws InvalidPageNumber
     */
    public function delete(Announcement $announcement, int $lastPage = 1): void
    {
        $announcement->delete();

        AnnouncementsFeature::menu(max(1, $lastPage))
            ->answer(__('tbe-announcements::announcements.main.answers.deleted'))
            ->update();
    }

    public function changeMethod(Announcement $announcement, string $method, int $lastPage = 1): void
    {
        // The text method would send a media post's caption without its media.
        $methods = $announcement->has_media ? ['copy', 'forward'] : ['html', 'copy', 'forward'];
        $announcement->method = nextInArray($methods, $method);
        $announcement->save();

        AnnouncementsFeature::show($announcement, $lastPage)
            ->answer(__('tbe-announcements::announcements.main.answers.methodChanged', [
                'method' => AnnouncementsFeature::methodLabel($announcement->method),
            ]))
            ->update();
    }

    public function sendingAnnouncement(Announcement $announcement, int $page = 1, int $currentPage = 0): void
    {
        AnnouncementsFeature::sendingAnnouncement($announcement, $page, $currentPage)->update();
    }

    /**
     * Navigation buttons put the page arguments first, so the announcement
     * arrives last. Keep it separate from sendingAnnouncement() rather than
     * reshuffling that signature for every other caller.
     *
     * @throws InvalidPageNumber
     * @throws TelegramSDKException
     */
    public function sendingAnnouncementPage(int $page, int $currentPage, Announcement $announcement): void
    {
        AnnouncementsFeature::sendingAnnouncement($announcement, $page, $currentPage)->update();
    }

    /**
     * @throws TelegramSDKException
     */
    public function sendingSetPage(Announcement $announcement): void
    {
        $messageMeta = MessageMeta::makeWithCurrentMessage();
        $messageMeta->lockAction(__('tbe-announcements::announcements.main.lock-keys.settingPage'));
        wHook()->conversation()->changeState(encodeAnswerState($this->type, 'sendingSetPage', [
            'message_meta' => $messageMeta->id,
            'announcement' => $announcement->id,
        ]));

        wHook()->api()->sendMessage([
            'chat_id' => wHook()->peerId(),
            'text' => __('tbe-announcements::announcements.main.text.enterPagePrompt'),
            'parse_mode' => 'HTML',
            'reply_markup' => replyKeyboard(),
        ]);

        $this->answer(__('tbe-announcements::announcements.main.answers.settingPage'));
    }

    public function reloadTargetUsers(Announcement $announcement, int $page = 1): void
    {
        app(Broadcasts::class)->addUsers($announcement);

        AnnouncementsFeature::sendingAnnouncement($announcement, $page)->update();
    }

    /** The automatic alerts: which are on, and how each one did. */
    public function alerts(int $lastPage = 1): void
    {
        AlertsFeature::menu($lastPage)->update();
    }

    /** Sends the admin an alert as they would get it themselves. */
    public function alertPreview(int $index): void
    {
        $alert = array_values(announcementAlerts()->all())[$index] ?? null;
        if ($alert === null) {
            return;
        }

        (new Announcement)->forceFill([
            'method' => 'html',
            'message_text' => announcementAlerts()->text($alert),
            'alert_key' => $alert->key,
        ])->sendTo(wHook()->peerId(), wHook()->user());

        $this->answer(__('tbe-announcements::announcements.main.answers.previewSent'));
    }

    /** Adds an alert to the announcements list, for the admin to send themselves. */
    public function alertDraft(int $index): void
    {
        $alert = array_values(announcementAlerts()->all())[$index] ?? null;
        if ($alert === null) {
            return;
        }

        $announcement = app(Broadcasts::class)->createFromAlert(wHook()->user(), $alert);

        AnnouncementsFeature::show($announcement)
            ->answer(__('tbe-announcements::announcements.main.answers.alertAdded'))
            ->update();
    }

    /** Moves on to the next audience (everyone first), and reloads who gets it. */
    public function nextAudience(Announcement $announcement): void
    {
        $keys = [null, ...array_keys(announcementAudiences()->all())];
        $current = array_search($announcement->audience_key, $keys, true);
        $next = $keys[($current === false ? 0 : $current + 1) % count($keys)];

        app(Broadcasts::class)->aim($announcement, $next, (bool) $announcement->include_muted);

        AnnouncementsFeature::sendingAnnouncement($announcement)->update();
    }

    /** Includes or leaves out the users who muted automatic messages. */
    public function toggleMuted(Announcement $announcement): void
    {
        app(Broadcasts::class)->aim($announcement, $announcement->audience_key, ! $announcement->include_muted);

        AnnouncementsFeature::sendingAnnouncement($announcement)->update();
    }

    public function announcementTargetSend(AnnouncementTarget $announcementTarget, int $page)
    {
        dependsOn(
            $announcementTarget->status !== 'sent',
            __('tbe-announcements::announcements.main.errors.alreadySent')
        );

        // Deliberately attempted even for a skipped target: forcing one send is
        // how an admin overrules, or re-tests, what we believe about a user.
        try {
            $message = $announcementTarget->announcement->sendTo($announcementTarget->botUser->telegramUser->peer_id, $announcementTarget->botUser);
            $announcementTarget->update([
                'message_id' => $message->messageId,
                'status' => 'sent',
            ]);

            botUserStatus()->reportSuccess($announcementTarget->botUser);

            $this->answer(__('tbe-announcements::announcements.main.answers.targetSent', [
                'user' => $announcementTarget->botUser->telegramUser->full_name,
            ]));
        } catch (Throwable $exception) {
            $status = botUserStatus()->reportFailure($announcementTarget->botUser, $exception);

            $announcementTarget->update([
                'status' => $status === null ? 'failed' : 'forbidden',
            ]);

            $this->answer(__(
                $status === null
                    ? 'tbe-announcements::announcements.main.answers.targetFailed'
                    : 'tbe-announcements::announcements.main.answers.targetForbidden',
                ['user' => $announcementTarget->botUser->telegramUser->full_name]
            ));
        }

        AnnouncementsFeature::sendingAnnouncement($announcementTarget->announcement, $page)->update();
    }

    /**
     * @throws TelegramSDKException
     */
    public function announcementTargetDelete(AnnouncementTarget $announcementTarget, int $page)
    {
        dependsOn(
            $announcementTarget->status === 'sent',
            __('tbe-announcements::announcements.main.errors.cannotDelete')
        );

        try {
            wHook()->api()->deleteMessage([
                'chat_id' => $announcementTarget->botUser->telegramUser->peer_id,
                'message_id' => $announcementTarget->message_id,
            ]);
            $announcementTarget->update([
                'message_id' => null,
                'status' => 'deleted',
            ]);

            $this->answer(__('tbe-announcements::announcements.main.answers.targetDeleted', [
                'user' => $announcementTarget->botUser->telegramUser->full_name,
            ]));
        } catch (Throwable) {
            $announcementTarget->update([
                'status' => 'forbidden',
            ]);

            $this->answer(__('tbe-announcements::announcements.main.answers.targetForbidden', [
                'user' => $announcementTarget->botUser->telegramUser->full_name,
            ]));
        }

        AnnouncementsFeature::sendingAnnouncement($announcementTarget->announcement, $page)->update();
    }

    /**
     * @throws TelegramSDKException
     */
    public function startSendingMessages(Announcement $announcement): void
    {
        app(Broadcasts::class)->send($announcement, wHook()->peerId());

        $this->answer(__('tbe-announcements::announcements.main.answers.sendingStarted'));
    }

    /**
     * @throws TelegramSDKException
     */
    public function setStartPage(): void
    {
        $messageMeta = MessageMeta::makeWithCurrentMessage();
        $messageMeta->lockAction(__('tbe-announcements::announcements.main.lock-keys.settingPage'));
        wHook()->conversation()->changeState(encodeAnswerState($this->type, 'setStartPage', [
            'message_meta' => $messageMeta->id,
        ]));

        wHook()->api()->sendMessage([
            'chat_id' => wHook()->peerId(),
            'text' => __('tbe-announcements::announcements.main.text.enterPagePrompt'),
            'parse_mode' => 'HTML',
            'reply_markup' => replyKeyboard(),
        ]);

        $this->answer(__('tbe-announcements::announcements.main.answers.settingPage'));
    }

    /**
     * @throws TelegramSDKException
     */
    public function deleteSentMessages(Announcement $announcement): void
    {
        app(Broadcasts::class)->retract($announcement, wHook()->peerId());

        $this->answer(__('tbe-announcements::announcements.main.answers.deletingStarted'));
    }
}
