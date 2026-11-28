<?php

use App\Models\Customer;
use App\Modules\Ordering\Services\CartService;
use App\Modules\Ordering\Services\CheckoutService;
use App\Modules\Payments\Exceptions\PaymentException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public string $notes = '';

    public function booted(): void
    {
        abort_unless(Auth::guard('customer')->user() instanceof Customer, 403);
    }

    public function submitCheckout(): void
    {
        $this->resetErrorBag();

        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        try {
            $order = app(CheckoutService::class)->checkout($customer, $this->notes);

            $this->redirectRoute('customer.orders.qris', ['order' => $order->id]);
        } catch (ValidationException $e) {
            $this->addError('checkout', collect($e->errors())->flatten()->first() ?? 'Gagal memproses checkout.');
            unset($this->cart);
        } catch (PaymentException $e) {
            $this->addError('checkout', $e->getMessage());
        }
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function cart(): array
    {
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        return app(CartService::class)->summary($customer);
    }
};
?>

@php
    $summary = $this->cart;
    $koperasi = $summary['koperasi'];
    $items = $summary['items'];
@endphp

<div class="space-y-5">
    @error('checkout')
        <div class="rounded-xl bg-red-100 px-4 py-3 text-sm font-medium text-red-800 dark:bg-red-900/40 dark:text-red-300" role="alert">
            {{ $message }}
        </div>
    @enderror

    @if (! $koperasi || $items->isEmpty())
        <section class="rounded-2xl border border-slate-200 bg-white p-8 text-center dark:border-slate-800 dark:bg-slate-900">
            <x-empty-state
                title="Tidak ada item untuk di-checkout"
                description="Keranjang belanja Anda kosong. Silakan pilih produk dari katalog koperasi terlebih dahulu."
            />
            <div class="mt-5">
                <a
                    href="{{ route('customer.landing') }}"
                    class="inline-flex min-h-11 items-center rounded-lg bg-slate-900 px-5 text-sm font-semibold text-white hover:bg-slate-700 dark:bg-white dark:text-slate-900"
                >
                    Kembali ke Daftar Koperasi
                </a>
            </div>
        </section>
    @else
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            <section class="space-y-4 rounded-2xl border border-slate-200 bg-white p-5 lg:col-span-2 dark:border-slate-800 dark:bg-slate-900">
                <div class="border-b border-slate-200 pb-3 dark:border-slate-800">
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Konfirmasi Pesanan</p>
                    <h1 class="text-lg font-bold">{{ $koperasi->name }}</h1>
                    <p class="text-xs text-slate-500">{{ $koperasi->address }}</p>
                </div>

                <div class="divide-y divide-slate-200 dark:divide-slate-800">
                    @foreach ($items as $item)
                        <div class="flex items-center justify-between gap-3 py-3 text-sm">
                            <div>
                                <p class="font-bold">{{ $item['name'] }}</p>
                                <p class="text-xs text-slate-500">
                                    {{ $item['quantity'] }} {{ $item['unit'] }} × Rp {{ number_format($item['price'], 0, ',', '.') }}
                                </p>
                            </div>
                            <p class="font-bold">Rp {{ number_format($item['subtotal'], 0, ',', '.') }}</p>
                        </div>
                    @endforeach
                </div>

                <div class="pt-2">
                    <x-input
                        name="notes"
                        label="Catatan Pengambilan (Opsional)"
                        wire:model="notes"
                        placeholder="Contoh: Diambil siang hari setelah apel…"
                    />
                </div>
            </section>

            <aside class="h-fit space-y-4 rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                <h2 class="text-base font-bold">Rincian Tagihan QRIS</h2>

                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between">
                        <dt class="text-slate-500">Subtotal Produk</dt>
                        <dd class="font-semibold">Rp {{ number_format($summary['subtotal'], 0, ',', '.') }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-slate-500">PPN ({{ rtrim(rtrim(number_format($summary['tax_rate'], 2, '.', ''), '0'), '.') ?: '0' }}%)</dt>
                        <dd class="font-semibold">Rp {{ number_format($summary['total_tax'], 0, ',', '.') }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-slate-500">Biaya Layanan</dt>
                        <dd class="font-semibold">Rp {{ number_format($summary['total_fee'], 0, ',', '.') }}</dd>
                    </div>
                    <div class="flex justify-between border-t border-slate-200 pt-2 text-base font-extrabold dark:border-slate-800">
                        <dt>Total Bayar</dt>
                        <dd>Rp {{ number_format($summary['grand_total'], 0, ',', '.') }}</dd>
                    </div>
                </dl>

                <button
                    type="button"
                    wire:click="submitCheckout"
                    wire:loading.attr="disabled"
                    @disabled($summary['has_unavailable_items'])
                    class="flex min-h-11 w-full items-center justify-center rounded-lg bg-slate-900 px-4 text-sm font-semibold text-white transition hover:bg-slate-700 disabled:cursor-not-allowed disabled:opacity-40 dark:bg-white dark:text-slate-900"
                >
                    Buat Pesanan &amp; Tampilkan QRIS
                </button>
            </aside>
        </div>
    @endif
</div>