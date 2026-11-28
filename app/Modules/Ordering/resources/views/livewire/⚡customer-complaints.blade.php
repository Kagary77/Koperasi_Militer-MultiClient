<?php

use App\Models\Complaint;
use App\Models\Customer;
use App\Models\Order;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\WithFileUploads;

new class extends Component
{
    use WithFileUploads;

    #[Validate('required|string|in:product_quality,service,payment,other')]
    public string $category = 'product_quality';

    public ?int $orderId = null;

    #[Validate('required|string|max:150')]
    public string $subject = '';

    #[Validate('required|string|max:2000')]
    public string $description = '';

    /** @var mixed */
    public $attachment = null;

    public ?string $feedback = null;

    public function booted(): void
    {
        abort_unless(Auth::guard('customer')->user() instanceof Customer, 403);
    }

    public function mount(?int $orderId = null): void
    {
        if ($orderId !== null) {
            /** @var Customer $customer */
            $customer = Auth::guard('customer')->user();

            $owned = Order::query()
                ->withoutGlobalScope('koperasi')
                ->where('customer_id', $customer->id)
                ->where('id', $orderId)
                ->exists();

            if ($owned) {
                $this->orderId = $orderId;
            }
        }
    }

    public function submitComplaint(): void
    {
        $this->resetErrorBag();
        $this->feedback = null;

        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        $validated = $this->validate([
            'category' => ['required', 'string', Rule::in(['product_quality', 'service', 'payment', 'other'])],
            'orderId' => ['nullable', 'integer'],
            'subject' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string', 'max:2000'],
            'attachment' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:2048'],
        ]);

        $selectedOrder = null;
        if (! empty($validated['orderId'])) {
            $selectedOrder = Order::query()
                ->withoutGlobalScope('koperasi')
                ->where('customer_id', $customer->id)
                ->find($validated['orderId']);

            if (! $selectedOrder instanceof Order) {
                $this->addError('orderId', 'Pesanan yang dipilih tidak valid untuk akun Anda.');

                return;
            }
        }

        $koperasiId = $selectedOrder
            ? (int) $selectedOrder->koperasi_id
            : (int) (Order::query()
                ->withoutGlobalScope('koperasi')
                ->where('customer_id', $customer->id)
                ->latest('id')
                ->value('koperasi_id')
                ?? \App\Models\Koperasi::query()->where('status', 'active')->value('id'));

        $attachmentPath = null;
        if ($this->attachment !== null) {
            $attachmentPath = $this->attachment->store("complaints/{$koperasiId}", 'public');
        }

        $complaint = new Complaint;
        $complaint->forceFill([
            'koperasi_id' => $koperasiId,
            'customer_id' => $customer->id,
            'order_id' => $selectedOrder?->id,
            'category' => $validated['category'],
            'subject' => trim($validated['subject']),
            'description' => trim($validated['description']),
            'attachment_path' => $attachmentPath,
            'status' => 'open',
            'admin_response' => null,
        ])->save();

        $this->reset(['subject', 'description', 'attachment']);
        unset($this->complaints);
        $this->feedback = 'Pengaduan berhasil dikirim dan akan ditindaklanjuti oleh pihak koperasi.';
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, Order>
     */
    #[Computed]
    public function customerOrders()
    {
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        return Order::query()
            ->withoutGlobalScope('koperasi')
            ->where('customer_id', $customer->id)
            ->latest('id')
            ->get();
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, Complaint>
     */
    #[Computed]
    public function complaints()
    {
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        return Complaint::query()
            ->withoutGlobalScope('koperasi')
            ->with(['koperasi', 'order'])
            ->where('customer_id', $customer->id)
            ->latest('id')
            ->get();
    }
};
?>

<div class="space-y-6">
    @if ($feedback)
        <div class="rounded-xl bg-emerald-100 px-4 py-3 text-sm font-medium text-emerald-900 dark:bg-emerald-900/40 dark:text-emerald-200" role="status">
            {{ $feedback }}
        </div>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        {{-- Form Pengaduan Baru --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-5 lg:col-span-1 dark:border-slate-800 dark:bg-slate-900">
            <h1 class="text-lg font-extrabold">Buat Pengaduan</h1>
            <p class="mt-1 text-xs text-slate-500">Sampaikan kendala produk, layanan, atau pembayaran QRIS kepada koperasi.</p>

            <form wire:submit="submitComplaint" class="mt-4 space-y-4">
                <div class="flex flex-col gap-1">
                    <label for="category" class="text-sm font-medium text-slate-700 dark:text-slate-200">Kategori</label>
                    <select
                        id="category"
                        wire:model="category"
                        class="min-h-11 rounded-lg border border-slate-300 bg-white px-3 text-sm dark:border-slate-600 dark:bg-slate-800"
                    >
                        <option value="product_quality">Kualitas Produk</option>
                        <option value="service">Pelayanan</option>
                        <option value="payment">Pembayaran / QRIS</option>
                        <option value="other">Lainnya</option>
                    </select>
                    @error('category') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
                </div>

                <div class="flex flex-col gap-1">
                    <label for="orderId" class="text-sm font-medium text-slate-700 dark:text-slate-200">Terkait Pesanan (Opsional)</label>
                    <select
                        id="orderId"
                        wire:model="orderId"
                        class="min-h-11 rounded-lg border border-slate-300 bg-white px-3 text-sm dark:border-slate-600 dark:bg-slate-800"
                    >
                        <option value="">-- Tidak terkait pesanan tertentu --</option>
                        @foreach ($this->customerOrders as $order)
                            <option value="{{ $order->id }}">{{ $order->order_number }} (Rp {{ number_format((int) $order->total_amount, 0, ',', '.') }})</option>
                        @endforeach
                    </select>
                    @error('orderId') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
                </div>

                <x-input
                    name="subject"
                    label="Subjek Pengaduan"
                    wire:model="subject"
                    placeholder="Contoh: Kemasan beras bocor"
                />

                <div class="flex flex-col gap-1">
                    <label for="description" class="text-sm font-medium text-slate-700 dark:text-slate-200">Deskripsi Detail</label>
                    <textarea
                        id="description"
                        wire:model="description"
                        rows="4"
                        placeholder="Jelaskan kronologi atau detail pengaduan Anda…"
                        class="rounded-lg border border-slate-300 bg-white p-3 text-sm dark:border-slate-600 dark:bg-slate-800"
                    ></textarea>
                    @error('description') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
                </div>

                <div class="flex flex-col gap-1">
                    <label for="attachment" class="text-sm font-medium text-slate-700 dark:text-slate-200">Lampiran Bukti (JPG/PNG/PDF, maks 2MB)</label>
                    <input
                        id="attachment"
                        type="file"
                        wire:model="attachment"
                        class="text-xs text-slate-600 dark:text-slate-300"
                    />
                    @error('attachment') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
                </div>

                <button
                    type="submit"
                    wire:loading.attr="disabled"
                    class="flex min-h-11 w-full items-center justify-center rounded-lg bg-slate-900 px-4 text-sm font-semibold text-white hover:bg-slate-700 dark:bg-white dark:text-slate-900"
                >
                    Kirim Pengaduan
                </button>
            </form>
        </section>

        {{-- Riwayat Pengaduan --}}
        <section class="space-y-4 lg:col-span-2">
            <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                <h2 class="text-lg font-extrabold">Riwayat Pengaduan Saya</h2>
                <p class="text-xs text-slate-500">Daftar laporan yang telah dikirim beserta status penanganannya.</p>
            </div>

            @forelse ($this->complaints as $complaint)
                <article
                    wire:key="complaint-row-{{ $complaint->id }}"
                    class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900"
                >
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">
                                {{ str_replace('_', ' ', $complaint->category) }}
                                @if ($complaint->order)
                                    • No. Order: {{ $complaint->order->order_number }}
                                @endif
                            </p>
                            <h3 class="mt-0.5 text-base font-bold">{{ $complaint->subject }}</h3>
                        </div>

                        <x-status-badge :status="$complaint->status">{{ strtoupper($complaint->status) }}</x-status-badge>
                    </div>

                    <p class="mt-2 text-sm text-slate-700 dark:text-slate-300">{{ $complaint->description }}</p>

                    @if ($complaint->admin_response)
                        <div class="mt-3 rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs dark:border-slate-800 dark:bg-slate-950">
                            <p class="font-bold text-slate-800 dark:text-slate-200">Tanggapan Pengurus Koperasi:</p>
                            <p class="mt-1 text-slate-600 dark:text-slate-400">{{ $complaint->admin_response }}</p>
                        </div>
                    @endif
                </article>
            @empty
                <div class="rounded-2xl border border-slate-200 bg-white p-8 text-center dark:border-slate-800 dark:bg-slate-900">
                    <x-empty-state
                        title="Belum ada pengaduan"
                        description="Anda belum pernah mengirimkan pengaduan."
                    />
                </div>
            @endforelse
        </section>
    </div>
</div>