<?php

namespace App\Exports\PersonalData;

use App\Support\SpreadsheetText;
use Generator;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;

/**
 * One sheet of the personal data download. Text that a spreadsheet would
 * run as a formula is made harmless here, for every sheet.
 */
class PersonalDataSheet implements FromGenerator, ShouldAutoSize, WithHeadings, WithStrictNullComparison, WithTitle
{
    /**
     * @param  array<int, string>  $headings
     * @param  iterable<int, array<int, mixed>>  $rows
     */
    public function __construct(private string $title, private array $headings, private iterable $rows) {}

    public function title(): string
    {
        return $this->title;
    }

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return $this->headings;
    }

    /**
     * @return Generator<int, array<int, mixed>>
     */
    public function generator(): Generator
    {
        foreach ($this->rows as $row) {
            yield array_map(fn (mixed $value) => is_string($value) ? SpreadsheetText::protect($value) : $value, $row);
        }
    }
}
