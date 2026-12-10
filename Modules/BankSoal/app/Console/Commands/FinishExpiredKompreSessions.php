<?php

namespace Modules\BankSoal\Console\Commands;

use Illuminate\Console\Command;
use Modules\BankSoal\Services\CbtSessionService;

class FinishExpiredKompreSessions extends Command
{
    protected $signature = 'banksoal:finish-expired-sessions';

    protected $description = 'Selesaikan sesi ujian komprehensif yang sudah melewati batas waktu.';

    public function handle(CbtSessionService $service): int
    {
        $count = $service->finishExpiredSessions();
        $this->info("{$count} sesi kedaluwarsa diselesaikan.");

        return Command::SUCCESS;
    }
}
