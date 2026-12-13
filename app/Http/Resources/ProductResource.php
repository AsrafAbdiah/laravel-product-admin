<?php

namespace App\Http\Resources;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Product
 */
class ProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'sku' => $this->sku,
            'description' => $this->description,
            'image_url' => $this->image_url,
            // Kept as a string ("19.90") so money never suffers float rounding.
            'price' => $this->price,
            'stock' => $this->stock,
            'low_stock_at' => $this->low_stock_at,
            'enabled' => $this->enabled,
            'category_id' => $this->category_id,
            'category' => new CategoryResource($this->whenLoaded('category')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            // Only shown for products in the trash.
            'deleted_at' => $this->when($this->trashed(), fn () => $this->deleted_at->toIso8601String()),
        ];
    }
}
