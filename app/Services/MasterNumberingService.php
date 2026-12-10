<?php

namespace App\Services;

use App\Models\MasterNumberSetting;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class MasterNumberingService
{
    private const DEFAULTS = [
        'supplier' => ['label' => 'Format No. Supplier', 'prefix' => 'SP', 'separator' => '', 'digit_count' => 4],
        'pelanggan' => ['label' => 'Format No. Pelanggan', 'prefix' => 'PL', 'separator' => '', 'digit_count' => 4],
        'sales' => ['label' => 'Format No. Sales', 'prefix' => 'SL', 'separator' => '', 'digit_count' => 4],
        'item' => ['label' => 'Format No. Item', 'prefix' => 'ITM', 'separator' => '-', 'digit_count' => 4],
    ];

    public function preview(string $entity): string
    {
        $setting = $this->getOrCreateSetting($entity);

        return $setting->formatNumber($setting->last_number + 1);
    }

    public function generateNext(string $entity): string
    {
        return DB::transaction(function () use ($entity) {
            $setting = MasterNumberSetting::query()
                ->where('entity', $entity)
                ->lockForUpdate()
                ->first();

            if (! $setting) {
                $setting = $this->getOrCreateSetting($entity);
            }

            $next = $setting->last_number + 1;
            $setting->update(['last_number' => $next]);

            return $setting->formatNumber($next);
        });
    }

    private function getOrCreateSetting(string $entity): MasterNumberSetting
    {
        if (! isset(self::DEFAULTS[$entity])) {
            throw new InvalidArgumentException("Entitas penomoran master tidak dikenal: {$entity}");
        }

        $default = self::DEFAULTS[$entity];

        return MasterNumberSetting::query()->firstOrCreate(
            ['entity' => $entity],
            [
                'label' => $default['label'],
                'prefix' => $default['prefix'],
                'separator' => $default['separator'],
                'digit_count' => $default['digit_count'],
                'last_number' => 0,
            ]
        );
    }
}
