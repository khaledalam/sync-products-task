<?php

namespace App\Console\Commands;

use App\Jobs\ProcessProduct;
use App\Models\ProductJobLog;
use App\Models\SyncLog;
use App\Notifications\ProductSyncFinished;
use App\Services\ProductSync\ProductSyncService;
use Illuminate\Bus\Batch;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;

class SyncProductsCommand extends Command
{
    protected $signature = 'products:sync
        {--source=fakestore : Source key for logging}
        {--url= : Override API URL}
        {--chunk= : Batch chunk size}
        {--wait : Block and show progress until batch completes}';

    protected $description = 'Sync products from a public API using queued batch jobs';

    public function handle(ProductSyncService $svc): int
    {
        if (!config('productsync.enabled')) {
            $this->warn('productsync disabled via config');
            return self::SUCCESS;
        }

        $url = $this->option('url') ?? config('productsync.url');
        $source = (string)($this->option('source') ?? parse_url((string)$url, PHP_URL_HOST) ?? 'unknown');
        $chunkSize = (int)($this->option('chunk') ?? config('productsync.chunk', 25));
        $chunkSize = max(1, $chunkSize);
        $timeout = (int)config('productsync.timeout', 25);

        $this->info("Fetching products from {$url}");

        try {
            $items = $svc->Fetch($url, $timeout);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }

        [$valid, $preSkipped] = $svc->FilterAndValidate($items);

        // keep this exact line format as requested
        $this->line('Total fetched: ' . count($items) . ', valid: ' . count($valid) . ', pre-skipped: ' . $preSkipped);

        $log = SyncLog::create([
            'source' => $source,
            'fetched' => count($items),
            'skipped' => $preSkipped,
            'status' => 'processing',
        ]);

        // Prepare jobs
        $jobs = array_map(fn($p) => new ProcessProduct($p, $log->id), $valid);
        $chunks = array_chunk($jobs, $chunkSize);

        $this->info('Dispatching ' . count($jobs) . " jobs in " . count($chunks) . " chunk(s) of {$chunkSize}");

        $progress = $this->output->createProgressBar(count($jobs));
        $progress->start();

        $batch = Bus::batch([])
            ->then(function (Batch $batch) use ($log) {
                // Aggregate per-job results for this run
                $counts = ProductJobLog::where('sync_log_id', $log->id)
                    ->selectRaw('status, COUNT(*) as c')
                    ->groupBy('status')
                    ->pluck('c', 'status');

                $log->created = (int)($counts['created'] ?? 0);
                $log->updated = (int)($counts['updated'] ?? 0);
                $log->failed = (int)($counts['failed'] ?? 0);
                $log->skipped = (int)$log->skipped + (int)($counts['skipped'] ?? 0);
                $log->status = 'succeeded';
                $log->save();
            })
            ->catch(function (Batch $batch, \Throwable $e) use ($log) {
                $log->status = 'failed';
                $log->notes = substr($e->getMessage(), 0, 500);
                $log->save();
            })
            ->finally(function (Batch $batch) use ($log) {
                Notification::route('mail', config('productsync.admin_email'))
                    ->notify(new ProductSyncFinished($log));
            })
            ->name('Product Sync: ' . $source)
            ->dispatch();

        foreach ($chunks as $chunk) {
            $batch->add($chunk);
        }

        $log->update(['batch_id' => $batch->id]);

        if ($this->option('wait')) {
            $seen = 0;

            while (true) {
                $current = Bus::findBatch($batch->id);
                if (!$current) {
                    break;
                }

                $done = $current->processedJobs();
                $delta = max(0, $done - $seen);

                if ($delta > 0) {
                    $progress->advance($delta);
                    $seen = $done;
                }

                if ($current->finished()) {
                    break;
                }

                usleep(250000); // 250ms
            }

            $progress->finish();
            $this->newLine();

            $log->refresh();
            $this->table(
                ['Fetched', 'Created', 'Updated', 'Skipped', 'Failed', 'Status'],
                [[
                    $log->fetched,
                    $log->created,
                    $log->updated,
                    $log->skipped,
                    $log->failed,
                    $log->status,
                ]]
            );
        } else {
            $this->warn('Batch dispatched. Start workers or Horizon. Use --wait to show progress.');
        }

        return self::SUCCESS;
    }
}
