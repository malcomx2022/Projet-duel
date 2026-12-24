<?php

namespace App\Filament\Pages;

use App\Enums\AdminRole;
use App\Services\Settings;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Arr;
use Livewire\Attributes\Locked;

/** Module « Réglages » de demo/admin/index.html. Réservé au rôle admin ; chaque changement va au journal. */
class ManageSettings extends Page
{
    protected static ?string $slug = 'settings';

    protected static ?int $navigationSort = 3; // Clés, Points d'accès, Webhooks, Intégrations, Journal des appels, État du système, Équipe et rôles, Réglages : l'ordre de la démo

    /** @var array<string, mixed> */
    public ?array $data = [];

    /** @var array<string, string> Empreinte de chaque réglage à l'ouverture : dit, à l'enregistrement, ce que cette page a changé. */
    #[Locked]
    public array $opened = [];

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
        $this->opened = $this->fingerprints($this->data);
    }

    /**
     * Les réglages comparés un à un ; les fonctionnalités et les textes, case par case et langue par langue.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, string>
     */
    private function fingerprints(array $values): array
    {
        $prints = [];

        foreach ([...Settings::KEYS, ...Settings::ENGINE_KEYS] as $key) {
            $paths = match (true) {
                $key === 'features' => array_map(fn (string $name): string => "features.{$name}", array_keys((array) data_get($values, $key))),
                str_starts_with($key, 'legal.') => ["{$key}.fr", "{$key}.en"],
                default => [$key],
            };

            // Le navigateur rend « 8 » pour 8 : tout est comparé en texte.
            foreach ($paths as $path) {
                $prints[$path] = md5(json_encode(array_map(strval(...), array_values(Arr::wrap(data_get($values, $path))))));
            }
        }

        return $prints;
    }

    /**
     * Une page ouverte depuis longtemps ne défait pas le travail d'un collègue : ce qui n'a pas été touché ici
     * reprend sa valeur en base. À faire avant la validation, qui contrôle ainsi ce qui sera vraiment enregistré.
     */
    private function refreshUntouched(): void
    {
        $current = Arr::undot(app(Settings::class)->all());
        $latest = $this->fingerprints($current);

        foreach ($this->fingerprints($this->data) as $path => $print) {
            if ($print === ($this->opened[$path] ?? null) && isset($latest[$path])) {
                data_set($this->data, $path, data_get($current, $path));
                $this->opened[$path] = $latest[$path];
            }
        }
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
                    // Budget des campagnes (lot 8), séparé des plafonds du code de vérification plus bas.
                    $number('notifications.sms_per_day', 'per_day'),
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
                        $box('features.endowed_tournaments'),
                        $box('features.whatsapp_bot'),
                    ]),
                Section::make(__('admin.settings.sections.operations'))->schema([
                    $box('maintenance'),
                    $box('analytics.enabled'),
                    $number('payments.pending_minutes', 'minutes', 5, 1440),
                ]),
                // Plafonds quotidiens d'envoi du code de vérification : chaque SMS coûte.
                Section::make(__('admin.settings.sections.sms'))
                    ->description(__('admin.settings.help.sms'))
                    ->schema([
                        $number('sms.per_phone_per_day', 'per_day', 1),
                        $number('sms.per_player_per_day', 'per_day', 1),
                        $number('sms.per_ip_per_day', 'per_day', 1),
                        $number('sms.global_per_day', 'per_day', 1),
                    ]),
                // Règlement et données personnelles, lus par le jeu sans redéploiement (LegalController).
                Section::make(__('admin.settings.sections.legal'))
                    ->description(__('admin.settings.help.legal'))
                    ->columnSpanFull()
                    ->schema([
                        Textarea::make('legal.rules.fr')->label(__('admin.settings.fields.legal_rules_fr'))->rows(12)->required()->maxLength(20000),
                        Textarea::make('legal.privacy.fr')->label(__('admin.settings.fields.legal_privacy_fr'))->rows(12)->required()->maxLength(20000),
                        Textarea::make('legal.rules.en')->label(__('admin.settings.fields.legal_rules_en'))->rows(4)->maxLength(20000),
                        Textarea::make('legal.privacy.en')->label(__('admin.settings.fields.legal_privacy_en'))->rows(4)->maxLength(20000),
                    ]),
                // Les réglages du moteur (Settings::ENGINE_KEYS), que la démo ne montre pas.
                Section::make(__('admin.settings.sections.engine'))
                    ->description(__('admin.settings.help.engine'))
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        $number('duel.search_seconds', 'seconds', 1),
                        $number('duel.resume_seconds', 'seconds', 10),
                        $number('duel.grace_ms', 'milliseconds'),
                        $number('duel.per_hour', 'duels_per_hour', 1),
                        $number('duel.elo_k', 'points', 1, 100),
                        $number('duel.elo_window', 'points', 1),
                        $number('duel.mix.0', 'questions'),
                        $number('duel.mix.1', 'questions'),
                        // Une répartition qui ne fait pas le compte serait ignorée par le tirage (QuestionDraw).
                        $number('duel.mix.2', 'questions')->rules([fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                            if (array_sum(array_map('intval', (array) $get('duel.mix'))) !== (int) $get('duel.questions')) {
                                $fail(__('admin.settings.help.mix_sum'));
                            }
                        }]),
                        $number('duel.min_themes', 'themes', 1, count(config('duel.themes'))),
                        $number('duel.event_share', 'percent', 0, 100),
                        $number('duel.city_divisor', 'none', 1), // diviseur : jamais zéro
                        $number('daily.questions', 'questions', 1, 20),
                        $number('streak.jokers_per_week', 'per_week'),
                        $number('reports.suspend_after', 'reports', 1),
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

        $this->refreshUntouched();
        $data = $this->form->getState();
        $settings = app(Settings::class);

        foreach ([...Settings::KEYS, ...Settings::ENGINE_KEYS] as $key) {
            $value = data_get($data, $key);

            $settings->set($key, match (true) {
                $key === 'locales' => array_values($value),
                $key === 'duel.mix' => array_map('intval', array_values($value)),
                // Même raison que les textes : un jsonb range ses clés de la plus courte à la plus longue, puis par ordre alphabétique.
                $key === 'features' => collect($value)->map(fn ($on): bool => (bool) $on)
                    ->sortKeysUsing(fn (string $a, string $b): int => [strlen($a), $a] <=> [strlen($b), $b])->all(),
                // Dans l'ordre où PostgreSQL range un jsonb (en, fr) : sinon un texte inchangé paraît modifié au journal.
                str_starts_with($key, 'legal.') => ['en' => trim((string) ($value['en'] ?? '')), 'fr' => trim((string) ($value['fr'] ?? ''))],
                in_array($key, ['maintenance', 'analytics.enabled'], true) => (bool) $value,
                default => (int) $value,
            });
        }

        $this->opened = $this->fingerprints($this->data);

        Notification::make()->title(__('admin.settings.saved'))->success()->send();
    }
}
