<?php

use App\Models\Customer;
use App\Modules\Ordering\Services\CartService;
use App\Modules\Ordering\Services\CheckoutService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public string $notes = '';
    public ?string $errorMessage = null;

    public function booted(): void
    {
        abort_unless(Auth::guard('customer')->user() instanceof Customer, 403);
    }

    #[Computed]
    public function summary(): array
    {
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        return app(CartService::class)->summary($customer);
    }

    public function submitCheckout(CheckoutService $checkoutService)
    {
        $this->resetErrorBag();
        $this->errorMessage = null;

        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        try {
            $order = $checkoutService->checkout($customer, $this->notes);

            return $this->redirectRoute('customer.orders.qris', ['order' => $order->id], navigate: true);
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? 'Validasi checkout gagal.';

            return null;
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();

            return null;
        }
    }
};
?>

<div class="max-w-4xl mx-auto p-6 space-y-6">
    @php
        $summary = $this->summary;
        $koperasi = $summary['koperasi'] ?? null;
        $items = $summary['items'] ?? collect();
    @endphp

    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">Checkout Pesanan</h1>
            @if ($koperasi)
                <p class="text-sm text-slate-600">Koperasi: {{ $koperasi->name }}</p>
            @endif
        </div>
        <a href="{{ route('customer.cart.index') }}" class="text-sm text-slate-600 hover:underline">
            Kembali ke Keranjang
        </a>
    </div>

    @if ($errorMessage)
        <div class="p-4 rounded-lg bg-red-50 border border-red-200 text-red-700 text-sm">
            {{ $errorMessage }}
        </div>
    @endif

    @if ($items->isEmpty())
        <div class="p-6 rounded-xl border border-slate-200 bg-white text-center space-y-3">
            <p class="text-slate-600">Keranjang Anda masih kosong.</p>
            <a href="{{ route('customer.landing') }}" class="inline-block px-4 py-2 rounded-lg bg-slate-900 text-white text-sm">
                Pilih Koperasi
            </a>
        </div>
    @else
        <div class="rounded-xl border border-slate-200 bg-white divide-y divide-slate-100">
            @foreach ($items as $item)
                <div class="p-4 flex items-center justify-between gap-4">
                    <div class="flex items-center gap-3">
                        @if (!empty($item['image_url']))
                            <img src="{{ $item['image_url'] }}" alt="{{ $item['name'] }}" class="w-14 h-14 rounded-lg object-cover border border-slate-200">
                        @endif
                        <div>
                            <div class="font-medium text-slate-900">{{ $item['name'] }}</div>
                            <div class="text-xs text-slate-500">
                                {{ $item['quantity'] }} {{ $item['unit'] }} x Rp {{ number_format($item['price'], 0, ',', '.') }}
                            </div>
                        </div>
                    </div>
                    <div class="font-semibold text-slate-900">
                        Rp {{ number_format($item['subtotal'], 0, ',', '.') }}
                    </div>
                </div>
            @endforeach
        </div>

        <div class="rounded-xl border border-slate-200 bg-white p-5 space-y-4">
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Catatan Pesanan (Opsional)</label>
                <textarea wire:model="notes" rows="2" class="w-full rounded-lg border-slate-300 text-sm" placeholder="Catatan untuk penjual..."></textarea>
            </div>

            <div class="space-y-1 text-sm border-t border-slate-100 pt-3">
                <div class="flex justify-between">
                    <span class="text-slate-600">Subtotal</span>
                    <span>Rp {{ number_format($summary['subtotal'], 0, ',', '.') }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-600">Pajak ({{ $summary['tax_rate'] }}%)</span>
                    <span>Rp {{ number_format($summary['total_tax'], 0, ',', '.') }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-600">Biaya Layanan</span>
                    <span>Rp {{ number_format($summary['total_fee'], 0, ',', '.') }}</span>
                </div>
                <div class="flex justify-between font-bold text-base text-slate-900 pt-2 border-t border-slate-100">
                    <span>Total Bayar</span>
                    <span>Rp {{ number_format($summary['grand_total'], 0, ',', '.') }}</span>
                </div>
            </div>

            <button
                type="button"
                wire:click="submitCheckout"
                wire:loading.attr="disabled"
                class="w-full py-3 px-4 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-semibold text-sm"
            >
                Buat Pesanan &amp; Bayar QRIS
            </button>
        </div>
    @endif
</div>