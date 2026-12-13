<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Support\Like;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Quick search for the Ctrl+K command palette. Both models use the
 * BelongsToTeam global scope, so only the current shop's records can match.
 */
class SearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Product::class);

        $term = trim((string) ($request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? ''));

        if ($term === '') {
            return response()->json(['products' => [], 'categories' => []]);
        }

        $products = Product::search($term)
            ->with('category:id,name')
            ->orderBy('name')
            ->limit(8)
            ->get(['id', 'name', 'sku', 'category_id', 'stock'])
            ->map(fn (Product $product) => [
                'id' => $product->id,
                'name' => $product->name,
                'category' => $product->category?->name,
                'sku' => $product->sku,
                'stock' => $product->stock,
                'url' => route('products.show', $product),
            ]);

        $categories = Like::contains(Category::query(), 'categories.name', $term)
            ->withCount('products')
            ->orderBy('name')
            ->limit(5)
            ->get(['id', 'name'])
            ->map(fn (Category $category) => [
                'id' => $category->id,
                'name' => $category->name,
                'products_count' => $category->products_count,
                'url' => route('products.index', ['category_id' => $category->id]),
            ]);

        return response()->json(['products' => $products, 'categories' => $categories]);
    }
}
