<?php

use App\Models\User;
use App\Modules\Koperasi\Services\NationalTariffService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

new class extends Component
{
    public string $ppnRate = '11';

    public string $serviceFeeRate = '0';

    public string $platformFeeFlat = '0';

    public string $minOrderAmount = '0';

    public function booted(): void
    {
        $user = Auth::guard('web')->user();

        abort_unless($user instanceof User && $user->isSuperAdmin() && $user->isActive(), 403);
    }

    public function mount(NationalTariffService $service): void
    {
        $current = $service->current();
        $this->ppnRate = (string) $current['ppn_rate'];
        $this->serviceFeeRate = (string) $current['service_fee_rate'];
        $this->platformFeeFlat = (string) $current['platform_fee_flat'];
        $this->minOrderAmount = (string) $current['min_order_amount'];
    }

    public function save(NationalTariffService $service): void
    {
        $validated = $this->validate([
            'ppnRate' => ['required', 'numeric', 'min:0', 'max:100'],
            'serviceFeeRate' => ['required', 'numeric', 'min:0', 'max:100'],
            'platformFeeFlat' => ['required', 'integer', 'min:0'],
            'minOrderAmount' => ['required', 'integer', 'min:0'],
        ], [], [
            'ppnRate' => 'tarif PPN',
            'serviceFeeRate' => 'biaya layanan',
            'platformFeeFlat' => 'biaya platform tetap',
            'minOrderAmount' => 'minimum transaksi',
        ]);

        /** @var User $actor */
        $actor = Auth::guard('web')->user();

        $service->update([
            'ppn_rate' => $validated['ppnRate'],
            'service_fee_rate' => $validated['serviceFeeRate'],
            'platform_fee_flat' => $validated['platformFeeFlat'],
            'min_order_amount' => $validated['minOrderAmount'],
        ], $actor);

        session()->flash('status', 'Tarif & pengaturan nasional berhasil disimpan.');
    }
};
?>

<div class="space-y-6">
    @if (session('status'))
        <div class="rounded-lg bg-emerald-100 px-4 py-3 text-sm font-medium text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300">
            {{ session('status') }}
        </div>
    @endif

    <section class="rounded-xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
        <h2 class="text-base font-bold">Tarif &amp; Pengaturan Nasional</h2>
        <p class="mt-1 text-xs text-slate-500">Atur parameter pajak, biaya layanan, dan batas minimum transaksi tingkat pusat.</p>

        <form wire:submit="save" class="mt-4 space-y-4">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <div>
                    <x-input name="ppnRate" label="Tarif PPN Nasional (%)" type="number" step="0.01" wire:model="ppnRate" required />
                    @error('ppnRate') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <x-input name="serviceFeeRate" label="Biaya Layanan (%)" type="number" step="0.01" wire:model="serviceFeeRate" required />
                    @error('serviceFeeRate') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <x-input name="platformFeeFlat" label="Biaya Platform Tetap (Rp)" type="number" wire:model="platformFeeFlat" required />
                    @error('platformFeeFlat') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <x-input name="minOrderAmount" label="Minimum Transaksi (Rp)" type="number" wire:model="minOrderAmount" required />
                    @error('minOrderAmount') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="flex justify-end">
                <x-button type="submit">Simpan Pengaturan</x-button>
            </div>
        </form>
    </section>
</div>