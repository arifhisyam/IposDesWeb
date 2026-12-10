<?php

namespace App\Services;

use App\Models\Item;

class ItemPricingService
{
    /**
     * Hitung diskon bertingkat (misal "10+5+2" atau [10, 5, 2]).
     *
     * @param  array<int, float|int|string>|string|null  $discounts
     * @return array{base_amount: float, discount_amount: float, net_amount: float, effective_percent: float, steps: array<int, float>}
     */
    public function calculateTieredDiscount(float $baseAmount, array|string|null $discounts): array
    {
        $steps = $this->parseDiscountSteps($discounts);
        $current = max(0.0, $baseAmount);

        foreach ($steps as $pct) {
            $pct = max(0.0, min(100.0, $pct));
            $current *= (1.0 - ($pct / 100.0));
        }

        $net = round($current, 2);
        $discountAmount = round(max(0.0, $baseAmount - $net), 2);
        $effectivePercent = $baseAmount > 0
            ? round(($discountAmount / $baseAmount) * 100.0, 4)
            : 0.0;

        return [
            'base_amount' => round($baseAmount, 2),
            'discount_amount' => $discountAmount,
            'net_amount' => $net,
            'effective_percent' => $effectivePercent,
            'steps' => $steps,
        ];
    }

    /**
     * Konversi qty dari satuan tertentu ke satuan dasar item.
     */
    public function convertToBaseQty(Item $item, ?int $unitId, float $qty): float
    {
        $factor = $this->getConversionFactor($item, $unitId);

        return round($qty * $factor, 4);
    }

    public function getConversionFactor(Item $item, ?int $unitId): float
    {
        if (! $unitId || (int) $unitId === (int) $item->base_unit_id) {
            return 1.0;
        }

        $conv = $item->unitConversions->firstWhere('unit_id', $unitId);

        return $conv && (float) $conv->konversi > 0 ? (float) $conv->konversi : 1.0;
    }

    /**
     * Resolve harga jual + diskon bertingkat untuk item berdasarkan mode harga.
     *
     * @return array{gross_price: float, discount_amount: float, net_price: float, effective_discount_percent: float, discount_steps: array<int, float>}
     */
    public function resolveSellingPrice(
        Item $item,
        float $qty = 1.0,
        ?int $unitId = null,
        ?int $customerGroupId = null,
        ?string $levelHarga = null,
    ): array {
        $item->loadMissing(['unitConversions', 'prices', 'discounts']);

        $factor = $this->getConversionFactor($item, $unitId);
        $grossPrice = (float) $item->harga_jual_default * $factor;

        if ($item->price_mode === 'unit' && $unitId) {
            $match = $item->prices
                ->where('mode', 'unit')
                ->firstWhere('unit_id', $unitId);
            if ($match) {
                $grossPrice = (float) $match->harga_jual;
            }
        } elseif ($item->price_mode === 'qty') {
            $match = $item->prices
                ->where('mode', 'qty')
                ->filter(function ($p) use ($qty, $unitId) {
                    $unitOk = ! $unitId || ! $p->unit_id || (int) $p->unit_id === (int) $unitId;
                    $minOk = $qty >= (float) $p->min_qty;
                    $maxOk = (float) $p->max_qty <= 0 || $qty <= (float) $p->max_qty;

                    return $unitOk && $minOk && $maxOk;
                })
                ->sortByDesc('min_qty')
                ->first();

            if ($match) {
                $grossPrice = (float) $match->harga_jual;
                if ($unitId && ! $match->unit_id) {
                    $grossPrice *= $factor;
                }
            }
        } elseif ($item->price_mode === 'level') {
            $match = $item->prices
                ->where('mode', 'level')
                ->first(function ($p) use ($customerGroupId, $levelHarga) {
                    if ($customerGroupId && (int) $p->customer_group_id === (int) $customerGroupId) {
                        return true;
                    }
                    if ($levelHarga && $p->level_harga === $levelHarga) {
                        return true;
                    }

                    return false;
                });

            if ($match) {
                $grossPrice = (float) $match->harga_jual;
                if ($unitId && ! $match->unit_id) {
                    $grossPrice *= $factor;
                }
            }
        }

        // Resolve tiered discount
        $discountSteps = null;
        $discountRow = null;
        if ($customerGroupId) {
            $discountRow = $item->discounts->firstWhere('customer_group_id', $customerGroupId);
        }
        if (! $discountRow) {
            $discountRow = $item->discounts->firstWhere('customer_group_id', null);
        }

        if ($discountRow) {
            $discountSteps = [
                (float) $discountRow->pot_1,
                (float) $discountRow->pot_2,
                (float) $discountRow->pot_3,
                (float) $discountRow->pot_4,
            ];
        } elseif ($item->tiered_discount) {
            $discountSteps = $item->tiered_discount;
        }

        $calc = $this->calculateTieredDiscount($grossPrice, $discountSteps);

        return [
            'gross_price' => $calc['base_amount'],
            'discount_amount' => $calc['discount_amount'],
            'net_price' => $calc['net_amount'],
            'effective_discount_percent' => $calc['effective_percent'],
            'discount_steps' => $calc['steps'],
        ];
    }

    /**
     * @param  array<int, float|int|string>|string|null  $discounts
     * @return array<int, float>
     */
    private function parseDiscountSteps(array|string|null $discounts): array
    {
        if (is_null($discounts) || $discounts === '') {
            return [];
        }

        $raw = is_string($discounts) ? explode('+', $discounts) : $discounts;
        $steps = [];

        foreach ($raw as $item) {
            $val = (float) str_replace(',', '.', trim((string) $item));
            if ($val > 0) {
                $steps[] = $val;
            }
        }

        return $steps;
    }
}
