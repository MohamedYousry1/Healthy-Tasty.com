<?php

namespace App\Modules\Catalog\Exports;

use App\Modules\Catalog\Services\ProductSheet;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;

class ProductsExport implements FromArray, WithHeadings
{
    public function __construct(private array $rows) {}

    public function headings(): array
    {
        return ProductSheet::HEADERS;
    }

    public function array(): array
    {
        return $this->rows;
    }
}
