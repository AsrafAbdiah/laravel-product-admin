<?php

namespace App\Models;

use App\Models\Activity as TeamActivity;
use App\Models\Concerns\BelongsToTeam;
use App\Observers\ProductObserver;
use App\Support\Like;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Contracts\Activity;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @property int $team_id
 */
// "image_path" is fillable for the service, but no Form Request accepts it,
// so a client can't point a product at an arbitrary file.
#[Fillable(['category_id', 'name', 'sku', 'description', 'image_path', 'thumbnail_path', 'price', 'stock', 'low_stock_at', 'enabled'])]
#[ObservedBy(ProductObserver::class)]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use BelongsToTeam, HasFactory, LogsActivity, SoftDeletes;

    /**
     * Audit log: what to record when a product is created, changed,
     * moved to the trash, restored or deleted for good.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('products')
            ->logOnly(['name', 'sku', 'category.name', 'description', 'price', 'stock', 'low_stock_at', 'enabled', 'image_path'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(fn (string $event) => match ($event) {
                'deleted' => $this->isForceDeleting() ? "permanently deleted product \"{$this->name}\"" : "moved product \"{$this->name}\" to the trash",
                default => "{$event} product \"{$this->name}\"",
            });
    }

    /**
     * Log entries belong to the product's own team, even when written
     * outside a request (seeders, queued jobs).
     */
    public function tapActivity(Activity $activity, string $eventName): void
    {
        if ($activity instanceof TeamActivity) {
            $activity->team_id = $this->team_id;
        }
    }

    /**
     * A new product's low-stock level when none is given. Each product can
     * have its own (low_stock_at): it's running low at or below that number.
     */
    public const DEFAULT_LOW_STOCK_AT = 10;

    /**
     * Mirror the database default so a freshly created model reports it too.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'enabled' => true,
        'low_stock_at' => self::DEFAULT_LOW_STOCK_AT,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'stock' => 'integer',
            'low_stock_at' => 'integer',
            'enabled' => 'boolean',
        ];
    }

    /**
     * A product belongs to one category.
     *
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Every recorded change to this product's stock.
     *
     * @return HasMany<StockMovement, $this>
     */
    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /**
     * Public URL of the product image, or null when there is none.
     *
     * Built from the address the app is being visited on (asset()), not the
     * configured APP_URL, so it is always "same origin" for the page and
     * allowed by the Content-Security-Policy (img-src 'self').
     *
     * @return Attribute<?string, never>
     */
    protected function imageUrl(): Attribute
    {
        return Attribute::get(
            fn () => $this->image_path ? asset('storage/'.$this->image_path) : null
        );
    }

    /**
     * URL of the small picture for lists; the original when there's no thumbnail.
     *
     * @return Attribute<?string, never>
     */
    protected function thumbnailUrl(): Attribute
    {
        return Attribute::get(
            fn () => $this->thumbnail_path ? asset('storage/'.$this->thumbnail_path) : $this->image_url
        );
    }

    /**
     * Write one line of stock history: from $oldStock to the current stock.
     * The product's own team is used, even when no team is set (seeders, queues).
     */
    public function recordStockChange(int $oldStock, string $reason, ?string $note = null): StockMovement
    {
        return $this->stockMovements()->create([
            'team_id' => $this->team_id,
            'user_id' => auth()->id(),
            'old_stock' => $oldStock,
            'new_stock' => $this->stock,
            'change' => $this->stock - $oldStock,
            'reason' => $reason,
            'note' => $note,
        ]);
    }

    /**
     * At or below its own low-stock level (0 means: only when out of stock).
     */
    public function isLowStock(): bool
    {
        return $this->stock <= $this->low_stock_at;
    }

    /**
     * Filter by status: "enabled" or "disabled". Any other value is ignored.
     */
    #[Scope]
    protected function status(Builder $query, ?string $status): void
    {
        match ($status) {
            'enabled' => $query->where('enabled', true),
            'disabled' => $query->where('enabled', false),
            default => null,
        };
    }

    /**
     * Filter by category id when one is given.
     */
    #[Scope]
    protected function inCategory(Builder $query, ?int $categoryId): void
    {
        $query->when($categoryId, fn (Builder $q) => $q->where('category_id', $categoryId));
    }

    /**
     * Search by name or SKU when a term is given; % and _ in it are matched literally.
     */
    #[Scope]
    protected function search(Builder $query, ?string $term): void
    {
        $query->when($term, fn (Builder $q) => $q->where(function (Builder $q) use ($term) {
            Like::contains($q, $q->qualifyColumn('name'), $term);
            Like::contains($q, $q->qualifyColumn('sku'), $term, 'or');
        }));
    }

    /**
     * Only products at or below their own low-stock level.
     */
    #[Scope]
    protected function lowStock(Builder $query, bool $onlyLowStock = false): void
    {
        $query->when($onlyLowStock, fn (Builder $q) => $q->whereColumn('stock', '<=', 'low_stock_at'));
    }

    /**
     * Sort by a whitelisted field. A leading "-" means descending.
     * Falls back to newest first. "id" added as a tie-breaker so paging stays consistent.
     */
    #[Scope]
    protected function sorted(Builder $query, ?string $sort): void
    {
        if (! $sort) {
            $query->latest('id');

            return;
        }

        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';

        $query->orderBy(ltrim($sort, '-'), $direction)->orderByDesc('id');
    }
}
