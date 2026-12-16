<?php

namespace App\Exports\PersonalData;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Everything BandarOS holds about one person, one sheet per kind of data.
 * What goes in is decided by App\Services\PersonalData.
 */
class PersonalDataExport implements Export, WithMultipleSheets
{
    /**
     * @param  array<int, PersonalDataSheet>  $sheets
     */
    public function __construct(private array $sheets) {}

    /**
     * @return array<int, PersonalDataSheet>
     */
    public function sheets(): array
    {
        return $this->sheets;
    }
}
