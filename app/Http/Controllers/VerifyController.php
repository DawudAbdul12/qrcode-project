<?php

namespace App\Http\Controllers;

use App\Models\QrCode;
use App\Models\ScanLog;
use App\Services\ScanLogger;
use App\Services\ScanReverseGeocoder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

class VerifyController extends Controller
{
    public function show(Request $request, string $token, ScanLogger $scanLogger): View
    {
        $qrCode = QrCode::query()
            ->with(['batch.product.company.profile', 'batch.product.suitabilityItems'])
            ->where('token', $token)
            ->orWhere('custom_path', $token)
            ->first();

        $status = $this->resolveStatus($qrCode);
        $trackedToken = $qrCode?->token ?? $token;
        $existingScans = $scanLogger->scanCount($trackedToken, $qrCode);
        $shouldLogScan = $request->isMethod('GET');
        $scanCount = $existingScans + ($shouldLogScan ? 1 : 0);

        $scanLog = $shouldLogScan
            ? $scanLogger->log($request, $trackedToken, $qrCode, $status)
            : null;

        return view('verify.show', [
            'token' => $trackedToken,
            'qrCode' => $qrCode,
            'batch' => $qrCode?->batch,
            'product' => $qrCode?->batch?->product,
            'company' => $qrCode?->batch?->product?->company,
            'profile' => $qrCode?->batch?->product?->company?->profile,
            'status' => $status,
            'scanCount' => $scanCount,
            'scanLocationUrl' => $scanLog
                ? URL::temporarySignedRoute('verify.location', now()->addMinutes(15), ['scanLog' => $scanLog])
                : null,
        ]);
    }

    public function location(Request $request, ScanLog $scanLog, ScanReverseGeocoder $reverseGeocoder): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'string', 'in:granted,denied,unavailable,timeout,error'],
            'latitude' => ['nullable', 'required_if:status,granted', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'required_if:status,granted', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'error_code' => ['nullable', 'integer', 'between:0,3'],
            'error_message' => ['nullable', 'string', 'max:255'],
        ]);

        $granted = $data['status'] === 'granted';
        $metadata = $scanLog->metadata ?? [];
        $metadata['browser_location_status'] = $data['status'];
        $metadata['browser_location_error_code'] = $data['error_code'] ?? null;
        $metadata['browser_location_error'] = $data['error_message'] ?? null;
        $metadata['browser_location_attempted_at'] = now()->toIso8601String();

        if ($granted) {
            $metadata['geo_source'] = 'browser_geolocation';
        }

        $resolvedAddress = $granted
            ? $reverseGeocoder->resolve((float) $data['latitude'], (float) $data['longitude'])
            : null;

        if ($resolvedAddress) {
            $metadata['address_source'] = $resolvedAddress['source'];
        }

        $scanLog->update([
            'latitude' => $granted ? $data['latitude'] : null,
            'longitude' => $granted ? $data['longitude'] : null,
            'location_accuracy' => $granted ? ($data['accuracy'] ?? null) : null,
            'location_status' => $data['status'],
            'location_captured_at' => $granted ? now() : null,
            'country' => $resolvedAddress['country'] ?? $scanLog->country,
            'region' => $resolvedAddress['region'] ?? null,
            'district' => $resolvedAddress['district'] ?? null,
            'city' => $resolvedAddress['city'] ?? $scanLog->city,
            'formatted_address' => $resolvedAddress['formatted_address'] ?? null,
            'metadata' => $metadata,
        ]);

        return response()->json(['captured' => $granted]);
    }

    private function resolveStatus(?QrCode $qrCode): string
    {
        if (! $qrCode) {
            return 'invalid';
        }

        if ($qrCode->isRevoked()) {
            return 'revoked';
        }

        if ($qrCode->isExpired()) {
            return 'expired';
        }

        $batch = $qrCode->batch;
        $product = $batch?->product;

        if ($batch?->status === 'recalled' || $product?->status === 'recalled') {
            return 'recalled';
        }

        if ($batch?->expiry_date && $batch->expiry_date->isPast()) {
            return 'expired';
        }

        if ($qrCode->status !== 'active' || $batch?->qa_status !== 'approved') {
            return 'suspicious';
        }

        return 'genuine';
    }
}
