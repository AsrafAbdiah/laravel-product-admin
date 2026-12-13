<?php

namespace App\Exports;

use App\Models\Product;
use App\Support\LocalTime;
use App\Support\SpreadsheetText;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

/**
 * Exports products to Excel. FromQuery makes Laravel-Excel read the
 * rows in chunks, so large tables don't get loaded into memory at once.
 *
 * WithStrictNullComparison matters: without it a stock of 0 is treated
 * like null and written as an empty cell.
 */
class ProductsExport extends DefaultValueBinder implements FromQuery, ShouldAutoSize, WithCustomValueBinder, WithHeadings, WithMapping, WithStrictNullComparison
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
     * SKUs (column C) are written as text: a barcode keeps its leading zeros
     * and isn't shown as 9.56E+12.
     */
    public function bindValue(Cell $cell, mixed $value): bool
    {
        if ($cell->getColumn() === 'C' && is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return ['ID', 'Name', 'SKU', 'Category', 'Description', 'Price', 'Stock', 'Low stock at', 'Status', 'Created At'];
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
            $row->sku,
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
