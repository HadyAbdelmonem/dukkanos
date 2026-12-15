<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Accounting\Support\PostingMatrix;
use App\Modules\Accounting\Support\SystemAccountRole;
use App\Modules\Business\Controllers\ResolvesBusiness;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The posting matrix page (F4.8): the full
 * table of Dr/Cr rules with the accounts each
 * role resolves to, for the accountant's
 * review at the Phase 4 gate.
 */
final class PostingMatrixController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business): Response
    {
        $business = $this->accessibleBusiness($business);
        // The matrix is accounting configuration, so
        // it shares the `accounting.manage` gate
        // (JournalEntryPolicy::viewAny).
        Gate::authorize('viewAny', [JournalEntry::class, $business]);

        $rows = array_map(function (array $row) use ($business): array {
            $debit = $row['debit'] === null ? null : AccountMappingResolver::accountFor($business, $row['debit']);
            $credit = $row['credit'] === null ? null : AccountMappingResolver::accountFor($business, $row['credit']);

            return [
                'movement' => $row['movement'],
                'method' => $row['method'],
                'method_pair' => $row['method_pair'],
                'name_ar' => $row['name_ar'],
                'debit_role' => $row['debit'],
                'credit_role' => $row['credit'],
                'debit_role_name' => $row['debit'] === null ? null : (SystemAccountRole::find($row['debit'])['name_ar'] ?? $row['debit']),
                'credit_role_name' => $row['credit'] === null ? null : (SystemAccountRole::find($row['credit'])['name_ar'] ?? $row['credit']),
                'debit_account' => $debit === null ? null : ['code' => $debit->code, 'name_ar' => $debit->name_ar],
                'credit_account' => $credit === null ? null : ['code' => $credit->code, 'name_ar' => $credit->name_ar],
            ];
        }, PostingMatrix::rows());

        return Inertia::render('Accounting/PostingMatrix/Index', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'rows' => $rows,
            'methods' => array_keys(PostingMatrix::methods()),
        ]);
    }
}
