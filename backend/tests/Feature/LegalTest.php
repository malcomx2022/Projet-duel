<?php

use App\Enums\AdminRole;
use App\Filament\Pages\ManageSettings;
use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Services\Settings;
use Livewire\Livewire;

// Règlement du jeu et information sur les données personnelles : lus sans compte, modifiables dans Réglages.

beforeEach(fn () => $this->seed());

it('sert le règlement et les données personnelles sans compte, en français', function (string $document, string $heading) {
    $this->getJson("/api/v1/legal/{$document}")
        ->assertOk()
        ->assertJsonPath('data.document', $document)
        ->assertJsonPath('data.locale', 'fr')
        ->assertJson(fn ($json) => $json->where('data.body', fn (string $body) => str_contains($body, $heading))->etc());
})->with([
    ['rules', '## Lots'],
    ['privacy', '## Vos droits'],
]);

it('sert l\'anglais quand il existe, le français sinon', function () {
    app(Settings::class)->set('locales', ['fr', 'en']); // français seul au départ : l'anglais se coche dans Réglages
    app(Settings::class)->set('legal.rules', ['fr' => 'Texte', 'en' => 'Text']);

    $this->getJson('/api/v1/legal/rules', ['Accept-Language' => 'en'])->assertJsonPath('data.body', 'Text')->assertJsonPath('data.locale', 'en');
    $this->getJson('/api/v1/legal/privacy', ['Accept-Language' => 'en'])->assertJsonPath('data.locale', 'fr');
});

it('répond 404 pour un texte vide ou un document inconnu', function () {
    app(Settings::class)->set('legal.privacy', ['fr' => '', 'en' => '']);

    $this->getJson('/api/v1/legal/privacy')->assertNotFound()->assertJsonPath('error.code', 'not_found');
    $this->getJson('/api/v1/legal/cgv')->assertNotFound();
});

it('reste lisible quand le jeu est en maintenance', function () {
    app(Settings::class)->set('maintenance', true);

    $this->getJson('/api/v1/duels/1')->assertStatus(503);
    $this->getJson('/api/v1/legal/rules')->assertOk();
});

it('se modifie dans Réglages, avec une trace au journal', function () {
    $this->actingAs($admin = AdminUser::factory()->role(AdminRole::Admin)->withTwoFactor()->create(), 'admin');

    Livewire::test(ManageSettings::class)
        ->fillForm(['legal.rules.fr' => "  ## Lots\nTexte validé par le juriste.  ", 'legal.rules.en' => ''])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(Settings::class)->get('legal.rules'))->toEqual(['fr' => "## Lots\nTexte validé par le juriste.", 'en' => ''])
        ->and(AuditLog::where('action', 'setting.updated')->where('actor_id', (string) $admin->id)->count())->toBe(1);
    $this->getJson('/api/v1/legal/rules')->assertJsonPath('data.body', "## Lots\nTexte validé par le juriste.");
});

it('refuse un règlement français vide', function () {
    $this->actingAs(AdminUser::factory()->role(AdminRole::Admin)->withTwoFactor()->create(), 'admin');

    Livewire::test(ManageSettings::class)->fillForm(['legal.rules.fr' => ''])->call('save')->assertHasFormErrors(['legal.rules.fr']);
});
