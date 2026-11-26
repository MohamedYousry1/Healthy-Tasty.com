<?php

namespace App\Modules\Reporting\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;

class SalesExport implements FromArray, WithHeadings
{
    public function __construct(private array $summary) {}

    public function headings(): array
    {
        return ['metric', 'piasters'];
    }

    public function array(): array
    {
        return [
            ['sales_piasters', $this->summary['sales_piasters']],
            ['profit_piasters', $this->summary['profit_piasters']],
            ['shipping_fee_piasters', $this->summary['shipping_fee_piasters']],
        ];
    }
}
