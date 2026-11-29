<?php

namespace App\Models;

use App\Enums\ProductStatus;
use App\Enums\Roast;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'category_id', 'name', 'slug', 'sku', 'status', 'roast', 'origin', 'process', 'tasting_notes',
        'price', 'compare_at_price', 'stock', 'weight_grams', 'is_featured', 'description', 'image',
        'gallery', 'brew_guide', 'specifications', 'released_on', 'units_sold', 'intensity', 'best_before', 'story', 'shop_data',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ProductStatus::class,
            'roast' => Roast::class,
            'tagline' => 'array',
            'tasting_notes' => 'array',
            'price' => 'decimal:2',
            'compare_at_price' => 'decimal:2',
            'rating' => 'integer',
            'intensity' => 'integer',
            'stock' => 'integer',
            'weight_grams' => 'integer',
            'is_featured' => 'boolean',
            'gallery' => 'array',
            'brew_guide' => 'array',
            'specifications' => 'array',
            'shop_data' => 'array',
            'released_on' => 'date',
            'units_sold' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return BelongsToMany<Tag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class);
    }

    /**
     * The products in a gift box.
     *
     * @return BelongsToMany<Product, $this>
     */
    public function contents(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'bundle_items', 'bundle_id', 'product_id');
    }
}
