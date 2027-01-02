<?php

namespace App\Domain\Deliveries;

/** Raw form values; TripService validates them. Either a driver user or a typed driver name. */
final readonly class TripData
{
    public function __construct(
        public string $date,
        public ?int $driverUserId = null,
        public ?string $driverName = null,
        public ?string $vehicleName = null,
        public ?string $vehicleNo = null,
        public ?string $note = null,
    ) {}
}
