<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\SyncLog;
use App\Notifications\ProductSyncFinished;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_dispatches_batch_and_updates_log(): void
    {
        Storage::fake('public');
        Notification::fake();

        Http::fake([
            'fakestoreapi.com/products' => Http::response([
                [
                    'id' => 1,
                    'title' => 'Fjallraven Backpack',
                    'price' => 109.95,
                    'description' => 'A perfect pack',
                    'category' => "men's clothing",
                    'image' => 'https://img.example/a.jpg',
                    'rating' => ['rate' => 3.9, 'count' => 120],
                ],
                [
                    'id' => 2,
                    'title' => 'Skip me - no image',
                    'price' => 10,
                    'description' => 'bad',
                    'category' => 'misc',
                    'image' => '',
                ],
            ], 200),
            'img.example/*' => Http::response('img-bytes', 200),
        ]);

        $this->artisan('products:sync --wait')->assertExitCode(0);

        $log = SyncLog::latest()->first();
        $this->assertNotNull($log);
        $this->assertEquals(2, $log->fetched);
        $this->assertEquals('succeeded', $log->status);
        $this->assertTrue(in_array($log->created + $log->updated + $log->failed + $log->skipped, [1, 2]));

        Notification::assertSentOnDemand(
            ProductSyncFinished::class,
            function ($notification, $channels, $notifiable) {
                return $notifiable instanceof AnonymousNotifiable
                    && ($notifiable->routes['mail'] ?? null) === config('productsync.admin_email');
            }
        );
    }

    public function test_idempotent_upsert(): void
    {
        Storage::fake('public');

        Http::fake([
            'fakestoreapi.com/products' => Http::response([
                ['id' => 9, 'title' => 'P', 'price' => 1, 'description' => 'd', 'category' => 'c', 'image' => 'https://i.example/p.jpg'],
            ], 200),
            'i.example/*' => Http::response('img', 200),
        ]);

        $this->artisan('products:sync --wait')->assertExitCode(0);
        $this->artisan('products:sync --wait')->assertExitCode(0);

        $this->assertDatabaseCount('products', 1);
        $this->assertDatabaseHas('products', ['external_id' => '9', 'title' => 'P']);
    }

    public function test_skips_products_with_missing_fields(): void
    {
        Storage::fake('public');

        Http::fake([
            'fakestoreapi.com/products' => Http::response([
                ['id' => 1, 'title' => 'Good', 'price' => 5, 'category' => 'c', 'image' => 'https://img.example/g.jpg'],
                ['title' => 'No ID', 'price' => 1, 'category' => 'c', 'image' => 'https://img.example/1.jpg'],      // missing id
                ['id' => 3, 'price' => 1, 'category' => 'c', 'image' => 'https://img.example/2.jpg'],               // missing title
                ['id' => 4, 'title' => 'Bad price', 'price' => 'xx', 'category' => 'c', 'image' => 'https://img.example/3.jpg'], // non-numeric price
            ], 200),
            'img.example/*' => Http::response('img', 200),
        ]);

        $this->artisan('products:sync --wait')->assertExitCode(0);

        $this->assertDatabaseCount('products', 1);
        $this->assertDatabaseHas('products', ['external_id' => '1', 'title' => 'Good']);

        $log = SyncLog::latest()->first();
        $this->assertNotNull($log);
        $this->assertEquals(4, $log->fetched);
        $this->assertGreaterThanOrEqual(3, $log->skipped);
    }

    public function test_deduplicates_duplicate_external_ids_in_payload(): void
    {
        Storage::fake('public');

        Http::fake([
            'fakestoreapi.com/products' => Http::response([
                ['id' => 10, 'title' => 'First', 'price' => 11, 'category' => 'A', 'image' => 'https://img.example/a.jpg'],
                ['id' => 10, 'title' => 'Second', 'price' => 12, 'category' => 'B', 'image' => 'https://img.example/b.jpg'], // duplicate external_id
            ], 200),
            'img.example/*' => Http::response('img', 200),
        ]);

        $this->artisan('products:sync --wait')->assertExitCode(0);

        $this->assertDatabaseCount('products', 1);
        $this->assertDatabaseHas('products', ['external_id' => '10']);

        $log = SyncLog::latest()->first();
        $this->assertNotNull($log);
        $this->assertEquals(2, $log->fetched);
        $this->assertTrue(in_array($log->created + $log->updated, [1, 2]));
    }

    public function test_configurable_api_url_via_option_overrides_config(): void
    {
        Storage::fake('public');

        Http::fake([
            'fakestoreapi.com/products' => Http::response([
                ['id' => 100, 'title' => 'Default', 'price' => 1, 'category' => 'c', 'image' => 'https://img.example/d.jpg'],
            ], 200),
            'alt.example.com/products' => Http::response([
                ['id' => 200, 'title' => 'Override', 'price' => 2, 'category' => 'x', 'image' => 'https://img.example/o.jpg'],
            ], 200),
            'img.example/*' => Http::response('img', 200),
        ]);

        $this->artisan('products:sync --url=https://alt.example.com/products --wait')
            ->assertExitCode(0);

        $this->assertDatabaseHas('products', ['external_id' => '200', 'title' => 'Override']);
        $this->assertDatabaseMissing('products', ['external_id' => '100', 'title' => 'Default']);
    }

    public function test_downloads_image_and_creates_category_pivot(): void
    {
        Storage::fake('public');

        Http::fake([
            'fakestoreapi.com/products' => Http::response([
                ['id' => 5, 'title' => 'With Image', 'price' => 9.9, 'description' => 'd', 'category' => 'Shoes', 'image' => 'https://img.example/shoe.png'],
            ], 200),
            'img.example/*' => Http::response('PNG-BYTES', 200, ['Content-Type' => 'image/png']),
        ]);

        $this->artisan('products:sync --wait')->assertExitCode(0);

        $product = Product::where('external_id', '5')->firstOrFail();

        $this->assertNotNull($product->image_path);
        Storage::disk('public')->assertExists($product->image_path);
        $this->assertGreaterThan(0, $product->categories()->count());
    }

    public function test_allows_zero_price_and_rejects_negative(): void
    {
        Storage::fake('public');
        Http::fake([
            'fakestoreapi.com/products' => Http::response([
                ['id' => 1, 'title' => 'Freebie', 'price' => 0, 'category' => 'c', 'image' => 'https://img.example/0.jpg'],
                ['id' => 2, 'title' => 'Negative', 'price' => -1, 'category' => 'c', 'image' => 'https://img.example/n.jpg'],
            ], 200),
            'img.example/*' => Http::response('img', 200),
        ]);

        $this->artisan('products:sync --wait')->assertExitCode(0);

        $this->assertDatabaseHas('products', ['external_id' => '1', 'title' => 'Freebie']);
        $this->assertDatabaseMissing('products', ['external_id' => '2']);
    }

    public function test_api_failure_returns_failure_and_no_log_created(): void
    {
        Notification::fake();
        Http::fake(['fakestoreapi.com/products' => Http::response('boom', 500)]);

        $this->artisan('products:sync --wait')->assertExitCode(1);

        $this->assertDatabaseCount('sync_logs', 0);
        Notification::assertNothingSent();
    }

    public function test_image_download_failure_is_non_fatal(): void
    {
        Storage::fake('public');
        Http::fake([
            'fakestoreapi.com/products' => Http::response([
                ['id' => 7, 'title' => 'PicFail', 'price' => 12, 'category' => 'X', 'image' => 'https://img.example/miss.jpg'],
            ], 200),
            'img.example/*' => Http::response('not found', 404),
        ]);

        $this->artisan('products:sync --wait')->assertExitCode(0);

        $this->assertDatabaseHas('products', ['external_id' => '7', 'title' => 'PicFail']);
        $product = Product::where('external_id', '7')->first();
        $this->assertNull($product->image_path);
    }

    public function test_category_pivot_is_idempotent(): void
    {
        Storage::fake('public');
        Http::fake([
            'fakestoreapi.com/products' => Http::sequence()
                ->push([['id' => 8, 'title' => 'Shoer', 'price' => 10, 'category' => 'Shoes', 'image' => 'https://img.example/s.png']], 200)
                ->push([['id' => 8, 'title' => 'Shoer', 'price' => 11, 'category' => 'Shoes', 'image' => 'https://img.example/s.png']], 200),
            'img.example/*' => Http::response('img', 200),
        ]);

        $this->artisan('products:sync --wait');
        $this->artisan('products:sync --wait');

        $p = Product::where('external_id', '8')->firstOrFail();
        $this->assertEquals(1, $p->categories()->count()); // no duplicate pivot
    }

    public function test_existing_product_with_same_external_id_is_updated_not_duplicated(): void
    {
        Storage::fake('public');

        Product::create([
            'external_id' => '42', 'title' => 'Old', 'price' => 1.00
        ]);

        Http::fake([
            'fakestoreapi.com/products' => Http::response([
                ['id' => 42, 'title' => 'New', 'price' => 2.00, 'category' => 'c', 'image' => 'https://img.example/x.jpg'],
            ], 200),
            'img.example/*' => Http::response('img', 200),
        ]);

        $this->artisan('products:sync --wait')->assertExitCode(0);

        $this->assertDatabaseCount('products', 1);
        $this->assertDatabaseHas('products', ['external_id' => '42', 'title' => 'New', 'price' => 2.00]);
    }

}
