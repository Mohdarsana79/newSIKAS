<?php

namespace App\Exports;

use App\Exports\Pbd\PbdArkasSheet;
use App\Exports\Pbd\PbdRaporSummarySheet;
use App\Exports\Pbd\PbdRkjpSheet;
use App\Models\PbdPlan;
use App\Models\SekolahProfile;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class PbdWorkbookExport implements WithMultipleSheets
{
    public function __construct(
        protected PbdPlan $plan,
        protected ?SekolahProfile $sekolah = null,
        protected string $uraianMode = 'arkas',
    ) {}

    public function sheets(): array
    {
        return [
            new PbdRaporSummarySheet($this->plan),
            new PbdRkjpSheet($this->plan, $this->sekolah),
            new PbdArkasSheet($this->plan, $this->sekolah, $this->uraianMode),
        ];
    }
}
