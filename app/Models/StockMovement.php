<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One change to a product's stock level. Rows are only ever inserted,
 * never edited, so there is no updated_at column.
 *
 * @property int $team_id
 */
#[Fillable(['team_id', 'product_id', 'user_id', 'old_stock', 'new_stock', 'change', 'reason', 'note'])]
class StockMovement extends Model
{
    use BelongsToTeam;

    public const REASON_CREATED = 'created';

    public const REASON_UPDATED = 'updated';

    public const REASON_IMPORTED = 'imported';

    public const REASON_RECEIVED = 'received';

    public const REASON_SOLD = 'sold';

    public const REASON_DAMAGED = 'damaged';

    public const REASON_RETURNED = 'returned';

    public const REASON_COUNTED = 'counted';

    /**
     * The reasons a person picks when adjusting stock: its label, and whether
     * the quantity is added, taken away, or is the new stock level (a count).
     *
     * @var array<string, array{label: string, does: 'add'|'remove'|'set'}>
     */
    public const ADJUSTMENTS = [
        self::REASON_RECEIVED => ['label' => 'Received', 'does' => 'add'],
        self::REASON_SOLD => ['label' => 'Sold', 'does' => 'remove'],
        self::REASON_DAMAGED => ['label' => 'Damaged or lost', 'does' => 'remove'],
        self::REASON_RETURNED => ['label' => 'Returned by customer', 'does' => 'add'],
        self::REASON_COUNTED => ['label' => 'Stock count', 'does' => 'set'],
    ];

    public const UPDATED_AT = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'old_stock' => 'integer',
            'new_stock' => 'integer',
            'change' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /**
     * The product, even if it has since been moved to the trash.
     *
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /**
     * The admin who made the change. Null for system changes such as seeding.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Human-readable reason for the dashboard.
     */
    public function reasonLabel(): string
    {
        return match ($this->reason) {
            self::REASON_CREATED => 'Created',
            self::REASON_UPDATED => 'Edited',
            self::REASON_IMPORTED => 'Imported',
            default => self::ADJUSTMENTS[$this->reason]['label'] ?? ucfirst($this->reason),
        };
    }
}
