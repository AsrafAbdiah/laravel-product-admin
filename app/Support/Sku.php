<?php

namespace App\Support;

use App\Models\Product;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * A product's code (SKU or barcode): how it's tidied and checked, shared by
 * the product form, the API and spreadsheet imports.
 */
final class Sku
{
    /**
     * Trimmed and in capitals, so "abc-1 " and "ABC-1" are the same code.
     * Spreadsheet cells can hold a barcode as a number; it becomes text.
     */
    public static function normalise(mixed $value): ?string
    {
        if (is_float($value) && floor($value) === $value) {
            $value = sprintf('%.0f', $value);
        }

        $value = mb_strtoupper(trim((string) $value));

        return $value === '' ? null : $value;
    }

    /**
     * Rules for a value already passed through normalise(). The database
     * enforces uniqueness too (team_id, sku); these give a clear message first.
     *
     * @return array<int, mixed>
     */
    public static function rules(?Product $ignore = null): array
    {
        return [
            'string',
            'max:64',
            'regex:/^[A-Z0-9][A-Z0-9._\/-]*$/',
            TeamRule::unique('products', 'sku')->ignore($ignore)->withoutTrashed(),
            // A product in the trash keeps its code, so it can be restored as it was.
            function (string $attribute, mixed $value, Closure $fail) use ($ignore) {
                $inTrash = Product::onlyTrashed()
                    ->where('sku', $value)
                    ->when($ignore, fn (Builder $query) => $query->whereKeyNot($ignore->getKey()))
                    ->exists();

                if ($inTrash) {
                    $fail('A product in the trash already uses this SKU. Restore it, or delete it for good, first.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'sku.unique' => 'Another product already uses this SKU.',
            'sku.regex' => 'The SKU may only use letters, numbers and - _ . / and must start with a letter or number.',
        ];
    }
}
