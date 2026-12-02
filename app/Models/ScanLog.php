<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScanLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'qr_code_id',
        'label_code_id',
        'token_scanned',
        'status_result',
        'scanned_at',
        'ip_address',
        'user_agent',
        'country',
        'city',
        'region',
        'district',
        'formatted_address',
        'latitude',
        'longitude',
        'location_accuracy',
        'location_status',
        'location_captured_at',
        'device_type',
        'browser',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'scanned_at' => 'datetime',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'location_accuracy' => 'decimal:2',
            'location_captured_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function locationLabel(): string
    {
        $place = collect([$this->city, $this->district, $this->region, $this->country])
            ->filter()
            ->unique()
            ->implode(', ');

        if ($this->latitude !== null && $this->longitude !== null) {
            $coordinates = number_format((float) $this->latitude, 5).', '.number_format((float) $this->longitude, 5);

            return $place !== '' ? $place.' · '.$coordinates : $coordinates;
        }

        return $place !== '' ? $place : 'Unknown location';
    }

    public function mapsUrl(): ?string
    {
        if ($this->latitude === null || $this->longitude === null) {
            return null;
        }

        return 'https://www.google.com/maps?q='.rawurlencode($this->latitude.','.$this->longitude);
    }

    public function qrCode(): BelongsTo
    {
        return $this->belongsTo(QrCode::class);
    }

    public function labelCode(): BelongsTo
    {
        return $this->belongsTo(LabelCode::class);
    }
}
