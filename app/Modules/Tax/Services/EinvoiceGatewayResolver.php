<?php

declare(strict_types=1);

namespace App\Modules\Tax\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Tax\Models\EinvoiceConnection;

/**
 * Resolves the e-invoicing gateway for a business (F13.4).
 * The fake gateway runs until the real gateway is explicitly
 * enabled (config `einvoice.use_real_gateway`) — even with a
 * connection configured. The real gateway talks to the ETA
 * over the network; it is enabled only once the shop's own
 * credentials are configured and the preprod sandbox has
 * been tried by hand.
 */
final class EinvoiceGatewayResolver
{
    public function for(Business $business): EinvoiceGateway
    {
        $connection = EinvoiceConnection::query()
            ->where('business_id', $business->getKey())
            ->first();

        if ($connection !== null && $connection->isConnected() && config('einvoice.use_real_gateway') === true) {
            return new EtaEinvoiceGateway;
        }

        return app(FakeEinvoiceGateway::class);
    }

    public function connectionFor(Business $business): ?EinvoiceConnection
    {
        return EinvoiceConnection::query()
            ->where('business_id', $business->getKey())
            ->first();
    }
}
