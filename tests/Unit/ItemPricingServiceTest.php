<?php

namespace Tests\Unit;

use App\Models\Item;
use App\Models\ItemDiscount;
use App\Models\ItemPrice;
use App\Models\ItemUnit;
use App\Services\ItemPricingService;
use App\Services\PurchasingService;
use Illuminate\Database\Eloquent\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Unit test (tanpa menyentuh database: relasi di-set manual) untuk kalkulasi konversi satuan, multi harga jual
 * dan diskon bertingkat "10+5+2".
 */
class ItemPricingServiceTest extends TestCase
{
    private ItemPricingService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->svc = new ItemPricingService;
    }

    /** Item Pcs (dasar, id 1) -> Pak isi 12 (id 2) -> Dus isi 24 (id 3), harga jual dasar 1.000. */
    private function item(string $mode = 'single', array $prices = [], array $discounts = [], ?string $tiered = null): Item
    {
        $item = new Item(['kode' => 'U-1', 'base_unit_id' => 1, 'harga_jual_default' => 1000, 'price_mode' => $mode, 'tiered_discount' => $tiered]);
        $item->setRelation('unitConversions', new Collection([
            new ItemUnit(['unit_id' => 2, 'konversi' => 12]),
            new ItemUnit(['unit_id' => 3, 'konversi' => 24]),
        ]));
        $item->setRelation('prices', new Collection(array_map(fn ($p) => new ItemPrice($p), $prices)));
        $item->setRelation('discounts', new Collection(array_map(fn ($d) => new ItemDiscount($d), $discounts)));

        return $item;
    }

    public static function tieredCases(): array
    {
        return [
            'tanpa diskon' => [100000, null, 100000.0, 0.0],
            'satu tingkat' => [100000, '10', 90000.0, 10.0],
            '10+5+2' => [100000, '10+5+2', 83790.0, 16.21],
            'array & koma' => [200000, ['10', '5,5'], 170100.0, 14.95],
            'spasi & nol diabaikan' => [50000, ' 20 + 0 + 10 ', 36000.0, 28.0],
            'lebih dari 100 dibatasi' => [10000, '150', 0.0, 100.0],
        ];
    }

    #[DataProvider('tieredCases')]
    public function test_tiered_discount(float $base, array|string|null $expr, float $net, float $effective): void
    {
        $r = $this->svc->calculateTieredDiscount($base, $expr);

        $this->assertSame($net, $r['net_amount']);
        $this->assertEqualsWithDelta($effective, $r['effective_percent'], 0.01);
        $this->assertEqualsWithDelta($base - $net, $r['discount_amount'], 0.001);
    }

    public function test_purchasing_discount_factor_matches_pricing_service(): void
    {
        $this->assertEqualsWithDelta(0.8379, PurchasingService::discountFactor('10+5+2'), 1e-9);
        $this->assertSame(
            round(100000 * PurchasingService::discountFactor('10+5+2'), 2),
            $this->svc->calculateTieredDiscount(100000, '10+5+2')['net_amount'],
        );
    }

    public function test_unit_conversion_to_base_quantity(): void
    {
        $item = $this->item();

        $this->assertSame(1.0, $this->svc->getConversionFactor($item, null));
        $this->assertSame(1.0, $this->svc->getConversionFactor($item, 1));
        $this->assertSame(12.0, $this->svc->getConversionFactor($item, 2));
        $this->assertSame(24.0, $this->svc->getConversionFactor($item, 3));
        $this->assertSame(1.0, $this->svc->getConversionFactor($item, 99), 'Satuan tak terdaftar dianggap satuan dasar');

        $this->assertSame(36.0, $this->svc->convertToBaseQty($item, 2, 3));
        $this->assertSame(12.0, $this->svc->convertToBaseQty($item, 3, 0.5));
    }

    public function test_single_price_scales_with_unit(): void
    {
        $r = $this->svc->resolveSellingPrice($this->item(), 1, 2);
        $this->assertSame(12000.0, $r['gross_price']);
        $this->assertSame(12000.0, $r['net_price']);
    }

    public function test_price_by_quantity_ranges(): void
    {
        $item = $this->item('qty', [
            ['mode' => 'qty', 'min_qty' => 1, 'max_qty' => 9, 'harga_jual' => 1000],
            ['mode' => 'qty', 'min_qty' => 10, 'max_qty' => 49, 'harga_jual' => 950],
            ['mode' => 'qty', 'min_qty' => 50, 'max_qty' => 0, 'harga_jual' => 900],
        ]);

        $this->assertSame(1000.0, $this->svc->resolveSellingPrice($item, 5)['gross_price']);
        $this->assertSame(950.0, $this->svc->resolveSellingPrice($item, 10)['gross_price']);
        $this->assertSame(950.0, $this->svc->resolveSellingPrice($item, 49)['gross_price']);
        $this->assertSame(900.0, $this->svc->resolveSellingPrice($item, 500)['gross_price'], 'max_qty 0 = tanpa batas atas');
        // harga per satuan dasar dikalikan konversi bila dijual per Pak
        $this->assertSame(11400.0, $this->svc->resolveSellingPrice($item, 10, 2)['gross_price']);
    }

    public function test_price_by_customer_level_and_unit(): void
    {
        $level = $this->item('level', [
            ['mode' => 'level', 'customer_group_id' => 7, 'harga_jual' => 900],
            ['mode' => 'level', 'level_harga' => 'Level 2', 'harga_jual' => 850],
        ]);
        $this->assertSame(900.0, $this->svc->resolveSellingPrice($level, 1, null, 7)['gross_price']);
        $this->assertSame(850.0, $this->svc->resolveSellingPrice($level, 1, null, null, 'Level 2')['gross_price']);
        $this->assertSame(1000.0, $this->svc->resolveSellingPrice($level, 1, null, 99)['gross_price'], 'Grup tanpa harga khusus memakai harga default');

        $unit = $this->item('unit', [
            ['mode' => 'unit', 'unit_id' => 2, 'harga_jual' => 11000],
            ['mode' => 'unit', 'unit_id' => 3, 'harga_jual' => 21000],
        ]);
        $this->assertSame(11000.0, $this->svc->resolveSellingPrice($unit, 1, 2)['gross_price']);
        $this->assertSame(21000.0, $this->svc->resolveSellingPrice($unit, 1, 3)['gross_price']);
    }

    public function test_item_discount_rows_take_priority_over_tiered_text(): void
    {
        $item = $this->item('single', [], [
            ['customer_group_id' => null, 'pot_1' => 10, 'pot_2' => 5, 'pot_3' => 0, 'pot_4' => 0],
            ['customer_group_id' => 3, 'pot_1' => 20, 'pot_2' => 0, 'pot_3' => 0, 'pot_4' => 0],
        ], '50');

        $this->assertSame(855.0, $this->svc->resolveSellingPrice($item)['net_price']);
        $this->assertSame(800.0, $this->svc->resolveSellingPrice($item, 1, null, 3)['net_price']);

        $textOnly = $this->item('single', [], [], '10+5+2');
        $r = $this->svc->resolveSellingPrice($textOnly);
        $this->assertSame(837.9, $r['net_price']);
        $this->assertSame([10.0, 5.0, 2.0], $r['discount_steps']);
    }
}
