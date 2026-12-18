<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

class Crew extends Model
{
    protected $guarded = [];

    /**
     * @return BelongsToMany<Category, $this>
     */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class)->withTimestamps();
    }

    /**
     * The same pivot table through a custom class and accessor.
     *
     * @return BelongsToMany<Category, $this, CrewPivot, 'assignment'>
     */
    public function castCategories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class)->using(CrewPivot::class)->as('assignment');
    }

    /**
     * @return MorphToMany<Category, $this>
     */
    public function labels(): MorphToMany
    {
        return $this->morphToMany(Category::class, 'labelable', 'labelables', 'labelable_id', 'category_id');
    }

    /**
     * The other side: this crew is the label of categories.
     *
     * @return MorphToMany<Category, $this>
     */
    public function labelled(): MorphToMany
    {
        return $this->morphedByMany(Category::class, 'labelable', 'labelables', 'category_id', 'labelable_id');
    }

    /**
     * @return MorphOne<Comment, $this>
     */
    public function comment(): MorphOne
    {
        return $this->morphOne(Comment::class, 'commentable');
    }

    /**
     * @return HasManyThrough<Crate, Depot, $this>
     */
    public function crates(): HasManyThrough
    {
        return $this->hasManyThrough(Crate::class, Depot::class)->orderBy('crates.name');
    }

    /**
     * @return HasOneThrough<Crate, Depot, $this>
     */
    public function crate(): HasOneThrough
    {
        return $this->hasOneThrough(Crate::class, Depot::class);
    }
}
