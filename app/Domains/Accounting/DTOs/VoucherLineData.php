<?php

declare(strict_types=1);

namespace App\Domains\Accounting\DTOs;

final readonly class VoucherLineData
{
    public function __construct(
        public int $accountId,
        public string $entryType,
        public int $amountMinor,
        public ?int $costCentreId = null,
        public ?string $currency = null,
        public string $exchangeRate = '1.000000',
        public string $lineNarration = '',
    ) {}
}
