<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * GET /api/feeds/meta-catalog.xml: the product feed for the Meta catalog, read live from the database.
 */
class MetaCatalogFeedTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.meta.catalog_site_url' => 'https://www.volta-eg.com']);
    }

    private function feed(string $query = ''): \SimpleXMLElement
    {
        $response = $this->get('/api/feeds/meta-catalog.xml'.$query);
        $response->assertOk();
        $this->assertStringStartsWith('application/xml', $response->headers->get('Content-Type'));

        return simplexml_load_string($response->getContent());
    }

    /** Items keyed by g:id. */
    private function items(\SimpleXMLElement $xml): array
    {
        $items = [];
        foreach ($xml->channel->item as $item) {
            $g = $item->children('http://base.google.com/ns/1.0');
            $items[(string) $g->id] = $g;
        }

        return $items;
    }

    public function test_item_uses_the_pixel_id_and_live_price_and_stock(): void
    {
        $category = Category::factory()->create(['name_ar' => 'منظمات', 'name_en' => 'Stabilizers', 'status' => true]);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'name_ar' => 'منظم جهد 🔥 | ضمان سنتين',
            'name_en' => 'Voltage stabilizer',
            'description_ar' => "## المميزات\n- **حماية** كاملة\n- [اعرف أكثر](/product/1)",
            'slug' => 'voltage-stabilizer',
            'price' => 125000,
            'discount_price' => 99950,
            'shipping_cost' => 0,
            'stock' => 7,
            'image' => 'uploads/products/main.webp',
        ]);
        ProductImage::create(['product_id' => $product->id, 'image' => 'uploads/products/extra.webp']);

        $item = $this->items($this->feed())[(string) $product->id];

        $this->assertSame('منظم جهد', (string) $item->title);
        $this->assertSame('المميزات حماية كاملة اعرف أكثر', (string) $item->description);
        $this->assertSame('https://www.volta-eg.com/product/'.$product->id.'-voltage-stabilizer', (string) $item->link);
        $this->assertStringEndsWith('/storage/uploads/products/main.webp', (string) $item->image_link);
        $this->assertStringEndsWith('/storage/uploads/products/extra.webp', (string) $item->additional_image_link);
        $this->assertSame('1250.00 EGP', (string) $item->price);
        $this->assertSame('999.50 EGP', (string) $item->sale_price);
        $this->assertSame('in stock', (string) $item->availability);
        $this->assertSame('7', (string) $item->quantity_to_sell_on_facebook);
        $this->assertSame('منظمات', (string) $item->product_type);
        $this->assertSame('new', (string) $item->condition);
        $this->assertSame('VOLTA', (string) $item->brand);
        $this->assertSame('0.00 EGP', (string) $item->shipping->price);

        // A change in the dashboard shows at the next fetch.
        $product->update(['price' => 150000, 'discount_price' => 0, 'stock' => 0]);
        $item = $this->items($this->feed())[(string) $product->id];

        $this->assertSame('1500.00 EGP', (string) $item->price);
        $this->assertCount(0, $item->sale_price);
        $this->assertSame('out of stock', (string) $item->availability);
    }

    public function test_only_products_the_storefront_sells_are_listed(): void
    {
        $on = Category::factory()->create(['status' => true]);
        $off = Category::factory()->create(['status' => false]);

        $visible = Product::factory()->create(['category_id' => $on->id]);
        $switchedOff = Product::factory()->create(['category_id' => $on->id, 'status' => false]);
        $inHiddenCategory = Product::factory()->create(['category_id' => $off->id]);
        $deleted = Product::factory()->create(['category_id' => $on->id]);
        $deleted->delete();

        $ids = array_keys($this->items($this->feed()));

        $this->assertSame([(string) $visible->id], array_map('strval', $ids));
    }

    public function test_english_feed_and_escaping(): void
    {
        $category = Category::factory()->create(['status' => true]);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'name_en' => 'Voltafy <Pro> & "Max"',
            'description_en' => '',
            'meta_description_en' => '',
        ]);

        $item = $this->items($this->feed('?lang=en'))[(string) $product->id];

        $this->assertSame('Voltafy & "Max"', (string) $item->title);
        $this->assertSame('VOLTAFY', (string) $item->brand);
        $this->assertNotSame('', (string) $item->description);
    }
}
