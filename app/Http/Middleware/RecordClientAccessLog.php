<?php

namespace App\Http\Middleware;

use App\Models\ClientAccessLog;
use App\Models\Tenant;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class RecordClientAccessLog
{
    /**
     * Record important client access events (print, export, webhook) after the response is produced.
     */
    public function handle(Request $request, Closure $next, string $event = ClientAccessLog::EVENT_PRINT): Response
    {
        $response = $next($request);

        try {
            $route = $request->route();
            $metadata = array_filter([
                'route' => $route?->getName(),
                'provider' => $route?->parameter('provider'),
                'tenant_slug' => $route?->parameter('tenant'),
            ], static fn ($value): bool => $value !== null && $value !== '');

            $tenantId = TenantContext::id();

            if ($tenantId === null && isset($metadata['tenant_slug'])) {
                $tenantId = Tenant::query()
                    ->where('slug', (string) $metadata['tenant_slug'])
                    ->value('id');
            }

            ClientAccessLog::record(
                event: $event,
                request: $request,
                metadata: $metadata,
                tenantId: $tenantId !== null ? (int) $tenantId : null,
                statusCode: $response->getStatusCode(),
            );
        } catch (Throwable) {
            // Never interrupt the primary response if access logging fails.
        }

        return $response;
    }
}
