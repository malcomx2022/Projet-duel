<?php

use App\Enums\AdminRole;
use App\Filament\Pages\SystemStatus;
use App\Jobs\RunBackup;
use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Services\SystemHealth;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Process\PendingProcess;
use Illuminate\Process\ProcessResult;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;

// Lot 4, groupe G : sauvegardes et module « État du système » (docs/plans/lot-4.md).
// pg_dump est simulé : la vraie sauvegarde et sa restauration sont essayées à la main (voir le plan).

beforeEach(fn () => Storage::fake('backups'));

function bkMember(AdminRole $role = AdminRole::Admin): AdminUser
{
    return AdminUser::factory()->role($role)->withTwoFactor()->create();
}

// Écrit le fichier que le vrai pg_dump écrirait, ou échoue comme lui.
function bkFakeDump(bool $ok = true): void
{
    Process::fake(function (PendingProcess $process) use ($ok) {
        if ($ok) {
            $file = collect($process->command)->first(fn (string $arg) => str_starts_with($arg, '--file='));
            file_put_contents(substr($file, 7), 'contenu de la base');
        }

        return Process::result(errorOutput: $ok ? '' : 'connexion refusée', exitCode: $ok ? 0 : 1);
    });
}

// Dépose une sauvegarde vieille de tant d'heures.
function bkExisting(string $name, int $hoursAgo, string $disk = 'backups'): void
{
    Storage::disk($disk)->put($name, 'ancienne');
    touch(Storage::disk($disk)->path($name), now()->subHours($hoursAgo)->getTimestamp());
}

function bkRow(string $key): array
{
    return collect(app(SystemHealth::class)->rows())->firstWhere('key', $key);
}

// --- G1 : sauvegarde quotidienne, gardée 30 jours, copiée hors du serveur ---

it('sauvegarde la base dans un fichier daté et l\'écrit au journal', function () {
    bkFakeDump();

    $this->artisan('backup:run')->assertSuccessful();

    $files = Storage::disk('backups')->files();
    expect($files)->toHaveCount(1)
        ->and($files[0])->toMatch('/^duel-benin-\d{8}-\d{6}\.dump$/');

    $log = AuditLog::where('action', 'backup.created')->sole();
    expect($log->after)->toMatchArray(['file' => $files[0], 'offsite' => false]);
});

it('passe le mot de passe de la base par l\'environnement, jamais par la ligne de commande', function () {
    config(['database.connections.'.config('database.default').'.password' => 'secret-de-test']);
    bkFakeDump();

    $this->artisan('backup:run')->assertSuccessful();

    Process::assertRan(fn (PendingProcess $process) => $process->command[0] === 'pg_dump'
        && in_array('--format=custom', $process->command, true)
        && ! str_contains(implode(' ', $process->command), 'secret-de-test')
        && $process->environment['PGPASSWORD'] === 'secret-de-test');
});

it('supprime les sauvegardes de plus de 30 jours et garde les autres', function () {
    bkExisting('duel-benin-20260101-030000.dump', 31 * 24);
    bkExisting('duel-benin-20260103-030000.dump', 29 * 24);
    bkFakeDump();

    $this->artisan('backup:run')->assertSuccessful();

    Storage::disk('backups')->assertMissing('duel-benin-20260101-030000.dump');
    Storage::disk('backups')->assertExists('duel-benin-20260103-030000.dump');
    expect(Storage::disk('backups')->files())->toHaveCount(2);
});

it('copie la sauvegarde sur le disque extérieur quand il est configuré', function () {
    Storage::fake('s3');
    config(['backup.offsite_disk' => 's3']);
    bkExisting('duel-benin-20260101-030000.dump', 31 * 24, 's3');
    bkFakeDump();

    $this->artisan('backup:run')->assertSuccessful();

    $name = Storage::disk('backups')->files()[0];
    Storage::disk('s3')->assertExists($name);
    Storage::disk('s3')->assertMissing('duel-benin-20260101-030000.dump'); // purge aussi la copie
    expect(AuditLog::where('action', 'backup.created')->sole()->after['offsite'])->toBeTrue();
});

it('échoue si la copie extérieure échoue, en gardant la sauvegarde du serveur', function () {
    $offsite = Mockery::mock(Filesystem::class);
    $offsite->shouldReceive('writeStream')->andReturn(false);
    Storage::set('s3', $offsite);
    config(['backup.offsite_disk' => 's3']);
    bkFakeDump();

    $this->artisan('backup:run')->assertFailed();

    expect(Storage::disk('backups')->files())->toHaveCount(1)
        ->and(AuditLog::where('action', 'backup.created')->sole()->after['offsite'])->toBeFalse();
});

it('échoue sans rien supprimer quand pg_dump échoue', function () {
    bkExisting('duel-benin-20260101-030000.dump', 40 * 24);
    bkFakeDump(ok: false);

    $this->artisan('backup:run')->assertFailed();

    expect(Storage::disk('backups')->files())->toBe(['duel-benin-20260101-030000.dump'])
        ->and(AuditLog::where('action', 'backup.failed')->sole()->after['error'])->toContain('connexion refusée');
});

it('planifie la sauvegarde chaque nuit à 3 h, heure de Cotonou', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command, 'backup:run'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 3 * * *')
        ->and((string) $event->timezone)->toBe(config('duel.timezone'));
});

// --- G3 : module « État du système » ---

it('ouvre État du système à l\'administrateur, aux colonnes de la démo', function () {
    $this->actingAs(bkMember(), 'admin')
        ->get('/admin/system-status')
        ->assertOk()
        ->assertSeeInOrder(['État du système', 'Service', 'État', 'Mesure'])
        ->assertSeeInOrder(['API Laravel', 'Temps réel Reverb', 'PostgreSQL', 'Redis et files', 'Sauvegarde de la base'])
        ->assertSee('Lancer une sauvegarde');
});

it('refuse État du système aux autres rôles', function (AdminRole $role) {
    $this->actingAs(bkMember($role), 'admin')->get('/admin/system-status')->assertForbidden();
})->with([AdminRole::Validator, AdminRole::Sales, AdminRole::Support]);

it('donne la base et la file d\'attente opérationnelles, avec leur mesure', function () {
    expect(bkRow('api')['state'])->toBe('ok')
        ->and(bkRow('database'))->toMatchArray(['state' => 'ok'])
        ->and(bkRow('database')['measure'])->toStartWith('Base de ')
        ->and(bkRow('queue'))->toMatchArray(['state' => 'ok', 'measure' => 'Tâches en attente : 0 · en échec depuis 24 h : 0']);
});

it('signale une tâche en échec depuis moins de 24 h', function () {
    DB::table('failed_jobs')->insert([
        'uuid' => (string) Str::uuid(), 'connection' => 'redis', 'queue' => 'default',
        'payload' => '{}', 'exception' => 'Erreur', 'failed_at' => now()->subHour(),
    ]);

    expect(bkRow('queue')['state'])->toBe('degraded');
});

it('signale l\'absence de sauvegarde', function () {
    expect(bkRow('backup'))->toMatchArray(['state' => 'down', 'measure' => 'Aucune sauvegarde sur ce serveur']);
});

it('juge la dernière sauvegarde : copiée et récente, sans copie, trop ancienne', function () {
    Storage::fake('s3');
    bkExisting('duel-benin-20270110-020000.dump', 2);

    // Pas de disque extérieur configuré
    expect(bkRow('backup')['state'])->toBe('degraded')
        ->and(bkRow('backup')['measure'])->toContain('conservée 30 jours', 'copie hors du serveur non configurée');

    // Disque configuré, copie absente
    config(['backup.offsite_disk' => 's3']);
    expect(bkRow('backup')['measure'])->toContain('copie hors du serveur manquante');

    // Copie présente
    Storage::disk('s3')->put('duel-benin-20270110-020000.dump', 'copie');
    expect(bkRow('backup')['state'])->toBe('ok')
        ->and(bkRow('backup')['measure'])->toContain('copiée hors du serveur');

    // La quotidienne a manqué
    touch(Storage::disk('backups')->path('duel-benin-20270110-020000.dump'), now()->subHours(27)->getTimestamp());
    expect(bkRow('backup')['state'])->toBe('degraded');
});

it('ignore une sauvegarde interrompue', function () {
    Storage::disk('backups')->put('duel-benin-20270110-020000.dump.part', 'incomplet');

    expect(app(SystemHealth::class)->lastBackup())->toBeNull();
});

// --- G4 : « Lancer une sauvegarde » ---

it('lance la sauvegarde en file d\'attente et l\'écrit au journal, au nom du membre', function () {
    Queue::fake();
    $admin = bkMember();
    $this->actingAs($admin, 'admin');

    Livewire::test(SystemStatus::class)->callAction('backup')->assertNotified('Sauvegarde lancée.');

    Queue::assertPushed(RunBackup::class, 1);
    expect(AuditLog::where('action', 'backup.requested')->sole())
        ->actor_type->toBe('admin_user')
        ->actor_id->toEqual($admin->id);
});

it('refuse l\'action aux autres rôles', function () {
    Queue::fake();
    $this->actingAs(bkMember(AdminRole::Support), 'admin');

    Livewire::test(SystemStatus::class)->assertForbidden();

    Queue::assertNothingPushed();
});

// Trouvé à l'essai : sans environnement « staging », Horizon tournait en recette sans traiter aucune tâche.
it('donne des travailleurs à la file d\'attente en recette comme en production', function () {
    expect(config('horizon.environments'))->toHaveKeys(['staging', 'production']);
});

it('fait la sauvegarde quand la tâche s\'exécute, et la met en échec si la commande échoue', function () {
    bkFakeDump();
    (new RunBackup)->handle();
    expect(Storage::disk('backups')->files())->toHaveCount(1);

    bkFakeDump(ok: false);
    expect(fn () => (new RunBackup)->handle())->toThrow(DomainException::class);
});

// --- Relecture du lot 4 (groupe K) ---

it('écrit au journal quand la file interrompt la sauvegarde manuelle, sans doublon si la commande a déjà noté son échec', function () {
    (new RunBackup)->failed(new TimeoutExceededException('délai dépassé'));
    (new RunBackup)->failed(new DomainException('échec déjà noté par la commande'));

    expect(AuditLog::where('action', 'backup.failed')->sole()->after['error'])->toContain('interrompue', 'délai dépassé');
});

it("supprime une sauvegarde interrompue depuis plus d'un jour, pas celle qui est peut-être en cours", function () {
    bkExisting('duel-benin-20270101-030000.dump.part', 30);
    bkExisting('duel-benin-20270102-030000.dump.part', 2);
    bkFakeDump();

    $this->artisan('backup:run')->assertSuccessful();

    Storage::disk('backups')->assertMissing('duel-benin-20270101-030000.dump.part');
    Storage::disk('backups')->assertExists('duel-benin-20270102-030000.dump.part');
});

it("note l'échec quand pg_dump dépasse son délai", function () {
    Process::fake(fn () => throw new ProcessTimedOutException(
        new Symfony\Component\Process\Exception\ProcessTimedOutException(new Symfony\Component\Process\Process(['pg_dump']), 1),
        new ProcessResult(new Symfony\Component\Process\Process(['pg_dump'])),
    ));

    $this->artisan('backup:run')->assertFailed();

    expect(Storage::disk('backups')->files())->toBeEmpty()
        ->and(AuditLog::where('action', 'backup.failed')->sole()->after['error'])->toContain('30 minutes');
});
