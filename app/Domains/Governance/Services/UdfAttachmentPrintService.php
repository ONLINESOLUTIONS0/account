<?php

declare(strict_types=1);

namespace App\Domains\Governance\Services;

use App\Domains\Accounting\Exceptions\AccountingValidationException;
use App\Domains\Governance\Models\CustomFieldDefinition;
use App\Domains\Governance\Models\CustomFieldValue;
use App\Domains\Governance\Models\DocumentAttachment;
use App\Domains\Governance\Models\PrintTemplate;
use App\Domains\Organization\Models\Company;
use App\Domains\Parties\Models\CommercialDocument;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * No-Code User-Defined Custom Fields (UDFs), Checksummed Document Attachments,
 * and Visual Print Template Designer / Renderer (A4 Invoice, A5 Challan, 80mm Thermal, Payslip).
 */
final class UdfAttachmentPrintService
{
    public function defineCustomField(
        int $companyId,
        string $targetEntity,
        string $fieldKey,
        string $label,
        string $fieldType = 'TEXT',
        bool $isRequired = false,
        ?array $options = null,
        ?string $defaultValue = null,
        int $displayOrder = 100,
    ): CustomFieldDefinition {
        $type = strtoupper(trim($fieldType));
        if (! in_array($type, ['TEXT', 'NUMBER', 'DATE', 'SELECT', 'BOOLEAN'], true)) {
            throw new AccountingValidationException("Unsupported UDF field_type: {$fieldType}");
        }

        return CustomFieldDefinition::query()->updateOrCreate(
            [
                'company_id' => $companyId,
                'target_entity' => strtoupper(trim($targetEntity)),
                'field_key' => strtolower(trim($fieldKey)),
            ],
            [
                'label' => trim($label),
                'field_type' => $type,
                'is_required' => $isRequired,
                'options_json' => $options,
                'default_value' => $defaultValue,
                'display_order' => $displayOrder,
                'is_active' => true,
            ]
        );
    }

    /**
     * @param array<string, mixed> $valuesMap Map of field_key => scalar value
     * @return list<CustomFieldValue>
     */
    public function setEntityCustomFields(
        int $companyId,
        string $entityType,
        int $entityId,
        array $valuesMap,
    ): array {
        $target = strtoupper(trim($entityType));

        return DB::transaction(function () use ($companyId, $target, $entityId, $valuesMap): array {
            $defs = CustomFieldDefinition::query()
                ->where('company_id', $companyId)
                ->where('target_entity', $target)
                ->where('is_active', true)
                ->orderBy('display_order')
                ->get()
                ->keyBy('field_key');

            $saved = [];
            foreach ($defs as $key => $def) {
                $provided = array_key_exists($key, $valuesMap);
                $rawVal = $provided ? $valuesMap[$key] : $def->default_value;
                $strVal = $rawVal !== null ? trim((string) $rawVal) : '';

                if ($def->is_required && $strVal === '') {
                    throw new AccountingValidationException("Required custom field '{$def->label}' ({$key}) is missing.");
                }
                if ($strVal === '') {
                    continue;
                }

                if ($def->field_type === 'NUMBER' && ! is_numeric($strVal)) {
                    throw new AccountingValidationException("Custom field '{$key}' must be numeric.");
                }
                if ($def->field_type === 'SELECT' && ! empty($def->options_json) && ! in_array($strVal, $def->options_json, true)) {
                    throw new AccountingValidationException("Custom field '{$key}' value '{$strVal}' not in allowed options.");
                }

                $saved[] = CustomFieldValue::query()->updateOrCreate(
                    ['definition_id' => $def->id, 'entity_id' => $entityId],
                    ['company_id' => $companyId, 'entity_type' => $target, 'value_text' => $strVal]
                );
            }

            return $saved;
        });
    }

    /**
     * @return array<string, string|null>
     */
    public function getEntityCustomFields(int $companyId, string $entityType, int $entityId): array
    {
        $rows = CustomFieldValue::query()
            ->where('company_id', $companyId)
            ->where('entity_type', strtoupper(trim($entityType)))
            ->where('entity_id', $entityId)
            ->with('definition')
            ->get();

        $out = [];
        foreach ($rows as $r) {
            $out[$r->definition->label] = $r->value_text;
        }

        return $out;
    }

    public function storeAttachment(
        int $companyId,
        string $entityType,
        int $entityId,
        string $originalFilename,
        string $mimeType,
        string $rawBinaryContent,
        string $uploadedBy = 'system',
    ): DocumentAttachment {
        $dir = storage_path("app/private/attachments/{$companyId}");
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($originalFilename)) ?: 'attachment.bin';
        $storedName = date('YmdHis').'_'.bin2hex(random_bytes(4)).'_'.$safeName;
        $fullPath = $dir.DIRECTORY_SEPARATOR.$storedName;
        file_put_contents($fullPath, $rawBinaryContent);

        return DocumentAttachment::query()->create([
            'company_id' => $companyId,
            'entity_type' => strtoupper(trim($entityType)),
            'entity_id' => $entityId,
            'original_filename' => $originalFilename,
            'mime_type' => $mimeType,
            'size_bytes' => strlen($rawBinaryContent),
            'sha256_checksum' => hash('sha256', $rawBinaryContent),
            'storage_path' => $fullPath,
            'uploaded_by' => $uploadedBy,
        ]);
    }

    public function verifyAttachmentChecksum(int $companyId, int $attachmentId): bool
    {
        $att = DocumentAttachment::query()->where('company_id', $companyId)->findOrFail($attachmentId);
        if (! file_exists($att->storage_path)) {
            return false;
        }

        return hash_file('sha256', $att->storage_path) === $att->sha256_checksum;
    }

    /**
     * @return list<PrintTemplate>
     */
    public function seedDefaultPrintTemplates(int $companyId): array
    {
        $defs = [
            [
                'template_code' => 'GST_TAX_INV_A4',
                'name' => 'GST Tax Invoice (A4 Standard)',
                'doc_type' => 'TAX_INVOICE',
                'paper_size' => 'A4',
                'is_default' => true,
                'style_json' => ['accent_color' => '#059669', 'font' => 'Inter', 'show_border' => true],
                'layout_json' => ['show_gstin' => true, 'show_hsn' => true, 'show_bank_details' => true, 'show_upi_qr' => true, 'show_udfs' => true, 'footer_note' => 'Subject to local jurisdiction'],
            ],
            [
                'template_code' => 'CHALLAN_A5',
                'name' => 'Delivery Challan (A5 Compact)',
                'doc_type' => 'DELIVERY_CHALLAN',
                'paper_size' => 'A5',
                'is_default' => true,
                'style_json' => ['accent_color' => '#0284c7', 'font' => 'Inter', 'show_border' => true],
                'layout_json' => ['show_gstin' => true, 'show_hsn' => true, 'show_bank_details' => false, 'show_udfs' => true],
            ],
            [
                'template_code' => 'POS_THERMAL_80',
                'name' => 'Retail POS Receipt (80mm Thermal)',
                'doc_type' => 'POS_INVOICE',
                'paper_size' => 'THERMAL_80MM',
                'is_default' => true,
                'style_json' => ['accent_color' => '#111827', 'font' => 'Monospace', 'show_border' => false],
                'layout_json' => ['show_gstin' => true, 'show_hsn' => false, 'show_upi_qr' => true, 'footer_note' => 'Thank you! Visit Again'],
            ],
            [
                'template_code' => 'PAYSLIP_A4',
                'name' => 'Statutory Payslip (A4)',
                'doc_type' => 'PAYSLIP',
                'paper_size' => 'A4',
                'is_default' => true,
                'style_json' => ['accent_color' => '#4f46e5', 'font' => 'Inter', 'show_border' => true],
                'layout_json' => ['show_uan' => true, 'show_pan' => true, 'show_ytd' => true],
            ],
        ];

        $saved = [];
        foreach ($defs as $def) {
            $saved[] = PrintTemplate::query()->firstOrCreate(
                ['company_id' => $companyId, 'template_code' => $def['template_code']],
                $def
            );
        }

        return $saved;
    }

    public function savePrintTemplate(int $companyId, array $data): PrintTemplate
    {
        if (! empty($data['is_default'])) {
            PrintTemplate::query()
                ->where('company_id', $companyId)
                ->where('doc_type', strtoupper((string) $data['doc_type']))
                ->update(['is_default' => false]);
        }

        return PrintTemplate::query()->updateOrCreate(
            ['company_id' => $companyId, 'template_code' => strtoupper(trim((string) $data['template_code']))],
            [
                'name' => trim((string) $data['name']),
                'doc_type' => strtoupper(trim((string) $data['doc_type'])),
                'paper_size' => strtoupper((string) ($data['paper_size'] ?? 'A4')),
                'is_default' => (bool) ($data['is_default'] ?? false),
                'style_json' => $data['style_json'] ?? ['accent_color' => '#059669'],
                'layout_json' => $data['layout_json'] ?? ['show_gstin' => true, 'show_hsn' => true],
            ]
        );
    }

    /**
     * Render customizable Print Studio output (structured data + ready-to-print HTML) for Commercial Documents.
     */
    public function renderCommercialDocumentPrint(
        int $companyId,
        int $documentId,
        ?string $templateCode = null,
    ): array {
        $this->seedDefaultPrintTemplates($companyId);
        $company = Company::query()->with('branches')->findOrFail($companyId);
        $doc = CommercialDocument::query()->where('company_id', $companyId)->with(['party', 'lines', 'branch'])->findOrFail($documentId);

        $tpl = $templateCode !== null
            ? PrintTemplate::query()->where('company_id', $companyId)->where('template_code', strtoupper($templateCode))->firstOrFail()
            : (PrintTemplate::query()->where('company_id', $companyId)->where('doc_type', $doc->doc_type)->where('is_default', true)->first()
                ?? PrintTemplate::query()->where('company_id', $companyId)->firstOrFail());

        $udfs = $this->getEntityCustomFields($companyId, 'COMMERCIAL_DOCUMENT', $doc->id);
        $accent = htmlspecialchars((string) ($tpl->style_json['accent_color'] ?? '#059669'), ENT_QUOTES);
        $companyEsc = htmlspecialchars($company->name, ENT_QUOTES);
        $partyEsc = htmlspecialchars($doc->party->name, ENT_QUOTES);
        $docNoEsc = htmlspecialchars($doc->doc_no, ENT_QUOTES);

        $rowsHtml = '';
        foreach ($doc->lines as $l) {
            $desc = htmlspecialchars($l->description, ENT_QUOTES);
            $hsn = htmlspecialchars((string) ($l->hsn_sac ?? '-'), ENT_QUOTES);
            $amt = Money::formatIndian($l->line_total_minor);
            $rowsHtml .= "<tr><td>{$desc}</td><td>{$hsn}</td><td>{$l->quantity}</td><td>{$amt}</td></tr>";
        }
        $udfHtml = '';
        foreach ($udfs as $k => $v) {
            $udfHtml .= '<li><strong>'.htmlspecialchars($k).':</strong> '.htmlspecialchars((string) $v).'</li>';
        }
        $grandFormatted = Money::formatIndian($doc->grand_total_minor);

        $html = "<!doctype html><html><body style='font-family:sans-serif;border-top:4px solid {$accent};padding:20px'>"
            ."<h1 style='color:{$accent}'>{$companyEsc}</h1>"
            ."<p>Document: <strong>{$docNoEsc}</strong> | Customer/Vendor: <strong>{$partyEsc}</strong></p>"
            ."<table border='1' cellspacing='0' cellpadding='6' width='100%'><thead><tr><th>Item</th><th>HSN</th><th>Qty</th><th>Total</th></tr></thead><tbody>{$rowsHtml}</tbody></table>"
            .($udfHtml !== '' ? "<ul>{$udfHtml}</ul>" : '')
            ."<h3>Grand Total: {$grandFormatted}</h3></body></html>";

        return [
            'template' => $tpl,
            'doc_no' => $doc->doc_no,
            'custom_fields' => $udfs,
            'html' => $html,
        ];
    }
}
