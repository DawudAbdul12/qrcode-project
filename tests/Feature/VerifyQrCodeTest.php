<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Company;
use App\Models\Product;
use App\Models\QrCode;
use App\Models\ScanLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class VerifyQrCodeTest extends TestCase
{
    use RefreshDatabase;

    public function test_genuine_qr_code_stays_genuine_after_many_scans(): void
    {
        $company = Company::query()->create([
            'name' => 'Test Company',
            'slug' => 'test-company',
            'status' => 'active',
        ]);

        $product = Product::query()->create([
            'company_id' => $company->id,
            'name' => 'Test Product',
            'slug' => 'test-product',
            'status' => 'active',
        ]);

        $batch = Batch::query()->create([
            'product_id' => $product->id,
            'batch_number' => 'BATCH-001',
            'expiry_date' => now()->addYear()->toDateString(),
            'qa_status' => 'approved',
            'status' => 'distributed',
        ]);

        $qrCode = QrCode::query()->create([
            'batch_id' => $batch->id,
            'token' => 'valid-token',
            'verification_url' => url('/verify/valid-token'),
            'status' => 'active',
            'generated_at' => now(),
            'activated_at' => now(),
            'expires_at' => now()->addYear(),
        ]);

        for ($scan = 1; $scan <= 10; $scan++) {
            ScanLog::query()->create([
                'qr_code_id' => $qrCode->id,
                'token_scanned' => $qrCode->token,
                'status_result' => 'genuine',
                'scanned_at' => now()->subMinutes(20 - $scan),
            ]);
        }

        $response = $this->get('/verify/valid-token');

        $response->assertOk()
            ->assertSee('Verified Genuine')
            ->assertDontSee('Review Needed')
            ->assertSee('navigator.geolocation', false)
            ->assertSee('verify\\/scans\\/', false);

        $this->assertDatabaseHas('scan_logs', [
            'qr_code_id' => $qrCode->id,
            'token_scanned' => 'valid-token',
            'status_result' => 'genuine',
        ]);
    }

    public function test_signed_location_request_updates_the_exact_scan(): void
    {
        RateLimiter::clear('scan-reverse-geocoding');
        Http::fake([
            '*' => Http::response([
                'display_name' => 'Osu, Accra Metropolitan District, Greater Accra Region, Ghana',
                'address' => [
                    'suburb' => 'Osu',
                    'city' => 'Accra',
                    'county' => 'Accra Metropolitan District',
                    'state' => 'Greater Accra Region',
                    'country' => 'Ghana',
                ],
            ]),
        ]);

        $scanLog = ScanLog::query()->create([
            'token_scanned' => 'location-token',
            'status_result' => 'genuine',
            'scanned_at' => now(),
            'metadata' => ['geo_source' => 'unavailable'],
        ]);

        $url = URL::temporarySignedRoute(
            'verify.location',
            now()->addMinutes(15),
            ['scanLog' => $scanLog],
        );

        $this->postJson($url, [
            'status' => 'granted',
            'latitude' => 5.603717,
            'longitude' => -0.186964,
            'accuracy' => 12.4,
        ])->assertOk()->assertJson(['captured' => true]);

        $scanLog->refresh();

        $this->assertSame('5.6037170', $scanLog->latitude);
        $this->assertSame('-0.1869640', $scanLog->longitude);
        $this->assertSame('12.40', $scanLog->location_accuracy);
        $this->assertSame('granted', $scanLog->location_status);
        $this->assertSame('browser_geolocation', $scanLog->metadata['geo_source']);
        $this->assertSame('nominatim_openstreetmap', $scanLog->metadata['address_source']);
        $this->assertSame('Ghana', $scanLog->country);
        $this->assertSame('Greater Accra Region', $scanLog->region);
        $this->assertSame('Accra Metropolitan District', $scanLog->district);
        $this->assertSame('Accra', $scanLog->city);
        $this->assertSame('Osu, Accra Metropolitan District, Greater Accra Region, Ghana', $scanLog->formatted_address);
        $this->assertNotNull($scanLog->location_captured_at);

        Http::assertSent(fn ($request): bool => $request['lat'] === 5.603717
            && $request['lon'] === -0.186964
            && $request['addressdetails'] === 1);
    }

    public function test_location_request_requires_a_valid_signature(): void
    {
        $scanLog = ScanLog::query()->create([
            'token_scanned' => 'unsigned-location-token',
            'status_result' => 'genuine',
            'scanned_at' => now(),
        ]);

        $this->postJson(route('verify.location', $scanLog), [
            'status' => 'granted',
            'latitude' => 5.603717,
            'longitude' => -0.186964,
        ])->assertForbidden();

        $this->assertNull($scanLog->fresh()->latitude);
    }

    public function test_location_permission_denial_is_recorded_without_coordinates(): void
    {
        $scanLog = ScanLog::query()->create([
            'token_scanned' => 'denied-location-token',
            'status_result' => 'genuine',
            'scanned_at' => now(),
            'country' => 'GH',
            'metadata' => ['geo_source' => 'edge_headers'],
        ]);

        $url = URL::temporarySignedRoute(
            'verify.location',
            now()->addMinutes(15),
            ['scanLog' => $scanLog],
        );

        $this->postJson($url, [
            'status' => 'denied',
            'error_code' => 1,
            'error_message' => 'User denied Geolocation',
        ])
            ->assertOk()
            ->assertJson(['captured' => false]);

        $scanLog->refresh();

        $this->assertSame('denied', $scanLog->location_status);
        $this->assertNull($scanLog->latitude);
        $this->assertSame('edge_headers', $scanLog->metadata['geo_source']);
        $this->assertSame('denied', $scanLog->metadata['browser_location_status']);
        $this->assertSame(1, $scanLog->metadata['browser_location_error_code']);
        $this->assertSame('User denied Geolocation', $scanLog->metadata['browser_location_error']);
    }
}
