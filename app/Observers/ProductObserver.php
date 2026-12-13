<?php

namespace App\Observers;

use App\Models\Product;
use App\Models\StockMovement;
use App\Notifications\LowStockNotification;
use App\Support\Roles;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Notification;

/**
 * Records a stock movement whenever a product's stock changes, wherever
 * the change comes from (API, dashboard or import). Doing it in one
 * observer means no code path can forget to log it.
 *
 * Callers can label the change by setting "stock_reason" (and an optional
 * "stock_note") in Laravel's Context, as imports and stock adjustments do;
 * otherwise the event name is used.
 */
class ProductObserver
{
    public function created(Product $product): void
    {
        $product->recordStockChange(0, Context::get('stock_reason', StockMovement::REASON_CREATED), Context::get('stock_note'));
    }

    public function updated(Product $product): void
    {
        if (! $product->wasChanged('stock')) {
            return;
        }

        // Inside "updated", getOriginal() still holds the value from before the save.
        $oldStock = (int) $product->getOriginal('stock');
        $product->recordStockChange($oldStock, Context::get('stock_reason', StockMovement::REASON_UPDATED), Context::get('stock_note'));

        // Alert only when stock *crosses* the product's low-stock level, not on every change below it.
        if ($oldStock > $product->low_stock_at && $product->isLowStock()) {
            Notification::send(
                $product->team->membersWithRole([Roles::OWNER, Roles::ADMIN]),
                new LowStockNotification($product),
            );
        }
    }
}
