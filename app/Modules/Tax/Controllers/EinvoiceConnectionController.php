<?php

declare(strict_types=1);

namespace App\Modules\Tax\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;
use App\Modules\Tax\Models\EinvoiceConnection;
use App\Modules\Tax\Requests\StoreEinvoiceConnectionRequest;
use App\Modules\Tax\Services\EtaEinvoiceGateway;
use App\Shared\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The ETA e-invoicing connection (F13.4): one per business —
 * the environment, the seller TIN, the ETA branch id and the
 * client credentials (stored encrypted, never rendered back
 * to the browser). A test-connection call proves the
 * credentials against the ETA identity provider before the
 * connection is marked connected. Disconnect deletes the
 * row; the submissions are left alone.
 */
final class EinvoiceConnectionController extends Controller
{
    use ResolvesBusiness;

    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function index(int $business): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeTax($businessModel);

        $connection = EinvoiceConnection::query()
            ->where('business_id', $businessModel->getKey())
            ->first();

        return Inertia::render('Business/Tax/Einvoice/Connection/Index', [
            'business' => $businessModel->only(['id', 'name']),
            'connection' => $connection !== null ? [
                'environment' => $connection->environment,
                'seller_tin' => $connection->seller_tin,
                'branch_id' => $connection->branch_id,
                'status' => $connection->status,
                'last_health_at' => $connection->last_health_at?->toIso8601String(),
                'last_error' => $connection->last_error,
            ] : null,
        ]);
    }

    public function store(int $business, StoreEinvoiceConnectionRequest $request): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeTax($businessModel);

        $data = $request->validated();

        $connection = EinvoiceConnection::query()
            ->where('business_id', $businessModel->getKey())
            ->first();

        $attributes = [
            'environment' => $data['environment'],
            'client_id' => $data['client_id'],
            'client_secret' => $data['client_secret'],
            'seller_tin' => $data['seller_tin'],
            'branch_id' => $data['branch_id'],
            'webhook_secret' => $data['webhook_secret'] ?? (string) Str::random(32),
        ];

        if ($connection === null) {
            $connection = EinvoiceConnection::create(array_merge(
                ['business_id' => $businessModel->getKey()],
                $attributes,
            ));
        } else {
            $connection->update($attributes);
        }

        $healthy = (new EtaEinvoiceGateway)->testConnection($connection);

        $connection->update([
            'status' => $healthy ? EinvoiceConnection::STATUS_CONNECTED : EinvoiceConnection::STATUS_ERROR,
            'last_health_at' => $healthy ? now() : $connection->last_health_at,
            'last_error' => $healthy ? null : trans('einvoice.connection_test_failed'),
        ]);

        AuditLogger::record('tax.einvoice_connection_saved', $connection, [
            'environment' => $connection->environment,
            'healthy' => $healthy,
        ], $this->user(), (int) $businessModel->getKey());

        return redirect()
            ->route('businesses.einvoice-connection.index', $businessModel->getKey())
            ->with('success', $healthy ? trans('einvoice.connected') : trans('einvoice.connection_test_failed'));
    }

    public function destroy(int $business): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeTax($businessModel);

        $connection = EinvoiceConnection::query()
            ->where('business_id', $businessModel->getKey())
            ->firstOrFail();

        AuditLogger::record('tax.einvoice_connection_disconnected', $connection, [], $this->user(), (int) $businessModel->getKey());

        $connection->delete();

        return redirect()
            ->route('businesses.einvoice-connection.index', $businessModel->getKey())
            ->with('success', trans('einvoice.disconnected'));
    }

    private function authorizeTax(Business $businessModel): void
    {
        /** @var User $user */
        $user = $this->user();

        abort_unless($this->permissions->userCan($user, $businessModel, 'tax.manage'), 403);
    }
}
