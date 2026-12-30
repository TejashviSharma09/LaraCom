<?php

namespace App\Console\Commands;

use App\Services\Database\Phase2SchemaAudit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

final class Phase2SchemaAuditCommand extends Command
{
    protected $signature = 'laracom:phase2-audit {--confirm-snapshot : Confirm database is a private, quiescent disposable snapshot}';

    protected $description = 'Inspect Phase 1 database integrity and preview legacy SKU mapping without writing rows';

    public function handle(Phase2SchemaAudit $audit): int
    {
        if (! app()->environment(['local', 'testing']) || ! $this->option('confirm-snapshot')) {
            $this->error('Run only in local/testing against a private disposable snapshot with --confirm-snapshot.');

            return self::FAILURE;
        }

        try {
            $report = $audit->inspect(DB::connection());
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        } catch (Throwable $exception) {
            // Avoid exposing SQL bindings, hostnames or customer records in console output.
            $this->error('Audit failed. Check snapshot connectivity, engine, migration status and schema.');

            return self::FAILURE;
        }

        return $report['ready_for_manual_backfill_review'] ? self::SUCCESS : self::FAILURE;
    }
}
