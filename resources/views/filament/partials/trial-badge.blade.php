@php
    $tenant = \Filament\Facades\Filament::getTenant();
@endphp

@if($tenant instanceof \App\Models\Tenant && $tenant->isOnTrial())
    @php
        $daysRemaining = $tenant->trialDaysRemaining();
        $isUrgent = $daysRemaining <= 3;
        $endsAtLabel = $tenant->trial_ends_at?->translatedFormat('d M Y') ?? '-';
        $billingUrl = \App\Filament\Pages\TenantBilling::getUrl(tenant: $tenant);

        $badgeClasses = $isUrgent
            ? 'bg-rose-50 text-rose-700 ring-rose-600/20 hover:bg-rose-100 dark:bg-rose-400/10 dark:text-rose-400 dark:ring-rose-400/20 dark:hover:bg-rose-400/20'
            : 'bg-amber-50 text-amber-700 ring-amber-600/20 hover:bg-amber-100 dark:bg-amber-400/10 dark:text-amber-400 dark:ring-amber-400/20 dark:hover:bg-amber-400/20';

        $dotClasses = $isUrgent
            ? 'bg-rose-500 animate-pulse'
            : 'bg-amber-500';
    @endphp

    <a
        href="{{ $billingUrl }}"
        title="Masa trial berakhir pada {{ $endsAtLabel }}. Klik untuk melihat tagihan & aktivasi."
        class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-semibold tracking-wide ring-1 ring-inset transition {{ $badgeClasses }}"
    >
        <span class="h-1.5 w-1.5 shrink-0 rounded-full {{ $dotClasses }}"></span>
        <span class="sm:hidden">TRIAL · {{ $daysRemaining }}h</span>
        <span class="hidden sm:inline">Masa Trial · {{ $daysRemaining }} hari tersisa</span>
    </a>
@endif
