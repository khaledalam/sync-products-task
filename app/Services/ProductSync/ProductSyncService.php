<?php

namespace App\Services\ProductSync;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ProductSyncService
{
    /**
     * Fetch raw items from API. URL can be overridden.
     */
    public function Fetch(string $url = null, int $timeout = null): array
    {
        $url     = $url ?? config('productsync.url');
        $timeout = $timeout ?? (int) config('productsync.timeout', 25);

        $resp = Http::timeout($timeout)->retry(2, 300)->acceptJson()->get($url);
        if (!$resp->ok()) {
            throw new \RuntimeException("API request failed with status {$resp->status()}");
        }
        $items = $resp->json();
        if (!is_array($items)) {
            throw new \RuntimeException('Invalid response payload');
        }
        return $items;
    }

    /**
     * Normalize provider payload to your internal shape.
     * Example maps Fakestore fields to your fields.
     */
    public function Normalize(array $raw): array
    {
        return [
            'external_id' => (string) Arr::get($raw, 'id'),
            'name'        => (string) Arr::get($raw, 'title', ''),
            'price'       => Arr::get($raw, 'price'),
            'category'    => (string) Arr::get($raw, 'category', ''),
            'image'       => (string) Arr::get($raw, 'image', ''),
            'description' => (string) Arr::get($raw, 'description', ''),
        ];
    }

    /**
     * Dedupe and validate. Returns [validRows, skippedCount].
     */
    public function FilterAndValidate(array $items): array
    {
        $seen = [];
        $valid = [];
        $skipped = 0;

        foreach ($items as $raw) {
            if (!is_array($raw)) { $skipped++; continue; }

            $p = $this->Normalize($raw);

            // drop obvious empties before calling the validator
            if ($p['external_id'] === '' || $p['name'] === '' || !is_numeric($p['price'])) {
                $skipped++;
                continue;
            }

            if (isset($seen[$p['external_id']])) {
                $skipped++;
                continue;
            }

            [$ok, $data] = ProductValidator::Validate($p);
            if (!$ok) {
                $skipped++;
                Log::info('productsync: validation skipped', [
                    'external_id' => $p['external_id'] ?: null,
                    'errors' => $data,
                ]);
                continue;
            }

            $data['price'] = (float) $data['price'];

            $seen[$p['external_id']] = true;
            $valid[] = $data;
        }

        return [$valid, $skipped];
    }
}
