<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Jobs\ProcessCatalogImport;
use App\Modules\Catalog\Models\CatalogImport;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Support\CatalogImportRow;
use App\Modules\Catalog\Support\CatalogSpreadsheetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Catalog import (F3.7): upload → dry-run preview →
 * confirm (duplicate mode) → queued apply with progress.
 * The preview validates every row WITHOUT writing, so
 * the owner sees the outcome before anything is applied.
 */
final class CatalogImportController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business): Response
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('import', [Product::class, $business]);

        $imports = CatalogImport::query()
            ->where('business_id', $business->getKey())
            ->orderByDesc('created_at')
            ->limit(20)
            ->get()
            ->map(fn (CatalogImport $import) => [
                'id' => $import->getKey(),
                'original_filename' => $import->original_filename,
                'status' => $import->status,
                'duplicate_mode' => $import->duplicate_mode,
                'total_rows' => $import->total_rows,
                'valid_rows' => $import->valid_rows,
                'invalid_rows' => $import->invalid_rows,
                'processed_rows' => $import->processed_rows,
                'created_count' => $import->created_count,
                'updated_count' => $import->updated_count,
                'skipped_count' => $import->skipped_count,
                'failed_count' => $import->failed_count,
                'error' => $import->error,
                'has_error_file' => $import->error_file_path !== null,
                'created_at' => $import->created_at->toDateTimeString(),
            ])->all();

        return Inertia::render('Catalog/Import/Index', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'imports' => $imports,
        ]);
    }

    public function store(int $business, Request $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('import', [Product::class, $business]);

        $validated = $request->validate([
            'file' => ['required', 'file', 'max:10240', 'mimes:xlsx,csv'],
        ]);

        $file = $validated['file'];
        $storedPath = $file->store('catalog-imports', 'local');

        $service = app(CatalogSpreadsheetService::class);
        $path = Storage::disk('local')->path($storedPath);

        try {
            $headers = $service->readHeaders($path);
            $rows = $service->readRows($path);
        } catch (\Throwable) {
            Storage::disk('local')->delete($storedPath);

            throw ValidationException::withMessages([
                'file' => trans('catalog.import_unreadable'),
            ]);
        }

        if ($headers !== CatalogSpreadsheetService::HEADERS_AR) {
            Storage::disk('local')->delete($storedPath);

            throw ValidationException::withMessages([
                'file' => trans('catalog.import_bad_headers'),
            ]);
        }

        $preview = [];
        $valid = 0;
        $invalid = 0;
        foreach ($rows as $rowNumber => $row) {
            $errors = $row->errors($business);
            if ($errors === []) {
                $valid++;
            } else {
                $invalid++;
            }

            if (count($preview) < 20) {
                $preview[] = [
                    'row' => $rowNumber,
                    'name_ar' => $row->nameAr,
                    'sku' => $row->sku,
                    'errors' => $errors,
                ];
            }
        }

        $import = CatalogImport::create([
            'business_id' => $business->getKey(),
            'user_id' => $request->user()->getKey(),
            'original_filename' => $file->getClientOriginalName(),
            'stored_path' => $storedPath,
            'status' => CatalogImport::STATUS_PENDING,
            'total_rows' => count($rows),
            'valid_rows' => $valid,
            'invalid_rows' => $invalid,
            'preview' => $preview,
            // Brands the apply will auto-create (active) for
            // the valid rows — shown in the preview so the
            // owner can spot a typo before applying.
            'new_brands' => CatalogImportRow::newBrandNames($business, $rows),
            // Same for categories: the apply auto-creates
            // the missing ones as active top-level categories.
            'new_categories' => CatalogImportRow::newCategoryNames($business, $rows),
        ]);

        return redirect()->route('businesses.catalog.imports.show', [$business, $import])
            ->with('success', trans('catalog.import_preview_ready'));
    }

    public function show(int $business, int $import): Response
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('import', [Product::class, $business]);
        $import = $this->importOf($business, $import);

        return Inertia::render('Catalog/Import/Show', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'import' => [
                'id' => $import->getKey(),
                'original_filename' => $import->original_filename,
                'status' => $import->status,
                'duplicate_mode' => $import->duplicate_mode,
                'total_rows' => $import->total_rows,
                'valid_rows' => $import->valid_rows,
                'invalid_rows' => $import->invalid_rows,
                'processed_rows' => $import->processed_rows,
                'created_count' => $import->created_count,
                'updated_count' => $import->updated_count,
                'skipped_count' => $import->skipped_count,
                'failed_count' => $import->failed_count,
                'preview' => $import->preview,
                'new_brands' => $import->new_brands ?? [],
                'created_brands' => $import->created_brands ?? [],
                'new_categories' => $import->new_categories ?? [],
                'created_categories' => $import->created_categories ?? [],
                'error' => $import->error,
                'has_error_file' => $import->error_file_path !== null,
            ],
        ]);
    }

    public function apply(int $business, int $import, Request $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('import', [Product::class, $business]);
        $import = $this->importOf($business, $import);

        if ($import->status !== CatalogImport::STATUS_PENDING && $import->status !== CatalogImport::STATUS_FAILED) {
            throw ValidationException::withMessages([
                'import' => trans('catalog.import_already_applied'),
            ]);
        }

        $validated = $request->validate([
            'duplicate_mode' => ['required', 'in:skip,update,create'],
        ]);

        $import->update([
            'duplicate_mode' => $validated['duplicate_mode'],
            'status' => CatalogImport::STATUS_APPLYING,
            'processed_rows' => 0,
            'created_count' => 0,
            'updated_count' => 0,
            'skipped_count' => 0,
            'failed_count' => 0,
            'created_brands' => null,
            'created_categories' => null,
            'error' => null,
        ]);

        ProcessCatalogImport::dispatch($import->getKey());

        return redirect()->route('businesses.catalog.imports.index', $business)
            ->with('success', trans('catalog.import_started'));
    }

    public function template(int $business): BinaryFileResponse
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('import', [Product::class, $business]);

        $service = app(CatalogSpreadsheetService::class);
        $path = $service->writeToTemp($service->buildTemplate(), 'xlsx');

        return response()->download($path, 'catalog-import-template.xlsx')->deleteFileAfterSend(true);
    }

    public function errorFile(int $business, int $import): StreamedResponse
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('import', [Product::class, $business]);
        $import = $this->importOf($business, $import);

        if ($import->error_file_path === null || ! Storage::disk('local')->exists($import->error_file_path)) {
            abort(404);
        }

        return Storage::disk('local')->download($import->error_file_path, 'catalog-import-errors.csv');
    }

    private function importOf(Business $business, int $id): CatalogImport
    {
        return CatalogImport::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($id);
    }
}
