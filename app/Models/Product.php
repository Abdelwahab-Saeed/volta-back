<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Support\Money;
use App\Traits\HasSlug;
use App\Traits\HasTranslations;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class Product extends Model
{
    use HasFactory, HasSlug, HasTranslations, SoftDeletes;

    protected $fillable = [
        'category_id',
        'name_ar',
        'name_en',
        'description_ar',
        'description_en',
        'price',
        'discount',
        'discount_price',
        'cost_price',
        'shipping_cost',
        'stock',
        'image',
        'preview_url',
        'status',
        'product_order',
        'slug',
        'meta_title_ar',
        'meta_title_en',
        'meta_description_ar',
        'meta_description_en',
    ];

    protected array $translatable = ['name', 'description', 'meta_title', 'meta_description'];

    /** Columns the URL slug is made from, English first (HasSlug). */
    protected array $slugSources = ['name_en', 'name_ar'];

    // Pre-piasters backup columns, removed by the drop_legacy_money_columns migration.
    protected $hidden = ['price_legacy', 'discount_price_legacy', 'cost_price_legacy', 'shipping_cost_legacy'];

    protected $casts = [
        'price' => MoneyCast::class,
        'discount' => 'decimal:2',
        'discount_price' => MoneyCast::class,
        'cost_price' => MoneyCast::class,
        'shipping_cost' => MoneyCast::class,
        'status' => 'boolean',
        'product_order' => 'integer',
    ];

    protected $appends = ['final_price'];


    // 🔗 Relationships
    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Products the storefront may show and sell: switched on, in a switched-on category.
     * Deleted products and deleted categories are already left out by soft deletes.
     */
    public function scopeVisible($query)
    {
        return $query->where('status', true)
            ->whereHas('category', fn ($category) => $category->where('status', true));
    }

    /**
     * The order the dashboard set (product_order, smallest first), then products without one, newest
     * first. The id makes the order total, so pages of a paginated list never repeat or skip a product.
     */
    public function scopeInDisplayOrder($query)
    {
        return $query->orderByRaw('product_order IS NULL, product_order ASC')
            ->latest()
            ->orderByDesc('id');
    }

    /**
     * The same rule as scopeVisible(), for a product already loaded (possibly with trashed ones).
     */
    public function isSellable(): bool
    {
        return !$this->trashed() && (bool) $this->status && (bool) $this->category?->status;
    }

    /**
     * Selling price in piasters.
     */
    /**
     * getFinalPriceAttribute() in SQL (piasters), so the storefront filters and sorts by the price the
     * customer actually sees. Keep the two in step.
     */
    public const FINAL_PRICE_SQL = '(CASE WHEN discount_price > 0 THEN discount_price ELSE price END)';

    public function getFinalPriceAttribute(): ?int
    {
        if ($this->discount_price > 0) {
            return $this->discount_price;
        }
        return $this->price;
    }

    /**
     * Appended attributes skip cast serialization, so final_price is converted to pounds here
     * to match the other money fields in raw-model responses.
     */
    public function toArray()
    {
        $array = parent::toArray();

        if (array_key_exists('final_price', $array)) {
            $array['final_price'] = Money::toDecimalString($this->final_price);
        }

        return $array;
    }

    public function wishlistedBy()
    {
        return $this->belongsToMany(User::class, 'wishlists')->withTimestamps();
    }

    public function comparedBy()
    {
        return $this->belongsToMany(User::class, 'comparisons')->withTimestamps();
    }

    public function orderItems()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function offers()
    {
        return $this->belongsToMany(Offer::class)->withPivot('quantity');
    }

    public function features()
    {
        return $this->hasMany(ProductFeature::class);
    }

    public function extraImages()
    {
        return $this->hasMany(ProductImage::class);
    }
}

