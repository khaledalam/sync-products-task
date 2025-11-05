<?php

namespace App\Jobs;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductJobLog;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProcessProduct implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, Batchable;

    // New normalized prop (always filled)
    public array $p = [];

    // Legacy alias so any stale references won't explode
    public array $payload = [];

    public int $sync_log_id;

    public $tries = 3;
    public $backoff = [5, 15, 45];

    public function __construct(array $input, int $syncLogId)
    {
        // Accept either raw provider row or normalized row
        $this->p = $this->normalize($input);
        $this->payload = $this->p; // keep alias populated
        $this->sync_log_id = $syncLogId;
        $this->onQueue(config('productsync.queues.products'));
    }

    private function normalize(array $in): array
    {
        // If already normalized (from ProductSyncService)
        if (isset($in['external_id']) || isset($in['name'])) {
            return [
                'external_id' => (string)($in['external_id'] ?? ''),
                'title' => (string)($in['name'] ?? ''), // map name -> title to match DB
                'price' => isset($in['price']) ? (float)$in['price'] : null,
                'category' => (string)($in['category'] ?? ''),
                'image' => (string)($in['image'] ?? ''),
                'description' => (string)($in['description'] ?? ''),
                'rating_rate' => $in['rating_rate'] ?? null,
                'rating_count' => $in['rating_count'] ?? null,
            ];
        }

        // Else assume raw Fakestore row (id/title/price/category/image/rating)
        return [
            'external_id' => (string)($in['id'] ?? ''),
            'title' => (string)($in['title'] ?? ''),
            'price' => isset($in['price']) ? (float)$in['price'] : null,
            'category' => (string)($in['category'] ?? ''),
            'image' => (string)($in['image'] ?? ''),
            'description' => (string)($in['description'] ?? ''),
            'rating_rate' => data_get($in, 'rating.rate'),
            'rating_count' => data_get($in, 'rating.count'),
        ];
    }

    public function handle(): void
    {
        // minimal guard
        if (
            empty($this->p['external_id']) ||
            empty($this->p['title']) ||
            !is_numeric($this->p['price'])
        ) {
            $this->log('skipped', 'invalid_payload', $this->p['external_id'] ?? null);
            return;
        }

        $external_id = (string)$this->p['external_id'];

        try {
            DB::transaction(function () use ($external_id) {
                $data = [
                    // NOTE: your table uses 'title' (not 'name')
                    'title' => $this->p['title'],
                    'description' => $this->p['description'] ?? null,
                    'price' => (float)$this->p['price'],
                    'image_url' => $this->p['image'] ?? null,
                    'rating_rate' => $this->p['rating_rate'] ?? null,
                    'rating_count' => $this->p['rating_count'] ?? null,
                ];

                $product = Product::updateOrCreate(['external_id' => $external_id], $data);
                $status = $product->wasRecentlyCreated ? 'created' : 'updated';

                $categoryName = trim((string)($this->p['category'] ?? ''));
                if ($categoryName !== '') {
                    $category = Category::firstOrCreate(['name' => $categoryName]);
                    $product->categories()->syncWithoutDetaching([$category->id]);
                }

                // Download image if provided
                if (!empty($this->p['image'])) {
                    $this->downloadImage($product, $this->p['image']);
                }

                // image download is optional in your current snippet; add back if you want
                $this->log($status, null, $external_id);
            }, 3);
        } catch (\Throwable $e) {
            $this->log('failed', substr($e->getMessage(), 0, 255), $external_id ?? null);
            throw $e;
        }
    }

    protected function log(string $status, ?string $reason = null, ?string $external_id = null): void
    {
        ProductJobLog::updateOrCreate(
            ['sync_log_id' => $this->sync_log_id, 'external_id' => $external_id ?? ($this->p['external_id'] ?? '0')],
            ['status' => $status, 'reason' => $reason]
        );
    }

    private function downloadImage(Product $product, string $url): void
    {
        try {
            $resp = Http::timeout(15)->retry(2, 200)->get($url);
            if (!$resp->ok()) {
                return;
            }

            $ctype = strtolower((string)$resp->header('Content-Type'));
            $ext = match (true) {
                str_contains($ctype, 'png') => 'png',
                str_contains($ctype, 'webp') => 'webp',
                str_contains($ctype, 'gif') => 'gif',
                default => pathinfo(parse_url($url, PHP_URL_PATH) ?? '', PATHINFO_EXTENSION) ?: 'jpg',
            };

            $filename = 'products/' . Str::padLeft((string)$product->external_id, 6, '0') . '.' . $ext;
            Storage::disk('public')->put($filename, $resp->body());

            $product->update(['image_path' => $filename]);
        } catch (\Throwable $e) {
        }
    }
}
