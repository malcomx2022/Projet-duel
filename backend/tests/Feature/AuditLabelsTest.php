<?php

use App\Models\AuditLog;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

// Revue des écrans du 12 décembre : le journal montrait des codes anglais (campagnes, parcours, détail écrit par les services).

/** Appels à Audit::record dans app/ : [code de l'action, clés écrites dans le détail]. */
function auditCalls(): array
{
    $calls = [];
    foreach (File::allFiles(app_path()) as $file) {
        preg_match_all('/Audit::record\(\s*[\'"]([\w.{}$]+)[\'"](.*?)\);/s', $file->getContents(), $matches, PREG_SET_ORDER);
        foreach ($matches as [, $action, $rest]) {
            preg_match_all('/[\'"](\w+)[\'"]\s*=>/', $rest, $keys);
            $calls[] = [$action, $keys[1]];
        }
    }

    return $calls;
}

/** Modèles tracés par le trait Auditable, par nom court. */
function auditableModels(): array
{
    return array_filter(Relation::morphMap(), fn (string $class) => in_array(Auditable::class, class_uses_recursive($class), true));
}

it('donne un libellé à chaque action écrite au journal', function () {
    $actions = collect(auditCalls())->pluck(0)
        ->flatMap(fn (string $action) => $action === 'player.{$status}' ? ['player.suspended', 'player.active'] : [$action])
        ->merge(collect(auditableModels())->keys()->crossJoin(['created', 'updated', 'deleted'])->map(fn (array $pair) => implode('.', $pair)));

    expect($actions->unique()->reject(fn (string $action) => trans()->has("admin.audit.actions.{$action}"))->values()->all())->toBe([]);
});

it('donne un libellé à chaque champ écrit au journal', function () {
    $columns = collect(auditableModels())->flatMap(function (string $class) {
        $model = new $class;

        return array_diff(Schema::getColumnListing($model->getTable()), $model->auditIgnored());
    });
    // Clés composées à l'exécution : détail des alertes et restitutions (AntiCheat), import par fichier, lots.
    $built = ['count', 'ms', 'player_id', 'elo_a', 'elo_b', 'city_points_a', 'city_points_b', 'cards', 'created', 'skipped', 'score', 'elo'];

    $fields = $columns->merge(collect(auditCalls())->flatMap(fn (array $call) => $call[1]))->merge($built)->unique();

    expect($fields->reject(fn (string $field) => trans()->has("admin.audit.fields.{$field}"))->values()->all())->toBe([]);
});

it('écrit en français les valeurs codées écrites par les services', function () {
    expect((new AuditLog(['after' => ['rule' => 'fast_answers', 'decision' => 'dismissed', 'service' => 'storage']]))->summary())
        ->toBe('règle : réponses trop rapides · décision : classé sans suite · service : stockage')
        ->and((new AuditLog(['before' => ['state' => 'finished'], 'after' => ['state' => 'cancelled']]))->summary())
        ->toBe('état : terminé → annulé');
});
