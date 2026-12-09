<?php

namespace App\Filament\Resources\Trails;

use App\Filament\Resources\Trails\Pages\ManageTrails;
use App\Models\Creator;
use App\Models\Trail;
use App\Models\TrailPurchase;
use App\Models\TrailStep;
use App\Services\TrailAdmin;
use chillerlan\QRCode\QRCode;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * Module « Parcours » de demo/admin/index.html. Les droits sont dans TrailPolicy.
 * Écarts avec la démo (docs/plans/lot-6.md, constats 10 à 12) : le créateur se choisit ou se crée dans une liste
 * au lieu d'un texte libre ; un geste « Étapes » saisit les étapes, que la démo ne montre pas ; une colonne
 * « Dû au créateur » donne la part due sur les ventes ; « QR codes » donne les images à imprimer des étapes sur
 * place ; « Créateur » relit et corrige la fiche du créateur, coordonnées de reversement comprises.
 */
class TrailResource extends Resource
{
    protected static ?string $model = Trail::class;

    protected static ?string $slug = 'trails';

    protected static ?int $navigationSort = 5; // Sponsors, Commerçants, Coupons, Lots, Parcours, Paiements : l'ordre de la démo

    /** Icônes de design/icones.svg qui conviennent à un parcours. */
    private const ICONS = ['chemin', 'porte', 'arbre', 'pirogue', 'case', 'tata', 'masque', 'tambour', 'calebasse', 'soleil'];

    public static function getNavigationGroup(): ?string
    {
        return __('admin.groups.revenue');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.trails.label');
    }

    public static function getModelLabel(): string
    {
        return __('admin.trails.trail');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.trails.label');
    }

    public static function getEloquentQuery(): Builder
    {
        $owned = fn (Builder $query) => $query->whereIn('status', TrailPurchase::OWNED);

        return parent::getEloquentQuery()
            ->with(['fr', 'creator'])
            ->withCount(['purchases as sales_count' => $owned])
            // Seulement les ventes dont la part a été figée pour le créateur affiché : après un changement
            // de créateur, la part de l'ancien ne passe pas au nouveau.
            ->withSum(['purchases as creator_due' => fn (Builder $query) => $owned($query)->whereColumn('trail_purchases.creator_id', 'trails.creator_id')], 'creator_amount');
    }

    /** @return array<string, string> */
    private static function options(array $codes, string $group): array
    {
        return collect($codes)->mapWithKeys(fn (string $code) => [$code => __("admin.trails.{$group}.{$code}")])->all();
    }

    /**
     * Valeurs du formulaire pour un parcours existant.
     *
     * @return array<string, mixed>
     */
    public static function formData(Trail $trail): array
    {
        $texts = $trail->translations->keyBy('locale');

        return $trail->only(['type', 'theme', 'icon', 'price_xof', 'price_eur', 'creator_id', 'creator_share_percent']) + [
            'fr' => $texts->get('fr')?->only(['name', 'summary']) ?? [],
            'en' => $texts->get('en')?->only(['name', 'summary']) ?? [],
        ];
    }

    /**
     * Valeurs du formulaire des étapes. Le code QR et la réponse s'affichent ici : l'équipe les imprime et les corrige.
     *
     * @return list<array<string, mixed>>
     */
    public static function stepsData(Trail $trail): array
    {
        return $trail->steps()->with('translations')->get()->map(function (TrailStep $step): array {
            $texts = $step->translations->keyBy('locale');

            return [
                'id' => $step->id,
                'fr' => $texts->get('fr')?->only(['title', 'story', 'riddle']) ?? [],
                'en' => $texts->get('en')?->only(['title', 'story', 'riddle']) ?? [],
                'answer' => $step->answer,
                'qr_code' => $step->qr_code,
                'card_id' => $step->card_id,
                'regenerate' => false,
            ];
        })->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('fr.name')
                    ->label(__('admin.trails.name'))
                    ->required()
                    ->maxLength(150)
                    ->columnSpanFull(),
                Textarea::make('fr.summary')
                    ->label(__('admin.trails.summary'))
                    ->maxLength(500)
                    ->columnSpanFull(),
                Select::make('type')
                    ->label(__('admin.trails.type'))
                    ->options(self::options(Trail::TYPES, 'types'))
                    ->helperText(__('admin.trails.type_help'))
                    ->required(),
                Select::make('theme')
                    ->label(__('admin.trails.theme'))
                    ->options(collect(config('duel.themes'))->mapWithKeys(fn (string $theme) => [$theme => __("admin.themes.{$theme}")])->all())
                    ->helperText(__('admin.trails.theme_help'))
                    ->placeholder(__('admin.none')),
                // Montants entiers. Le prix en FCFA est celui qui est encaissé ; le prix en euros n'est qu'affiché.
                TextInput::make('price_xof')
                    ->label(__('admin.trails.price_xof'))
                    ->integer()
                    ->minValue(0)
                    ->required(),
                TextInput::make('price_eur')
                    ->label(__('admin.trails.price_eur'))
                    ->helperText(__('admin.trails.price_eur_help'))
                    ->integer()
                    ->minValue(0),
                Select::make('creator_id')
                    ->label(__('admin.trails.creator'))
                    ->relationship('creator', 'name')
                    ->placeholder(__('admin.none'))
                    // Une part sans créateur ne serait due à personne.
                    ->required(fn (Get $get): bool => (int) $get('creator_share_percent') > 0)
                    ->createOptionForm(self::creatorForm()),
                TextInput::make('creator_share_percent')
                    ->label(__('admin.trails.share_field'))
                    ->integer()
                    ->minValue(0)
                    ->maxValue(100)
                    ->default(0)
                    ->required(),
                Select::make('icon')
                    ->label(__('admin.trails.icon'))
                    ->options(array_combine(self::ICONS, self::ICONS))
                    ->default('chemin')
                    ->required(),
                Section::make(__('admin.trails.english'))
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('en.name')->label(__('admin.trails.name'))->maxLength(150),
                        Textarea::make('en.summary')->label(__('admin.trails.summary'))->maxLength(500),
                    ]),
            ]);
    }

    /** Fiche d'un créateur : à sa création depuis la fiche d'un parcours, puis dans le geste « Créateur ». */
    private static function creatorForm(): array
    {
        return [
            TextInput::make('name')->label(__('admin.trails.creator_name'))->required()->maxLength(150),
            Select::make('type')->label(__('admin.trails.creator_type'))->options(self::options(Creator::TYPES, 'creator_types'))->required(),
            Textarea::make('payout_contact')->label(__('admin.trails.payout_contact'))->helperText(__('admin.trails.payout_help'))->maxLength(500),
        ];
    }

    /** Fenêtre « QR codes » : pour chaque étape à code, l'image à imprimer, le code et l'adresse qu'elle porte. */
    private static function qrSheet(Trail $trail): HtmlString
    {
        $sheet = $trail->steps()->with('fr')->get()
            ->filter(fn (TrailStep $step): bool => filled($step->qr_code))
            ->map(fn (TrailStep $step): string => sprintf(
                '<div style="text-align:center;margin-bottom:24px"><img src="%s" alt="%s" width="240" height="240" style="display:inline-block;background:#fff;padding:12px">'
                .'<p style="font-weight:700;margin-top:12px">%s</p><p style="font-family:monospace">%s</p><p style="font-size:12px;word-break:break-all;margin-top:4px">%s</p></div>',
                (new QRCode)->render($url = app(TrailAdmin::class)->stepUrl($step)),
                e(__('admin.trails.qr')),
                e("{$step->position}. {$step->fr?->title}"),
                e($step->qr_code),
                e($url),
            ))
            ->implode('');

        return new HtmlString($sheet ?: '<p>'.e(__('admin.trails.qr_none')).'</p>');
    }

    /** Formulaire du geste « Étapes » : une ligne par étape, dans l'ordre du parcours. */
    private static function stepsForm(): array
    {
        $texts = fn (string $locale): array => [
            $locale === 'fr'
                ? TextInput::make('fr.title')->label(__('admin.trails.step_title'))->required()->maxLength(150)
                : TextInput::make('en.title')->label(__('admin.trails.step_title'))->maxLength(150),
            Textarea::make("{$locale}.story")->label(__('admin.trails.story'))->maxLength(3000),
            Textarea::make("{$locale}.riddle")->label(__('admin.trails.riddle'))->maxLength(500),
        ];

        return [
            Repeater::make('steps')
                ->label(__('admin.trails.steps'))
                ->addActionLabel(__('admin.trails.add_step'))
                ->reorderable()
                ->schema([
                    Hidden::make('id'),
                    ...$texts('fr'),
                    TextInput::make('answer')
                        ->label(__('admin.trails.answer'))
                        ->helperText(__('admin.trails.answer_help'))
                        ->maxLength(200),
                    TextInput::make('qr_code')
                        ->label(__('admin.trails.qr_code'))
                        ->helperText(__('admin.trails.qr_code_help'))
                        ->disabled()
                        ->dehydrated(false),
                    Checkbox::make('regenerate')->label(__('admin.trails.regenerate')),
                    Select::make('card_id')
                        ->label(__('admin.trails.card'))
                        ->options(fn (): array => DB::table('card_translations')->where('locale', 'fr')->orderBy('name')->pluck('name', 'card_id')->all())
                        ->placeholder(__('admin.none')),
                    Section::make(__('admin.trails.english'))->collapsed()->schema($texts('en')),
                ]),
        ];
    }

    public static function table(Table $table): Table
    {
        $money = fn (?int $state): string => __('admin.fcfa', ['amount' => number_format((int) $state, 0, ',', ' ')]);

        $mark = fn (string $name, callable $do) => Action::make($name)
            ->label(__("admin.trails.{$name}"))
            ->visible(fn (Trail $record): bool => auth('admin')->user()->can($name, $record))
            ->requiresConfirmation()
            ->action(function (Trail $record) use ($name, $do): void {
                try {
                    $do(app(TrailAdmin::class), $record);
                } catch (DomainException $refusal) {
                    Notification::make()->title($refusal->getMessage())->danger()->send();

                    return;
                }

                Notification::make()->title(__("admin.trails.{$name}_done"))->success()->send();
            });

        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('fr.name')
                    ->label(__('admin.trails.trail_column'))
                    ->weight(FontWeight::Bold)
                    // Le champ « Rechercher » de la démo : sur le nom français du parcours.
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas('fr', fn (Builder $text) => $text->where('name', 'ilike', "%{$search}%"))),
                TextColumn::make('type')
                    ->label(__('admin.trails.type'))
                    ->formatStateUsing(fn (string $state): string => __("admin.trails.types.{$state}")),
                TextColumn::make('price_xof')
                    ->label(__('admin.trails.price'))
                    ->formatStateUsing($money)
                    ->alignEnd(),
                TextColumn::make('price_eur')
                    ->label(__('admin.trails.price_eur_column'))
                    ->placeholder(__('admin.none'))
                    ->alignEnd(),
                TextColumn::make('sales_count')
                    ->label(__('admin.trails.sales'))
                    ->numeric() // « 8 420 », comme la démo
                    ->alignEnd(),
                TextColumn::make('creator.name')
                    ->label(__('admin.trails.creator_column'))
                    ->placeholder(__('admin.none')),
                TextColumn::make('creator_share_percent')
                    ->label(__('admin.trails.share'))
                    ->numeric() // « 8 420 », comme la démo
                    ->alignEnd(),
                TextColumn::make('creator_due')
                    ->label(__('admin.trails.due'))
                    ->default(0)
                    ->formatStateUsing($money)
                    ->alignEnd(),
                TextColumn::make('status')
                    ->label(__('admin.trails.status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __("admin.trails.statuses.{$state}"))
                    ->color(fn (string $state): string => $state === Trail::PUBLISHED ? 'success' : 'gray'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('admin.trails.status'))
                    ->options(self::options([Trail::DRAFT, Trail::PUBLISHED], 'statuses')),
            ])
            ->recordActions([
                EditAction::make()
                    ->mutateRecordDataUsing(fn (Trail $record): array => self::formData($record))
                    ->using(function (Trail $record, array $data, EditAction $action): Trail {
                        try {
                            return app(TrailAdmin::class)->save($record, $data);
                        } catch (DomainException $refusal) {
                            // Un parcours publié doit rester vendable et jouable : la fenêtre reste ouverte.
                            Notification::make()->title($refusal->getMessage())->danger()->send();
                            $action->halt();
                        }
                    }),
                Action::make('steps')
                    ->label(__('admin.trails.steps'))
                    ->modalHeading(fn (Trail $record): string => __('admin.trails.steps_of', ['name' => $record->fr?->name]))
                    ->visible(fn (Trail $record): bool => auth('admin')->user()->can('update', $record))
                    ->fillForm(fn (Trail $record): array => ['steps' => self::stepsData($record)])
                    ->schema(self::stepsForm())
                    ->action(function (Trail $record, array $data): void {
                        try {
                            app(TrailAdmin::class)->saveSteps($record, $data['steps'] ?? []);
                        } catch (DomainException $refusal) {
                            Notification::make()->title($refusal->getMessage())->danger()->send();

                            return;
                        }

                        Notification::make()->title(__('admin.trails.steps_done'))->success()->send();
                    }),
                // Le code d'une étape est un secret du jeu : mêmes rôles que la fenêtre « Étapes », qui le montre déjà.
                Action::make('qr')
                    ->label(__('admin.trails.qr'))
                    ->color('gray')
                    ->modalHeading(fn (Trail $record): string => __('admin.trails.qr_heading', ['name' => $record->fr?->name]))
                    ->visible(fn (Trail $record): bool => $record->onSite() && auth('admin')->user()->can('update', $record))
                    ->modalContent(fn (Trail $record): HtmlString => self::qrSheet($record))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel(__('admin.trails.close')),
                // Seul endroit où les coordonnées de reversement se relisent : le modèle les cache partout ailleurs.
                Action::make('creator')
                    ->label(__('admin.trails.creator_column'))
                    ->color('gray')
                    ->modalHeading(fn (Trail $record): string => __('admin.trails.creator_of', ['name' => $record->creator?->name]))
                    ->visible(fn (Trail $record): bool => $record->creator_id !== null && auth('admin')->user()->can('update', $record))
                    ->fillForm(fn (Trail $record): array => $record->creator->only(['name', 'type', 'payout_contact']))
                    ->schema(self::creatorForm())
                    ->action(function (Trail $record, array $data): void {
                        // Par le modèle, donc au journal (« creator.updated ») : les coordonnées y sont notées « *** ».
                        $record->creator->update($data);

                        Notification::make()->title(__('admin.trails.creator_done'))->success()->send();
                    }),
                $mark('publish', fn (TrailAdmin $admin, Trail $trail) => $admin->publish($trail))->color('success'),
                $mark('unpublish', fn (TrailAdmin $admin, Trail $trail) => $admin->unpublish($trail))->color('gray'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageTrails::route('/'),
        ];
    }
}
