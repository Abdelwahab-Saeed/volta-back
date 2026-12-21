<?php

namespace App\Http\Controllers\Feed;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Support\Money;
use App\Support\PlainText;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use XMLWriter;

/**
 * Product feed for the Meta (Facebook/Instagram) catalog: RSS 2.0 with the g: fields Meta reads.
 * Built from the database on every request, so new products, prices and stock show up at Meta's next fetch.
 *
 * g:id is the product id, the same value the Pixel and the server Purchase event send as content_ids,
 * so Meta matches events to catalog items. Never change it to a SKU or slug without changing those too.
 *
 * Only products the storefront sells are listed (Product::visible()). A product switched off or deleted
 * drops out of the feed, and Meta removes it at the next fetch of a scheduled feed.
 */
class MetaCatalogFeedController extends Controller
{
    public function __invoke(Request $request)
    {
        $locale = $request->query('lang') === 'en' ? 'en' : 'ar';
        $siteUrl = rtrim((string) config('services.meta.catalog_site_url'), '/');

        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('rss');
        $xml->writeAttribute('version', '2.0');
        $xml->writeAttribute('xmlns:g', 'http://base.google.com/ns/1.0');
        $xml->startElement('channel');
        $xml->writeElement('title', $locale === 'en' ? 'Volta' : 'فولتا');
        $xml->writeElement('link', $siteUrl.'/');
        $xml->writeElement('description', 'Volta products');

        Product::visible()
            ->with(['category', 'extraImages'])
            ->inDisplayOrder()
            ->chunk(200, function ($products) use ($xml, $locale, $siteUrl) {
                foreach ($products as $product) {
                    $this->writeItem($xml, $product, $locale, $siteUrl);
                }
            });

        $xml->endElement(); // channel
        $xml->endElement(); // rss
        $xml->endDocument();

        return response($xml->outputMemory(), 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            // Short, so a proxy never hands Meta an old price or stock.
            'Cache-Control' => 'public, max-age=300',
        ]);
    }

    private function writeItem(XMLWriter $xml, Product $product, string $locale, string $siteUrl): void
    {
        $name = $product->translate('name', $locale);
        $title = PlainText::shortName($name, 150);
        $description = PlainText::truncate(PlainText::fromRichText(
            $product->translate('description', $locale)
                ?: $product->translate('meta_description', $locale)
                ?: $name
        ), 5000);

        $images = collect([$product->image])
            ->merge($product->extraImages->pluck('image'))
            ->filter()
            ->map(fn (string $path) => $this->imageUrl($path))
            ->values();

        $path = '/product/'.$product->id.($product->slug ? '-'.$product->slug : '');
        $stock = max(0, (int) $product->stock);

        $xml->startElement('item');
        $this->g($xml, 'id', (string) $product->id);
        $this->g($xml, 'title', $title ?: 'Volta #'.$product->id);
        $this->g($xml, 'description', $description ?: $title);
        $this->g($xml, 'link', $siteUrl.$path);
        if ($images->isNotEmpty()) {
            $this->g($xml, 'image_link', $images->first());
            foreach ($images->slice(1)->take(10) as $extra) {
                $this->g($xml, 'additional_image_link', $extra);
            }
        }
        $this->g($xml, 'brand', $this->brand($product));
        $this->g($xml, 'condition', 'new');
        $this->g($xml, 'availability', $stock > 0 ? 'in stock' : 'out of stock');
        $this->g($xml, 'quantity_to_sell_on_facebook', (string) $stock);
        $this->g($xml, 'price', $this->money($product->price));
        if ($product->discount_price > 0 && $product->discount_price < $product->price) {
            $this->g($xml, 'sale_price', $this->money($product->discount_price));
        }
        if ($category = $product->category?->translate('name', $locale)) {
            $this->g($xml, 'product_type', PlainText::fromRichText($category));
        }
        $xml->startElement('g:shipping');
        $this->g($xml, 'country', 'EG');
        $this->g($xml, 'price', $this->money((int) $product->shipping_cost)); // per piece; 0 = free
        $xml->endElement();
        $xml->endElement(); // item
    }

    private function g(XMLWriter $xml, string $field, string $value): void
    {
        $xml->writeElement('g:'.$field, $value);
    }

    /** "1250.00 EGP" from piasters. */
    private function money(?int $piasters): string
    {
        return Money::toDecimalString($piasters ?? 0).' EGP';
    }

    private function imageUrl(string $path): string
    {
        return Str::startsWith($path, ['http://', 'https://']) ? $path : Storage::disk('public')->url($path);
    }

    /** Same rule as productBrand() in the storefront: the two brands Volta sells. */
    private function brand(Product $product): string
    {
        $names = $product->name_en.' '.$product->name_ar;

        return preg_match('/voltafy/i', $names) ? 'VOLTAFY' : 'VOLTA';
    }
}
