<?php

namespace App\Filament\Pages;

use App\Enums\AdminRole;
use App\Services\Settings;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Arr;

/** Module « Réglages » de demo/admin/index.html. Réservé au rôle admin ; chaque changement va au journal. */
class ManageSettings extends Page
{
    protected static ?string $slug = 'settings';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth('admin')->user()?->role === AdminRole::Admin;
    }

    public static function getNavigationGroup(): ?string
    {
        return __('admin.groups.technical');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.settings.label');
    }

    public function getTitle(): string
    {
        return __('admin.settings.label');
    }

    public function getSubheading(): ?string
    {
        return __('admin.settings.description');
    }

    public function mount(): void
    {
        // 'duel.questions' => 7 devient ['duel' => ['questions' => 7]], la forme attendue par le formulaire
        $this->form->fill(Arr::undot(app(Settings::class)->all()));
    }

    public function form(Schema $schema): Schema
    {
        $number = fn (string $key, string $unit, int $min = 0, ?int $max = null) => TextInput::make($key)
            ->label(__('admin.settings.fields.'.str_replace('.', '_', $key)))
            ->suffix(__("admin.settings.units.{$unit}"))
            ->integer()
            ->required()
            ->minValue($min)
            ->maxValue($max);

        $box = fn (string $key) => Checkbox::make($key)->label(__('admin.settings.fields.'.str_replace('.', '_', $key)));

        return $schema
            ->statePath('data')
            ->columns(2)
            ->components([
                Section::make(__('admin.settings.sections.duel'))->schema([
                    $number('duel.questions', 'questions', 1, 20),
                    $number('duel.seconds', 'seconds', 3, 60),
                    $number('duel.points', 'points', 1),
                    $number('duel.bonus_max', 'points'),
                ]),
                Section::make(__('admin.settings.sections.quality'))->schema([
                    $number('quality.rate_high', 'percent', 0, 100)->gt('quality.rate_low'),
                    $number('quality.rate_low', 'percent', 0, 100),
                    $number('quality.min_plays', 'plays', 1),
                    $number('duel.min_ms', 'milliseconds'),
                    $number('anticheat.fast_answers', 'answers', 1),
                    $number('anticheat.pair_per_hour', 'duels_per_hour', 2),
                    $number('notifications.per_day', 'per_day'),
                ]),
                Section::make(__('admin.settings.sections.locales'))->schema([
                    CheckboxList::make('locales')
                        ->hiddenLabel()
                        ->options(['fr' => __('admin.settings.fields.fr'), 'en' => __('admin.settings.fields.en')])
                        ->required()
                        ->helperText(__('admin.settings.help.locales')),
                ]),
                Section::make(__('admin.settings.sections.features'))
                    ->description(__('admin.settings.help.features'))
                    ->schema([
                        $box('features.trails'),
                        $box('features.purchases'),
                        $box('features.tournaments'),
                        $box('features.whatsapp_bot'),
                    ]),
                Section::make(__('admin.settings.sections.operations'))->schema([
                    $box('maintenance'),
                ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')->label(__('admin.settings.save'))->submit('save'),
                    ]),
                ]),
        ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $data = $this->form->getState();
        $settings = app(Settings::class);

        foreach (Settings::KEYS as $key) {
            $value = data_get($data, $key);

            $settings->set($key, match (true) {
                $key === 'locales' => array_values($value),
                $key === 'features' => array_map('boolval', $value),
                $key === 'maintenance' => (bool) $value,
                default => (int) $value,
            });
        }

        Notification::make()->title(__('admin.settings.saved'))->success()->send();
    }
}
