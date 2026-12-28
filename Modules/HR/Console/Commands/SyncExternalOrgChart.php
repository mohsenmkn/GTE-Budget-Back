<?php

namespace Modules\HR\Console\Commands;

use Illuminate\Console\Command;
use Modules\HR\App\Services\ExternalOrgChartSyncService;
use Throwable;

class SyncExternalOrgChart extends Command
{
    protected $signature = 'hr:sync-external-org-chart';
    protected $description = 'Synchronize units, positions, and reporting lines from the external HR org chart';

    public function handle(ExternalOrgChartSyncService $service): int
    {
        try {
            $result = $service->sync();
            $this->table(['Metric', 'Count'], [
                ['Units in tree', $result['units_received']],
                ['Positions in tree', $result['positions_received']],
                ['Employees in tree', $result['employees_received']],
                ['Matched local users', $result['employees_matched']],
                ['Unmatched employees', $result['employees_unmatched']],
                ['Unit count difference (stats - tree)', $result['count_differences']['units'] ?? 'n/a'],
                ['Employee count difference (stats - tree)', $result['count_differences']['employees'] ?? 'n/a'],
            ]);
            $this->info('External org-chart sync completed.');
            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error('External org-chart sync failed: ' . $exception->getMessage());
            return self::FAILURE;
        }
    }
}
