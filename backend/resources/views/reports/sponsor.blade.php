{{--
    Bilan d'un sponsor, version imprimable : une page A4, sans image ni ressource distante.
    Reçoit $report (App\Services\SponsorReports::report), $stamp (mention du gel) et $date (date du document).
    Rien de personnel n'entre ici : des comptes, des noms de lots et de tournois.
--}}
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title>{{ __('admin.sponsor_reports.text.title', ['sponsor' => $report['sponsor']]) }}</title>
<style>
    @page { size: A4; margin: 20mm; }
    body { font-family: Georgia, 'Times New Roman', serif; color: #000; background: #fff; font-size: 12pt; line-height: 1.5; max-width: 170mm; margin: 0 auto; }
    h1 { font-size: 20pt; margin: 0 0 4pt; }
    h2 { font-size: 13pt; margin: 18pt 0 6pt; border-bottom: 1px solid #000; }
    table { width: 100%; border-collapse: collapse; }
    td, th { text-align: left; padding: 4pt 0; border-bottom: 1px solid #ccc; }
    td.n, th.n { text-align: right; }
    .small { font-size: 10pt; }
    @media print { .screen { display: none; } }
</style>
</head>
<body>
<p class="small">Duel Bénin · {{ __('admin.sponsor_reports.printed_on', ['date' => $date]) }}</p>
<h1>{{ __('admin.sponsor_reports.text.title', ['sponsor' => $report['sponsor']]) }}</h1>
<p>
    {{ __('admin.sponsor_reports.text.season', ['season' => $report['season']['name'] ?? __('admin.none'), 'tier' => __("admin.sponsors.tiers.{$report['tier']}")]) }}
    @isset($report['season'])
        ({{ \Illuminate\Support\Carbon::parse($report['season']['starts_on'])->format('d/m/Y') }} – {{ \Illuminate\Support\Carbon::parse($report['season']['ends_on'])->format('d/m/Y') }})
    @endisset
    <br>{{ $stamp }}
</p>

<h2>{{ __('admin.sponsor_reports.text.audience') }}</h2>
<table>
    @foreach ($report['metrics'] as $metric => $value)
        <tr><td>{{ __("admin.sponsor_reports.metrics.{$metric}") }}</td><td class="n">{{ number_format($value, 0, ',', ' ') }}</td></tr>
    @endforeach
</table>

<h2>{{ __('admin.sponsor_reports.text.rewards') }}</h2>
@if ($report['rewards'])
    <table>
        @foreach ($report['rewards'] as $reward)
            <tr><td>{{ $reward['name'] }}</td><td class="n">{{ __("admin.rewards.statuses.{$reward['status']}") }}</td></tr>
        @endforeach
    </table>
@else
    <p>{{ __('admin.sponsor_reports.text.none') }}</p>
@endif

<h2>{{ __('admin.sponsor_reports.text.tournaments') }}</h2>
@if ($report['tournaments'])
    <table>
        @foreach ($report['tournaments'] as $tournament)
            <tr>
                <td>{{ __('admin.sponsor_reports.text.tournament', ['name' => $tournament['name'], 'entries' => number_format($tournament['entries'], 0, ',', ' '), 'played' => number_format($tournament['played'], 0, ',', ' ')]) }}</td>
                <td class="n">{{ \Illuminate\Support\Carbon::parse($tournament['starts_at'])->timezone(config('duel.timezone'))->format('d/m/Y') }}</td>
            </tr>
        @endforeach
    </table>
@else
    <p>{{ __('admin.sponsor_reports.text.none') }}</p>
@endif

<p class="small screen">{{ __('admin.sponsor_reports.print_help') }}</p>
</body>
</html>
