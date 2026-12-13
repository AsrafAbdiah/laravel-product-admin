<?php

namespace App\Exports;

use App\Models\Product;
use App\Support\LocalTime;
use App\Support\SpreadsheetText;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;

/**
 * Exports products to Excel. FromQuery makes Laravel-Excel read the
 * rows in chunks, so large tables don't get loaded into memory at once.
 *
 * WithStrictNullComparison matters: without it a stock of 0 is treated
 * like null and written as an empty cell.
 */
class ProductsExport implements FromQuery, ShouldAutoSize, WithHeadings, WithMapping, WithStrictNullComparison
{
    use Exportable;

    /**
     * @param  Builder<Product>  $query  an already-filtered product query
     */
    public function __construct(private Builder $query) {}

    /**
     * @return Builder<Product>
     */
    public function query(): Builder
    {
        return $this->query;
    }

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return ['ID', 'Name', 'Category', 'Description', 'Price', 'Stock', 'Low stock at', 'Status', 'Created At'];
    }

    /**
     * @param  Product  $row
     * @return array<int, mixed>
     */
    public function map(mixed $row): array
    {
        // Text typed by users can't become a live formula in Excel (see SpreadsheetText).
        return [
            $row->id,
            SpreadsheetText::protect($row->name),
            SpreadsheetText::protect($row->category?->name),
            SpreadsheetText::protect($row->description),
            $row->price,
            $row->stock,
            $row->low_stock_at,
            $row->enabled ? 'Enabled' : 'Disabled',
            LocalTime::of($row->created_at)?->format('Y-m-d H:i'),
        ];
    }
}
