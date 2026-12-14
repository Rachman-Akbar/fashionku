<?php

declare(strict_types=1);

namespace App\Domains\Shared\Excel\Application\Templates;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class TemplateExampleExport implements Export, WithMultipleSheets
{
    public function __construct(private BaseTemplateExport $template) {}

    public function sheets(): array
    {
        return [new ExampleSheet($this->template)];
    }
}
