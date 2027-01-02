<?php

namespace App\Domain\Deliveries;

/** Raw form values; DeliveryService validates them. Courier fields are ignored for other methods. */
final readonly class DeliveryData
{
    public function __construct(
        public string $method = 'own',
        public ?string $courierName = null,
        public ?string $trackingNo = null,
        public string $courierFee = '0',
        public ?string $note = null,
    ) {}
}
