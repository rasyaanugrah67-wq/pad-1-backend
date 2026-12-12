<?php

namespace App\Console\Commands;

use App\Services\LombaRegistrationDeadlineService;
use Illuminate\Console\Command;

class CloseExpiredLombaRegistrationsCommand extends Command
{
    protected $signature = 'lomba:close-expired-registrations';

    protected $description = 'Menutup otomatis pendaftaran lomba yang melewati deadline jadwal paling awal dan meratakan tim beregu.';

    public function handle(LombaRegistrationDeadlineService $service): int
    {
        $summary = $service->closeAllExpired();

        $this->info(sprintf(
            'Checked: %d | Closed: %d | Equalized: %d',
            $summary['checked'],
            $summary['closed'],
            $summary['equalized']
        ));

        return self::SUCCESS;
    }
}
