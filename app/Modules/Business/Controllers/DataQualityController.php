<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Parties\Actions\MergeCustomerAction;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Services\CustomerDuplicateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Data quality (F12.8): duplicate-customer detection and merge. The page
 * lists candidate pairs with the reason; merging archives the duplicate
 * and points it at the survivor — no document is ever rewritten.
 */
final class DataQualityController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business, Request $request, CustomerDuplicateService $detector): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        Gate::authorize('viewAny', [Customer::class, $businessModel]);

        $pairs = array_map(fn (array $pair): array => [
            'a' => $this->customerRow($pair['a']),
            'b' => $this->customerRow($pair['b']),
            'reason' => $pair['reason'],
        ], $detector->pairs($businessModel));

        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';

        if ($search !== '') {
            $needle = mb_strtolower($search);
            $pairs = array_values(array_filter($pairs, fn (array $pair): bool => str_contains(
                mb_strtolower($pair['a']['name'].' '.$pair['a']['code'].' '.($pair['a']['phone'] ?? '').' '
                    .$pair['b']['name'].' '.$pair['b']['code'].' '.($pair['b']['phone'] ?? '')),
                $needle,
            )));
        }

        $page = max(1, (int) $request->query('page', '1'));
        $paginator = new LengthAwarePaginator(
            array_slice($pairs, ($page - 1) * 15, 15),
            count($pairs),
            15,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return Inertia::render('Business/DataQuality', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'pairs' => $paginator->toArray(),
            'filters' => ['search' => $search],
        ]);
    }

    public function merge(int $business, int $customer, Request $request): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        Gate::authorize('update', [Customer::class, $businessModel]);

        $validated = $request->validate([
            'survivor_id' => ['required', 'integer'],
        ]);

        $duplicate = Customer::query()
            ->where('business_id', $businessModel->getKey())
            ->findOrFail($customer);

        $survivor = Customer::query()
            ->where('business_id', $businessModel->getKey())
            ->findOrFail((int) $validated['survivor_id']);

        app(MergeCustomerAction::class)($businessModel, $survivor, $duplicate, $request->user());

        return redirect()->route('businesses.data-quality.index', $businessModel)
            ->with('success', trans('parties.customer_merged'));
    }

    /** @return array{id: int, code: string, name: string, phone: string|null, status: string} */
    private function customerRow(Customer $customer): array
    {
        return [
            'id' => (int) $customer->getKey(),
            'code' => $customer->code,
            'name' => $customer->name,
            'phone' => $customer->phone,
            'status' => $customer->status,
        ];
    }
}
