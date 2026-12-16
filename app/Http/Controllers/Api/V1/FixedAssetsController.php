<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domains\Accounting\Exceptions\AccountingException;
use App\Domains\Assets\Services\DepreciationService;
use App\Domains\Assets\Services\FixedAssetService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FixedAssetsController extends Controller
{
    public function seedCategories(int $companyId, FixedAssetService $fa): JsonResponse
    {
        return response()->json(['data' => $fa->seedStandardCategories($companyId)], 201);
    }

    public function createCategory(Request $request, int $companyId, FixedAssetService $fa): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:48'],
            'name' => ['required', 'string', 'max:150'],
            'default_book_method' => ['nullable', 'in:SLM,WDV'],
            'default_book_useful_life_months' => ['nullable', 'integer', 'min:1'],
            'default_residual_pct_bps' => ['nullable', 'integer', 'min:0', 'max:9900'],
            'default_book_rate_bps' => ['nullable', 'integer', 'min:1'],
            'it_act_block_name' => ['nullable', 'string', 'max:100'],
            'default_it_act_rate_bps' => ['nullable', 'integer', 'min:0'],
        ]);

        return response()->json(['data' => $fa->createCategory($companyId, $data)], 201);
    }

    public function registerAsset(Request $request, int $companyId, FixedAssetService $fa): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'category_id' => ['required', 'integer'],
            'asset_code' => ['required', 'string', 'max:48'],
            'name' => ['required', 'string', 'max:200'],
            'gross_cost_minor' => ['required', 'integer', 'min:1'],
            'purchase_date' => ['required', 'date_format:Y-m-d'],
            'put_to_use_date' => ['required', 'date_format:Y-m-d'],
            'salvage_value_minor' => ['nullable', 'integer', 'min:0'],
            'book_method' => ['nullable', 'in:SLM,WDV'],
            'useful_life_months' => ['nullable', 'integer', 'min:1'],
            'book_rate_bps' => ['nullable', 'integer', 'min:1'],
            'it_act_rate_bps' => ['nullable', 'integer', 'min:0'],
            'cost_centre_id' => ['nullable', 'integer'],
            'location_name' => ['nullable', 'string', 'max:150'],
            'serial_or_tag_no' => ['nullable', 'string', 'max:100'],
            'post_capitalization_voucher' => ['nullable', 'boolean'],
            'financial_year_id' => ['nullable', 'integer'],
            'credit_account_id' => ['nullable', 'integer'],
        ]);

        try {
            return response()->json([
                'data' => $fa->registerAsset(
                    $companyId,
                    (int) $data['branch_id'],
                    (int) $data['category_id'],
                    $data['asset_code'],
                    $data['name'],
                    (int) $data['gross_cost_minor'],
                    $data['purchase_date'],
                    $data['put_to_use_date'],
                    isset($data['salvage_value_minor']) ? (int) $data['salvage_value_minor'] : null,
                    $data['book_method'] ?? null,
                    isset($data['useful_life_months']) ? (int) $data['useful_life_months'] : null,
                    isset($data['book_rate_bps']) ? (int) $data['book_rate_bps'] : null,
                    isset($data['it_act_rate_bps']) ? (int) $data['it_act_rate_bps'] : null,
                    isset($data['cost_centre_id']) ? (int) $data['cost_centre_id'] : null,
                    $data['location_name'] ?? null,
                    $data['serial_or_tag_no'] ?? null,
                    postCapitalizationVoucher: (bool) ($data['post_capitalization_voucher'] ?? false),
                    financialYearId: isset($data['financial_year_id']) ? (int) $data['financial_year_id'] : null,
                    creditAccountId: isset($data['credit_account_id']) ? (int) $data['credit_account_id'] : null,
                    actor: $this->actorEmail($request),
                ),
            ], 201);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function capitalizePurchaseBill(Request $request, int $companyId, int $documentId, FixedAssetService $fa): JsonResponse
    {
        $data = $request->validate([
            'financial_year_id' => ['required', 'integer'],
            'category_id' => ['required', 'integer'],
            'asset_code' => ['required', 'string', 'max:48'],
            'asset_name' => ['required', 'string', 'max:200'],
            'put_to_use_date' => ['nullable', 'date_format:Y-m-d'],
            'document_line_id' => ['nullable', 'integer'],
            'location_name' => ['nullable', 'string', 'max:150'],
        ]);

        try {
            return response()->json([
                'data' => $fa->capitalizeFromPurchaseBill(
                    $companyId,
                    (int) $data['financial_year_id'],
                    $documentId,
                    (int) $data['category_id'],
                    $data['asset_code'],
                    $data['asset_name'],
                    $data['put_to_use_date'] ?? null,
                    isset($data['document_line_id']) ? (int) $data['document_line_id'] : null,
                    locationName: $data['location_name'] ?? null,
                    actor: $this->actorEmail($request),
                ),
            ], 201);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function transfer(Request $request, int $companyId, int $assetId, FixedAssetService $fa): JsonResponse
    {
        $data = $request->validate([
            'movement_date' => ['required', 'date_format:Y-m-d'],
            'to_branch_id' => ['required', 'integer'],
            'to_cost_centre_id' => ['nullable', 'integer'],
            'to_location' => ['nullable', 'string', 'max:150'],
            'remarks' => ['nullable', 'string', 'max:300'],
        ]);

        try {
            return response()->json([
                'data' => $fa->transferAsset(
                    $companyId,
                    $assetId,
                    $data['movement_date'],
                    (int) $data['to_branch_id'],
                    isset($data['to_cost_centre_id']) ? (int) $data['to_cost_centre_id'] : null,
                    $data['to_location'] ?? null,
                    $data['remarks'] ?? '',
                    $this->actorEmail($request),
                ),
            ]);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function impair(Request $request, int $companyId, int $assetId, FixedAssetService $fa): JsonResponse
    {
        $data = $request->validate([
            'financial_year_id' => ['required', 'integer'],
            'impairment_date' => ['required', 'date_format:Y-m-d'],
            'recoverable_amount_minor' => ['required', 'integer', 'min:0'],
            'reason' => ['nullable', 'string', 'max:300'],
        ]);

        try {
            return response()->json([
                'data' => $fa->impairAsset(
                    $companyId,
                    (int) $data['financial_year_id'],
                    $assetId,
                    $data['impairment_date'],
                    (int) $data['recoverable_amount_minor'],
                    $data['reason'] ?? 'Impairment loss per AS-28',
                    $this->actorEmail($request),
                ),
            ], 201);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function dispose(Request $request, int $companyId, int $assetId, FixedAssetService $fa): JsonResponse
    {
        $data = $request->validate([
            'financial_year_id' => ['required', 'integer'],
            'disposal_date' => ['required', 'date_format:Y-m-d'],
            'proceeds_minor' => ['required', 'integer', 'min:0'],
            'proceeds_account_id' => ['required', 'integer'],
            'remarks' => ['nullable', 'string', 'max:300'],
        ]);

        try {
            return response()->json([
                'data' => $fa->disposeAsset(
                    $companyId,
                    (int) $data['financial_year_id'],
                    $assetId,
                    $data['disposal_date'],
                    (int) $data['proceeds_minor'],
                    (int) $data['proceeds_account_id'],
                    $data['remarks'] ?? 'Fixed asset disposal',
                    $this->actorEmail($request),
                ),
            ], 201);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function runBooksDepreciation(Request $request, int $companyId, DepreciationService $dep): JsonResponse
    {
        $data = $request->validate([
            'financial_year_id' => ['required', 'integer'],
            'period_start' => ['required', 'date_format:Y-m-d'],
            'period_end' => ['required', 'date_format:Y-m-d'],
            'post_journal' => ['nullable', 'boolean'],
            'branch_id' => ['nullable', 'integer'],
        ]);

        try {
            return response()->json([
                'data' => $dep->runBooksDepreciationSchedule(
                    $companyId,
                    (int) $data['financial_year_id'],
                    $data['period_start'],
                    $data['period_end'],
                    (bool) ($data['post_journal'] ?? true),
                    isset($data['branch_id']) ? (int) $data['branch_id'] : null,
                    $this->actorEmail($request),
                ),
            ], 201);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function runIncomeTaxDepreciation(Request $request, int $companyId, DepreciationService $dep): JsonResponse
    {
        $data = $request->validate(['financial_year_id' => ['required', 'integer']]);

        return response()->json([
            'data' => $dep->runIncomeTaxDepreciationSchedule($companyId, (int) $data['financial_year_id'], $this->actorEmail($request)),
        ], 201);
    }

    public function registerReport(Request $request, int $companyId, DepreciationService $dep): JsonResponse
    {
        $fyId = $request->query('financial_year_id') ? (int) $request->query('financial_year_id') : null;

        return response()->json(['data' => $dep->getAssetRegisterReport($companyId, $fyId)]);
    }
}
