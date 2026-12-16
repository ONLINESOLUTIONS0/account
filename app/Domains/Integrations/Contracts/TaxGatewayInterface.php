<?php

declare(strict_types=1);

namespace App\Domains\Integrations\Contracts;

interface TaxGatewayInterface
{
    /**
     * @param array<string, mixed> $nicPayload
     * @return array{mode:string, irn:string, ack_no:string, signed_qr:string, raw_response:array<string,mixed>}
     */
    public function submitEInvoice(array $nicPayload): array;

    /**
     * @param array<string, mixed> $ewbPayload
     * @return array{mode:string, ewb_no:string, raw_response:array<string,mixed>}
     */
    public function submitEWayBill(array $ewbPayload): array;

    /**
     * @param list<array<string,mixed>> $imsDecisions
     * @return array{mode:string, ack_ref:string, accepted_count:int, raw_response:array<string,mixed>}
     */
    public function submitImsDecisions(string $gstin, string $returnPeriod, array $imsDecisions): array;
}
