<?php

namespace App\Filament\Pages;

use App\Models\Sponsor;
use App\Services\Audit;
use App\Services\SponsorReports;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Js;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Module « Rapports sponsors » de demo/admin/index.html : le sponsor choisi, son bilan en texte, « Copier le bilan ».
 * Ouvert à l'administrateur et au commercial. Écarts avec la démo (docs/plans/lot-8.md, groupe H) : les chiffres sont
 * ceux du serveur, le montant du contrat n'y est pas, et le bilan figé se télécharge en version imprimable.
 */
class ViewSponsorReports extends Page
{
    protected static ?string $slug = 'sponsor-reports';

    protected static ?int $navigationSort = 1; // après le tableau de bord

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth('admin')->user()?->role->allows('sponsor_reports') ?? false;
    }

    public static function getNavigationGroup(): ?string
    {
        return __('admin.groups.steering');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.sponsor_reports.label');
    }

    public function getTitle(): string
    {
        return __('admin.sponsor_reports.label');
    }

    public function getSubheading(): ?string
    {
        return __('admin.sponsor_reports.description');
    }

    public function mount(): void
    {
        $this->form->fill(['sponsor' => array_key_first($this->sponsors())]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Select::make('sponsor')
                ->label(__('admin.sponsor_reports.sponsor'))
                ->options(fn (): array => $this->sponsors())
                ->selectablePlaceholder(false)
                ->live(),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components($this->sponsors() === []
            ? [Html::make(new HtmlString('<p>'.e(__('admin.sponsor_reports.empty')).'</p>'))]
            : [
                EmbeddedSchema::make('form'),
                Html::make(fn (): HtmlString => new HtmlString(
                    '<pre style="white-space: pre-wrap; font-family: inherit; line-height: 1.7">'.e($this->text()).'</pre>'
                )),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            // Rien ne part au serveur : le navigateur copie le texte affiché.
            Action::make('copy')
                ->label(__('admin.sponsor_reports.copy'))
                ->visible(fn (): bool => $this->sponsor() !== null)
                ->alpineClickHandler(fn (): string => '(window.navigator.clipboard ? window.navigator.clipboard.writeText('.Js::from($this->text()).') : Promise.reject())'
                    .'.then(() => $tooltip('.Js::from(__('admin.sponsor_reports.copied')).', { timeout: 2000 }))'
                    // Comme la démo : sans presse-papiers (page non sécurisée, refus du navigateur), on le dit.
                    .'.catch(() => $tooltip('.Js::from(__('admin.sponsor_reports.copy_failed')).', { timeout: 4000 }))'),
            // Seul un bilan figé sort de l'administration.
            Action::make('download')
                ->label(__('admin.sponsor_reports.download'))
                ->color('gray')
                ->visible(fn (): bool => ($this->report()['frozen_at'] ?? null) !== null)
                ->action(fn (): StreamedResponse => $this->download()),
        ];
    }

    private function download(): StreamedResponse
    {
        abort_unless(static::canAccess(), 403);
        abort_if(($report = $this->report()) === null || $report['frozen_at'] === null, 404);

        $sponsor = $this->sponsor();
        Audit::record('sponsor_report.downloaded', $sponsor, null, ['name' => $sponsor->name]);

        $html = view('reports.sponsor', [
            'report' => $report,
            'stamp' => app(SponsorReports::class)->stamp($report),
            'date' => now()->timezone(config('duel.timezone'))->format('d/m/Y'),
        ])->render();

        return response()->streamDownload(fn () => print ($html), 'bilan-'.Str::slug($sponsor->name).'.html', ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /** @return array<int, string> Sponsors signés ou payés, comme la démo : « Nom · Formule ». */
    private function sponsors(): array
    {
        return Sponsor::whereIn('status', SponsorReports::STATUSES)->orderBy('name')->get()
            ->mapWithKeys(fn (Sponsor $sponsor) => [$sponsor->id => $sponsor->name.' · '.__("admin.sponsors.tiers.{$sponsor->tier}")])->all();
    }

    private function sponsor(): ?Sponsor
    {
        return Sponsor::whereIn('status', SponsorReports::STATUSES)->find($this->data['sponsor'] ?? null);
    }

    /** @return array<string, mixed>|null */
    private function report(): ?array
    {
        return ($sponsor = $this->sponsor()) ? app(SponsorReports::class)->report($sponsor) : null;
    }

    private function text(): string
    {
        return ($report = $this->report()) ? app(SponsorReports::class)->text($report) : '';
    }
}
