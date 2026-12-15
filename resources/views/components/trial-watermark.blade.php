@props(['tenant' => null])

@php
    $resolvedTenant = $tenant
        ?? \Filament\Facades\Filament::getTenant()
        ?? (($tenantId = \App\Support\TenantContext::id()) !== null ? \App\Models\Tenant::find($tenantId) : null);
@endphp

@if($resolvedTenant instanceof \App\Models\Tenant && $resolvedTenant->isOnTrial())
    <div
        aria-hidden="true"
        style="
            position: fixed;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%) rotate(-32deg);
            font-size: 6rem;
            font-weight: 900;
            letter-spacing: 0.25em;
            color: rgba(217, 119, 6, 0.14);
            pointer-events: none;
            user-select: none;
            z-index: 9999;
            white-space: nowrap;
            text-transform: uppercase;
        "
    >
        TRIAL
    </div>
@endif
