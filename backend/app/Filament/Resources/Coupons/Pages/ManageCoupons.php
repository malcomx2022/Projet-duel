<?php

namespace App\Filament\Resources\Coupons\Pages;

use App\Filament\Resources\Coupons\CouponResource;
use App\Models\Coupon;
use App\Services\Coupons;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageCoupons extends ManageRecords
{
    protected static string $resource = CouponResource::class;

    public function getSubheading(): ?string
    {
        return __('admin.coupons.description');
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label(__('admin.coupons.new'))
                ->modalHeading(__('admin.coupons.new'))
                // Actif d'emblée, comme dans la démo ; le texte de la remise va dans coupon_translations.
                ->using(fn (array $data): Coupon => app(Coupons::class)->save(null, $data)),
        ];
    }
}
