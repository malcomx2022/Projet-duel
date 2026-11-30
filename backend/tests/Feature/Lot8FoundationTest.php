<?php

use App\Enums\AdminRole;

// Lot 8, groupe A : les six modules du lot et le rôle qui les ouvre (docs/plans/lot-8.md, « Droits par rôle »).
// Les modules eux-mêmes arrivent groupe par groupe ; leurs droits s'appuient sur ces clés.

it('ouvre chaque module du lot 8 aux seuls rôles du plan', function (string $module, array $roles) {
    foreach (AdminRole::cases() as $role) {
        expect($role->allows($module))->toBe(in_array($role, $roles, true), "{$role->value} sur {$module}");
    }
})->with([
    'import en lot' => ['imports', [AdminRole::Admin, AdminRole::Validator]],
    'commerçants et QR' => ['merchants', [AdminRole::Admin, AdminRole::Sales]],
    'coupons' => ['coupons', [AdminRole::Admin, AdminRole::Sales]],
    'tournois' => ['tournaments', [AdminRole::Admin, AdminRole::Sales]],
    'notifications' => ['notifications', [AdminRole::Admin, AdminRole::Sales]],
    'rapports sponsors' => ['sponsor_reports', [AdminRole::Admin, AdminRole::Sales]],
]);

it('ne change rien aux modules des lots précédents', function () {
    expect(AdminRole::Support->allows('reports'))->toBeTrue() // les Signalements gardent leur clé
        ->and(AdminRole::Sales->allows('reports'))->toBeFalse()
        ->and(AdminRole::Validator->allows('questions'))->toBeTrue()
        ->and(AdminRole::Sales->allows('payments'))->toBeTrue()
        ->and(AdminRole::Support->allows('sponsors'))->toBeFalse();
});
