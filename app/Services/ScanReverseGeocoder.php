<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

class ScanReverseGeocoder
{
    /**
     * @return array{country: ?string, region: ?string, district: ?string, city: ?string, formatted_address: ?string, source: string}|null
     */
    public function resolve(float $latitude, float $longitude): ?array
    {
        if (! config('services.reverse_geocoding.enabled')) {
            return null;
        }

        $cacheKey = 'scan-address:'.number_format($latitude, 4, '.', '').':'.number_format($longitude, 4, '.', '');
        $cached = Cache::get($cacheKey);

        if (is_array($cached)) {
            return $cached;
        }

        try {
            $resolved = RateLimiter::attempt(
                'scan-reverse-geocoding',
                1,
                function () use ($latitude, $longitude, $cacheKey): ?array {
                    $response = Http::acceptJson()
                        ->withUserAgent((string) config('services.reverse_geocoding.user_agent'))
                        ->timeout(5)
                        ->get((string) config('services.reverse_geocoding.url'), [
                            'format' => 'jsonv2',
                            'lat' => $latitude,
                            'lon' => $longitude,
                            'addressdetails' => 1,
                            'zoom' => 18,
                            'layer' => 'address',
                        ]);

                    if (! $response->successful() || ! is_array($response->json('address'))) {
                        return null;
                    }

                    $address = $response->json('address');
                    $resolved = [
                        'country' => $this->first($address, ['country']),
                        'region' => $this->first($address, ['state', 'region']),
                        'district' => $this->first($address, ['state_district', 'county', 'municipality', 'city_district', 'district']),
                        'city' => $this->first($address, ['city', 'town', 'village', 'municipality', 'suburb']),
                        'formatted_address' => $response->json('display_name'),
                        'source' => 'nominatim_openstreetmap',
                    ];

                    Cache::put($cacheKey, $resolved, now()->addDays(30));

                    return $resolved;
                },
                1,
            );

            return is_array($resolved) ? $resolved : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $address
     * @param  string[]  $keys
     */
    private function first(array $address, array $keys): ?string
    {
        foreach ($keys as $key) {
            $value = $address[$key] ?? null;

            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }
}
