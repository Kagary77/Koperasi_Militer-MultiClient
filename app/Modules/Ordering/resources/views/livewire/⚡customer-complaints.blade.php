<?php

/**
 * ============================================================================
 * KOMPONEN LIVEWIRE: PENGADUAN PELANGGAN (`ordering::customer-complaints`)
 * ============================================================================
 * Fungsi:
 *   Antarmuka minimalis layanan purnajual anggota/pelanggan:
 *   1. Form kirim pengaduan bersifat collapsible (`showForm`) — otomatis terbuka
 *      jika dibuka dari detail pesanan (`?order=ORD-...`) atau lewat tombol `+ Aduan`.
 *   2. Daftar riwayat tiket milik pelanggan beserta status, foto bukti WebP,
 *      dan tanggapan resmi Admin Koperasi.
 *
 * Korelasi:
 *   - Layanan domain : `App\Modules\Ordering\Services\CustomerComplaintService`.
 *   - Isolasi data   : Seluruh kueri difilter ketat berdasarkan `customer_id`.
 * ============================================================================
 */

use App\Models\Complaint;
use App\Models\Customer;
use App\Models\Koperasi;
use App\Models\Order;
use App\Modules\Ordering\Exceptions\OrderingException;
use App\Modules\Ordering\Services\CustomerComplaintService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

new class extends Component
{
    use WithFileUploads, WithPagination;

    public bool $showForm = false;

    public string $koperasiId = '';

    public string $orderId = '';

    public string $category = 'product_quality';

    public string $subject = '';

    public string $description = '';

    /** @var mixed */
    public $attachment = null;

    public string $statusFilter = '';

    /**
     * Jika datang dari detail pesanan (`?order=ORD-...`), buka formulir dan pra-pilih pesanan terkait.
     */
    public function mount(string $initialOrderNumber = ''): void
    {
        /** @var Customer|null $customer */
        $customer = Auth::guard('customer')->user();

        if ($customer instanceof Customer && $initialOrderNumber !== '') {
            $order = Order::query()
                ->withoutGlobalScope('koperasi')
                ->where('customer_id', $customer->id)
                ->where('order_number', $initialOrderNumber)
                ->first();

            if ($order instanceof Order) {
                $this->showForm = true;
                $this->orderId = (string) $order->id;
                $this->koperasiId = (string) $order->koperasi_id;
            }
        }
    }

    /**
     * Penjaga otorisasi sisi server di setiap siklus permintaan Livewire.
     */
    public function booted(): void
    {
        $customer = Auth::guard('customer')->user();

        abort_unless(
            $customer instanceof Customer && $customer->isActive() && $customer->hasVerifiedEmail(),
            403,
        );
    }

    public function updatedOrderId(string $value): void
    {
        if ($value === '') {
            return;
        }

        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        $order = Order::query()
            ->withoutGlobalScope('koperasi')
            ->where('customer_id', $customer->id)
            ->find((int) $value);

        if ($order instanceof Order) {
            $this->koperasiId = (string) $order->koperasi_id;
        }
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    /** @return Collection<int, Koperasi> */
    #[Computed]
    public function koperasis(): Collection
    {
        return Koperasi::query()
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /** @return Collection<int, Order> */
    #[Computed]
    public function customerOrders(): Collection
    {
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        return Order::query()
            ->withoutGlobalScope('koperasi')
            ->with('koperasi:id,name')
            ->where('customer_id', $customer->id)
            ->latest('id')
            ->limit(20)
            ->get(['id', 'koperasi_id', 'order_number', 'status', 'created_at']);
    }

    /** @return LengthAwarePaginator<int, Complaint> */
    #[Computed]
    public function complaints(): LengthAwarePaginator
    {
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        return Complaint::query()
            ->withoutGlobalScope('koperasi')
            ->where('customer_id', $customer->id)
            ->with([
                'koperasi:id,name,slug',
                'order' => fn ($q) => $q->withoutGlobalScope('koperasi')->select(['id', 'order_number', 'status']),
            ])
            ->when(
                in_array($this->statusFilter, ['open', 'processing', 'resolved', 'rejected'], true),
                fn ($q) => $q->where('status', $this->statusFilter),
            )
            ->latest('id')
            ->paginate(10);
    }

    public function submitComplaint(CustomerComplaintService $service): void
    {
        $this->resetErrorBag('complaint');

        $validated = $this->validate([
            'koperasiId' => ['required_without:orderId', 'nullable', 'integer', 'exists:koperasis,id'],
            'orderId' => ['nullable', 'integer'],
            'category' => ['required', 'string', Rule::in(array_keys(CustomerComplaintService::CATEGORIES))],
            'subject' => ['required', 'string', 'min:5', 'max:150'],
            'description' => ['required', 'string', 'min:10', 'max:2000'],
            'attachment' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
        ], [], [
            'koperasiId' => 'unit koperasi tujuan',
            'orderId' => 'pesanan terkait',
            'category' => 'kategori pengaduan',
            'subject' => 'subjek pengaduan',
            'description' => 'uraian pengaduan',
            'attachment' => 'foto bukti lampiran',
        ]);

        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        try {
            $service->submit(
                customer: $customer,
                data: [
                    'koperasi_id' => $validated['koperasiId'] ? (int) $validated['koperasiId'] : null,
                    'order_id' => $validated['orderId'] ? (int) $validated['orderId'] : null,
                    'category' => $validated['category'],
                    'subject' => $validated['subject'],
                    'description' => $validated['description'],
                ],
                attachment: $this->attachment,
            );

            $this->reset(['orderId', 'subject', 'description', 'attachment']);
            $this->category = 'product_quality';
            $this->showForm = false;
            unset($this->complaints);
            $this->resetPage();
            session()->flash('status', 'Pengaduan berhasil dikirim.');
        } catch (OrderingException $e) {
            $this->addError('complaint', $e->getMessage());
        }
    }
};
?>

@php
    $tz = (string) config('app.display_timezone', 'Asia/Jakarta');
    $categoryLabels = \App\Modules\Ordering\Services\CustomerComplaintService::CATEGORIES;
@endphp

<div class="space-y-6">
    {{-- Header Ringkas & Tombol Buat Aduan --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-extrabold tracking-tight text-slate-900 sm:text-2xl dark:text-white">Pengaduan</h1>
            <p class="mt-0.5 text-xs text-slate-500">Riwayat tiket &amp; tanggapan koperasi</p>
        </div>

        <x-button type="button" :variant="$showForm ? 'secondary' : 'primary'" wire:click="$toggle('showForm')">
            {{ $showForm ? 'Tutup Form' : '+ Buat Pengaduan' }}
        </x-button>
    </div>

    @if (session('status'))
        <div class="flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-900/60 dark:bg-emerald-950/40 dark:text-emerald-300">
            <span class="size-2 shrink-0 rounded-full bg-emerald-500"></span>
            <span>{{ session('status') }}</span>
        </div>
    @endif

    @error('complaint')
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-300" role="alert">
            {{ $message }}
        </div>
    @enderror

    {{-- Form Pengaduan Baru (Collapsible) --}}
    @if ($showForm)
        <section class="rounded-2xl border border-brand-200 bg-white p-5 shadow-xs sm:p-6 dark:border-brand-800/60 dark:bg-slate-900">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">Tiket Pengaduan Baru</h2>

            <form wire:submit="submitComplaint" class="mt-4 space-y-4">
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div class="flex flex-col gap-1.5">
                        <label for="orderId" class="text-xs font-semibold text-slate-600 dark:text-slate-300">
                            Pesanan Terkait (Opsional)
                        </label>
                        <select
                            id="orderId"
                            wire:model.live="orderId"
                            class="min-h-11 w-full rounded-xl border border-slate-200 bg-white px-3.5 text-sm focus:border-brand-700 focus:outline-none dark:border-slate-700 dark:bg-slate-900"
                        >
                            <option value="">— Pengaduan Umum —</option>
                            @foreach ($this->customerOrders as $order)
                                <option value="{{ $order->id }}">
                                    {{ $order->order_number }} · {{ $order->koperasi?->name }}
                                </option>
                            @endforeach
                        </select>
                        @error('orderId') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex flex-col gap-1.5">
                        <label for="koperasiId" class="text-xs font-semibold text-slate-600 dark:text-slate-300">
                            Unit Koperasi
                        </label>
                        <select
                            id="koperasiId"
                            wire:model="koperasiId"
                            @disabled($orderId !== '')
                            class="min-h-11 w-full rounded-xl border border-slate-200 bg-white px-3.5 text-sm focus:border-brand-700 focus:outline-none disabled:bg-slate-100 dark:border-slate-700 dark:bg-slate-900 dark:disabled:bg-slate-800/60"
                        >
                            <option value="">Pilih koperasi…</option>
                            @foreach ($this->koperasis as $kop)
                                <option value="{{ $kop->id }}">{{ $kop->name }}</option>
                            @endforeach
                        </select>
                        @error('koperasiId') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                    <div class="flex flex-col gap-1.5">
                        <label for="category" class="text-xs font-semibold text-slate-600 dark:text-slate-300">
                            Kategori
                        </label>
                        <select
                            id="category"
                            wire:model="category"
                            class="min-h-11 w-full rounded-xl border border-slate-200 bg-white px-3.5 text-sm focus:border-brand-700 focus:outline-none dark:border-slate-700 dark:bg-slate-900"
                        >
                            @foreach ($categoryLabels as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('category') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div class="md:col-span-2">
                        <x-input
                            name="subject"
                            label="Subjek"
                            wire:model="subject"
                            placeholder="Kemasan produk bocor saat diterima"
                            required
                        />
                        @error('subject') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="flex flex-col gap-1.5">
                    <label for="description" class="text-xs font-semibold text-slate-600 dark:text-slate-300">
                        Uraian
                    </label>
                    <textarea
                        id="description"
                        wire:model="description"
                        rows="3"
                        placeholder="Jelaskan kendala secara singkat dan jelas…"
                        required
                        class="w-full rounded-xl border border-slate-200 bg-white p-3.5 text-sm focus:border-brand-700 focus:outline-none focus:ring-2 focus:ring-brand-900/10 dark:border-slate-700 dark:bg-slate-900"
                    ></textarea>
                    @error('description') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
                </div>

                <div class="flex flex-col gap-1.5">
                    <label for="attachment" class="text-xs font-semibold text-slate-600 dark:text-slate-300">
                        Foto Bukti (Opsional, maks. 3 MB)
                    </label>
                    <input
                        id="attachment"
                        type="file"
                        wire:model="attachment"
                        accept="image/jpeg,image/png,image/webp"
                        class="block w-full rounded-xl border border-slate-200 bg-canvas p-2 text-xs text-slate-600 file:me-3 file:rounded-lg file:border-0 file:bg-brand-900 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-white dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300"
                    />
                    @error('attachment') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
                </div>

                <div class="flex justify-end gap-2">
                    <x-button type="button" variant="secondary" wire:click="$set('showForm', false)">Batal</x-button>
                    <x-button type="submit" wire:loading.attr="disabled" wire:target="submitComplaint,attachment">
                        <span wire:loading.remove wire:target="submitComplaint">Kirim Pengaduan</span>
                        <span wire:loading wire:target="submitComplaint">Mengirim…</span>
                    </x-button>
                </div>
            </form>
        </section>
    @endif

    {{-- Filter Status & Riwayat Pengaduan --}}
    <section class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">Riwayat Tiket</h2>

            <select
                wire:model.live="statusFilter"
                class="min-h-10 rounded-xl border border-slate-200 bg-white px-3.5 text-xs font-medium shadow-2xs dark:border-slate-700 dark:bg-slate-900"
            >
                <option value="">Semua Status</option>
                <option value="open">Menunggu</option>
                <option value="processing">Diproses</option>
                <option value="resolved">Selesai</option>
                <option value="rejected">Ditolak</option>
            </select>
        </div>

        <div class="space-y-3">
            @forelse ($this->complaints as $complaint)
                @php
                    [$badgeStatus, $statusText] = match ($complaint->status) {
                        'open' => ['pending', 'Menunggu'],
                        'processing' => ['pending', 'Diproses'],
                        'resolved' => ['active', 'Selesai'],
                        'rejected' => ['inactive', 'Ditolak'],
                        default => ['default', strtoupper((string) $complaint->status)],
                    };
                    $attachmentUrl = $complaint->attachment_path
                        ? Storage::disk('public')->url($complaint->attachment_path)
                        : null;
                @endphp

                <article wire:key="cust-comp-{{ $complaint->id }}" class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                    <div class="flex flex-wrap items-center gap-2">
                        <x-status-badge :status="$badgeStatus">{{ $statusText }}</x-status-badge>
                        <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                            {{ $categoryLabels[$complaint->category] ?? $complaint->category }}
                        </span>
                        @if ($complaint->order)
                            <a
                                href="{{ route('customer.orders.show', ['orderNumber' => $complaint->order->order_number]) }}"
                                class="font-mono text-xs font-semibold text-brand-800 hover:underline dark:text-brand-400"
                            >
                                {{ $complaint->order->order_number }}
                            </a>
                        @endif
                    </div>

                    <h3 class="mt-2 text-sm font-bold text-slate-900 dark:text-white">{{ $complaint->subject }}</h3>
                    <p class="mt-0.5 text-xs text-slate-400">
                        {{ $complaint->koperasi?->name }} ·
                        <span class="font-mono">{{ optional($complaint->created_at)?->setTimezone($tz)->format('d M Y, H:i') }} WIB</span>
                    </p>

                    <p class="mt-3 whitespace-pre-line text-sm text-slate-700 dark:text-slate-300">{{ $complaint->description }}</p>

                    @if ($attachmentUrl)
                        <div class="mt-3">
                            <a href="{{ $attachmentUrl }}" target="_blank" class="inline-flex items-center gap-2.5 rounded-xl border border-slate-200 bg-canvas p-1.5 pe-3 text-xs font-semibold text-brand-800 hover:border-brand-400 dark:border-slate-700 dark:bg-slate-800 dark:text-brand-400">
                                <img src="{{ $attachmentUrl }}" alt="Bukti" loading="lazy" class="size-10 rounded-lg object-cover" />
                                <span>Lihat Foto Bukti ↗</span>
                            </a>
                        </div>
                    @endif

                    @if ($complaint->admin_response)
                        <div class="mt-4 rounded-xl border border-emerald-200/80 bg-emerald-50/70 p-3.5 dark:border-emerald-900/60 dark:bg-emerald-950/30">
                            <p class="text-[11px] font-bold uppercase tracking-wider text-emerald-800 dark:text-emerald-300">
                                Tanggapan {{ $complaint->koperasi?->name }}
                            </p>
                            <p class="mt-1 whitespace-pre-line text-sm text-emerald-900 dark:text-emerald-200">
                                {{ $complaint->admin_response }}
                            </p>
                        </div>
                    @endif
                </article>
            @empty
                <x-empty-state title="Belum ada pengaduan" description="Klik + Buat Pengaduan jika mengalami kendala pesanan atau layanan." />
            @endforelse
        </div>

        @if ($this->complaints->hasPages())
            <div>
                {{ $this->complaints->links() }}
            </div>
        @endif
    </section>
</div>