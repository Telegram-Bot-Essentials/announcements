<?php

namespace TelegramBotEssentials\Announcements\Web\Manage;

use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use TelegramBotEssentials\Announcements\DTOs\Alert;
use TelegramBotEssentials\Announcements\Services\Broadcasts;
use TelegramBotEssentials\Announcements\Web\Widgets\AlertStats;
use TelegramBotEssentials\Essence\Web\Filament\Concerns\GuardsResourcePage;

class ListAnnouncements extends ListRecords
{
    use GuardsResourcePage;

    protected static string $resource = AnnouncementResource::class;

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        return [
            // Copies and forwards start from a message sent to the bot; the web writes text.
            Action::make('create')
                ->label((string) __('tbe-announcements::web.create'))
                ->icon(Heroicon::OutlinedPlus)
                ->schema([
                    TextInput::make('label')->label((string) __('tbe-announcements::web.label'))->required()->maxLength(255),
                    Textarea::make('text')
                        ->label((string) __('tbe-announcements::web.text'))
                        ->helperText($this->textHelp())
                        ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                            $unknown = announcementPlaceholders()->unknownIn(is_string($value) ? $value : null);
                            if ($unknown !== []) {
                                $fail((string) __('tbe-announcements::web.unknown_placeholders', [
                                    'keys' => implode(', ', array_map(fn (string $key) => '{$'.$key.'}', $unknown)),
                                ]));
                            }
                        })
                        ->required()
                        ->maxLength(4096)
                        ->rows(6),
                ])
                ->action(function (array $data, Broadcasts $broadcasts): void {
                    $label = $data['label'] ?? null;
                    $text = $data['text'] ?? null;
                    $announcement = $broadcasts->createText(wHook()->user(), is_string($label) ? $label : '', is_string($text) ? $text : '');
                    $this->redirect(ViewAnnouncement::getUrl(['record' => $announcement]));
                }),
            Action::make('fromAlert')
                ->label((string) __('tbe-announcements::web.add_from_alert'))
                ->icon(Heroicon::OutlinedBellAlert)
                ->visible(fn (): bool => announcementAlerts()->all() !== [])
                ->schema([
                    Select::make('alert')
                        ->label((string) __('tbe-announcements::web.alert_field'))
                        ->options(fn (): array => array_map(fn (Alert $alert): string => $alert->label(), announcementAlerts()->all()))
                        ->required(),
                ])
                ->action(function (array $data, Broadcasts $broadcasts): void {
                    $alert = announcementAlerts()->get(is_string($data['alert'] ?? null) ? $data['alert'] : null);
                    if ($alert === null) {
                        return;
                    }

                    $announcement = $broadcasts->createFromAlert(wHook()->user(), $alert);
                    $this->redirect(ViewAnnouncement::getUrl(['record' => $announcement]));
                }),
        ];
    }

    /** @return array<class-string> */
    protected function getHeaderWidgets(): array
    {
        return announcementAlerts()->all() === [] ? [] : [AlertStats::class];
    }

    /** The HTML hint, then the placeholders the text may use. */
    private function textHelp(): string
    {
        $help = (string) __('tbe-announcements::web.text_help');

        $list = [];
        foreach (announcementPlaceholders()->all() as $placeholder) {
            $list[] = '{$'.$placeholder->key.'} ('.$placeholder->label().')';
        }

        return $list === []
            ? $help
            : $help.' '.__('tbe-announcements::web.placeholders_help', ['list' => implode(', ', $list)]);
    }
}
