<?php

namespace App\Console\Commands;

use App\Support\LicensedNpsnRegistry;
use Illuminate\Console\Command;

class VerifyNpsnCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'sikas:verify-npsn
                            {npsn : Kode NPSN sekolah yang akan diverifikasi}
                            {--json : Keluarkan hasil verifikasi dalam format JSON}';

    /**
     * The console command description.
     */
    protected $description = 'Memverifikasi apakah kode NPSN terdaftar pada lisensi resmi newSIKAS';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $npsn = trim((string) $this->argument('npsn'));
        $valid = LicensedNpsnRegistry::isValid($npsn);

        if ($this->option('json')) {
            $this->line((string) json_encode([
                'valid' => $valid,
                'npsn' => $npsn,
            ]));

            return $valid ? Command::SUCCESS : Command::FAILURE;
        }

        if ($valid) {
            $this->info("NPSN {$npsn} valid dan terdaftar pada lisensi resmi.");

            return Command::SUCCESS;
        }

        $this->error("NPSN {$npsn} tidak valid atau belum terdaftar pada lisensi resmi.");

        return Command::FAILURE;
    }
}
