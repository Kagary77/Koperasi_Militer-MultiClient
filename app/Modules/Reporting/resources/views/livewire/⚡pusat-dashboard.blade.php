<?php

use App\Models\User;
use App\Modules\Reporting\Services\PusatDashboardService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public string $preset = 'month';

    public string $startDate = '';

    public string $endDate = '';

    public function mount(): void
    {
        $this->applyPreset('month');
    }

    public function booted(): void
    {
        $user = Auth::guard('web')->user();

        abort_unless($user instanceof User && $user->isSuperAdmin() && $user->isActive(), 403);
    }

    public function applyPreset(string $preset): void
    {
        $tz = (string) config('app.display_timezone', 'Asia/Jakarta');
        $today = now($tz);

        $this->preset = in_array($preset, ['today', '7days', 'month'], true) ? $preset : 'month';

        if ($this->preset === 'today') {
            $this->startDate = $today->format('Y-m-d');
            $this->endDate = $today->format('Y-m-d');
        } elseif ($this->preset === '7days') {
            $this->startDate = $today->copy()->subDays(6)->format('Y-m-d');
            $this->endDate = $today->format('Y-m-d');
        } else {
            $this->startDate = $today->copy()->startOfMonth()->format('Y-m-d');
            $this->endDate = $today->format('Y-m-d');
        }

        unset($this->data);
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function data(): array
    {
        return app(PusatDashboardService::class)->summary($this->startDate, $this->endDate);
    }
};
?>

@php
    $kpis = $this->data['kpis'];
    $ranking = $this->data['ranking'];
@endphp

<div class="space-y-6">
    {{-- Filter Periode --}}
    <section class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Periode Pantauan (WIB)</p>
            <p class="text-sm font-bold">{{ $startDate }} s/d {{ $endDate }}</p>
        </div>

        <div class="flex flex-wrap gap-2">
            @foreach (['today' => 'Hari Ini', '7days' => '7 Hari Terakhir', 'month' => 'Bulan Ini'] as $key => $label)
                <button
                    type="button"
                    wire:click="applyPreset('{{ $key }}')"
                    @class([
                        'min-h-11 rounded-lg px-3 text-xs font-semibold transition',
                        'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => $preset === $key,
                        'border border-slate-300 text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800' => $preset !== $key,
                    ])
                >
                    {{ $label }}
                </button>
            @endforeach
        </div>
    </section>

    {{-- Kartu KPI Nasional --}}
    <section class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Omzet Nasional</p>
            <p class="mt-2 text-2xl font-extrabold" data-test="pusat-national-sales">
                Rp {{ number_format((int) $kpis['national_sales'], 0, ',', '.') }}
            </p>
            <p class="mt-1 text-xs text-slate-500">{{ $kpis['national_transactions'] }} transaksi sah</p>
        </div>

        <div class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">POS vs Online</p>
            <p class="mt-2 text-base font-bold">POS: Rp {{ number_format((int) $kpis['pos_sales'], 0, ',', '.') }}</p>
            <p class="mt-1 text-sm font-semibold text-emerald-700 dark:text-emerald-400">
                Online: Rp {{ number_format((int) $kpis['online_sales'], 0, ',', '.') }}
            </p>
        </div>

        <div class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Unit Koperasi</p>
            <p class="mt-2 text-2xl font-extrabold">{{ $kpis['active_koperasi'] }} <span class="text-sm font-normal text-slate-500">/ {{ $kpis['total_koperasi'] }}</span></p>
            <p class="mt-1 text-xs text-slate-500">Aktif ({{ $kpis['suspended_koperasi'] }} ditangguhkan)</p>
        </div>

        <div class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Anggota Terdaftar</p>
            <p class="mt-2 text-2xl font-extrabold">{{ number_format((int) $kpis['total_customers'], 0, ',', '.') }}</p>
            <p class="mt-1 text-xs text-slate-500">Akun pembeli lintas satuan</p>
        </div>
    </section>

    {{-- Peringkat Performa Per Unit Koperasi --}}
    <section class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        <h2 class="text-base font-bold">Peringkat Performa Unit Koperasi</h2>
        <div class="mt-3 overflow-x-auto">
            <table class="w-full min-w-[44rem] text-left text-sm">
                <thead class="border-b border-slate-200 text-xs uppercase text-slate-500 dark:border-slate-800">
                    <tr>
                        <th class="py-2 pe-3">#</th>
                        <th class="py-2 pe-3">Unit Koperasi</th>
                        <th class="py-2 pe-3">Status</th>
                        <th class="py-2 pe-3 text-right">Omzet POS</th>
                        <th class="py-2 pe-3 text-right">Omzet Online</th>
                        <th class="py-2 pe-3 text-right">Transaksi</th>
                        <th class="py-2 text-right">Total Omzet</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                    @forelse ($ranking as $idx => $row)
                        <tr wire:key="kop-rank-{{ $row['id'] }}">
                            <td class="py-2.5 pe-3 font-mono text-xs text-slate-500">{{ $idx + 1 }}</td>
                            <td class="py-2.5 pe-3 font-semibold">{{ $row['name'] }}</td>
                            <td class="py-2.5 pe-3">
                                <x-status-badge :status="$row['status'] === 'active' ? 'active' : 'inactive'">
                                    {{ strtoupper($row['status']) }}
                                </x-status-badge>
                            </td>
                            <td class="py-2.5 pe-3 text-right">Rp {{ number_format((int) $row['pos_sales'], 0, ',', '.') }}</td>
                            <td class="py-2.5 pe-3 text-right">Rp {{ number_format((int) $row['online_sales'], 0, ',', '.') }}</td>
                            <td class="py-2.5 pe-3 text-right">{{ $row['total_transactions'] }}</td>
                            <td class="py-2.5 text-right font-extrabold">Rp {{ number_format((int) $row['total_sales'], 0, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-6 text-center text-slate-400">Belum ada unit koperasi terdaftar.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>