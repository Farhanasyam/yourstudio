<?php

namespace Tests\Feature;

use App\Models\{Barcode, Item, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BarcodeEan13MigrationTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_items_with_only_code128_get_an_ean13_for_labels(): void
    {
        $super = User::where('role', 'superadmin')->first();
        $this->check('seeder makes in-store EAN-13 codes', Barcode::where('barcode_type', 'EAN13')->where('barcode_value', 'like', '20%')->count() === Item::count()
            && !Barcode::where('barcode_type', 'CODE128')->exists());

        // Like an install seeded before: every item only has a CODE128 sample code
        Barcode::query()->delete();
        foreach (Item::orderBy('id')->get() as $i => $item) {
            Barcode::create(['item_id' => $item->id, 'barcode_type' => 'CODE128', 'barcode_value' => (string) (1000000001 + $i), 'is_active' => true, 'created_by' => $super->id]);
        }
        $item = Item::orderBy('id')->first();
        $item->update(['is_active' => true, 'selling_price' => 15000, 'stock_quantity' => 10]);

        (require database_path('migrations/2026_09_30_000002_add_ean13_barcode_to_items_without_one.php'))->up();

        $ean = Barcode::where('item_id', $item->id)->where('barcode_type', 'EAN13')->value('barcode_value');
        $this->check('every item got one EAN-13', Barcode::where('barcode_type', 'EAN13')->count() === Item::count(), (string) Barcode::where('barcode_type', 'EAN13')->count());
        $this->check('valid in-store EAN-13', $ean && str_starts_with($ean, '20') && Barcode::detectType($ean) === 'EAN13', (string) $ean);
        $this->check('old CODE128 codes are kept', Barcode::where('barcode_type', 'CODE128')->count() === Item::count());

        $labels = $this->actingAs($super)->get('/barcodes/labels?items[' . $item->id . ']=1')->getContent();
        $this->check('label prints the EAN-13', str_contains($labels, '"value":"' . $ean . '","type":"EAN13"'));
        foreach ([$ean, '1000000001'] as $code) {
            $r = $this->postJson('/kasir/search-barcode', ['barcode' => $code]);
            $this->check("kasir still finds the item by $code", $r->json('item.id') === $item->id || $r->json('data.id') === $item->id || str_contains($r->getContent(), '"id":' . $item->id), $r->getContent());
        }

        // Running it again adds nothing
        (require database_path('migrations/2026_09_30_000002_add_ean13_barcode_to_items_without_one.php'))->up();
        $this->check('second run adds nothing', Barcode::where('barcode_type', 'EAN13')->count() === Item::count());

        $this->assertChecksPassed();
    }
}
