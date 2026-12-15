@php
    $tenant = \Filament\Facades\Filament::getTenant();
@endphp

@if($tenant instanceof \App\Models\Tenant && $tenant->isOnTrial())
    <span class="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2.5 py-0.5 text-[11px] font-bold uppercase tracking-wider text-amber-800 ring-1 ring-inset ring-amber-600/20 dark:bg-amber-400/10 dark:text-amber-400 dark:ring-amber-400/20">
        TRIAL · {{ $tenant->trialDaysRemaining() }} hari
    </span>
@endif
