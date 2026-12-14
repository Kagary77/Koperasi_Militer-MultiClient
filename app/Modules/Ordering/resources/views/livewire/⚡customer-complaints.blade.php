<?php

/**
 * ============================================================================
 * KOMPONEN LIVEWIRE: PENGADUAN PELANGGAN (`ordering::customer-complaints`)
 * ============================================================================
 * Fungsi:
 *   Antarmuka layanan purnajual khusus anggota/pelanggan:
 *   1. Form kirim pengaduan baru (pilih unit koperasi atau tautkan langsung ke
 *      nomor pesanan pelanggan, pilih kategori, tulis subjek & deskripsi, serta
 *      unggah foto bukti opsional maks. 3 MB yang otomatis dikompresi ke WebP).
 *   2. Daftar riwayat tiket pengaduan milik pelanggan beserta status terbaru,
 *      pratinjau lampiran, dan tanggapan resmi dari Admin Koperasi.
 *
 * Korelasi:
 *   - Layanan domain : `App\Modules\Ordering\Services\CustomerComplaintService`
 *   - Tautan masuk   : Mendukung query `?order=ORD-...` dari halaman detail pesanan
 *                      (`ordering::customer-order-detail`) untuk pra-pilih pesanan.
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

    public string $koperasiId = '';

    public string $orderId = '';

    public string $category = 'product_quality';

    public string $subject = '';

    public string $description = '';

    /** @var mixed */
    public $attachment = null;

    public string $statusFilter = '';

    /**
     * Jika pelanggan datang dari halaman detail pesanan (`?order=ORD-...`),
     * otomatis pilih pesanan dan unit koperasi terkait.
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

    /**
     * Saat pelanggan memilih pesanan tertentu, otomatis sinkronkan unit koperasi tujuan.
     */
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

    /**
     * Daftar unit koperasi aktif untuk pilihan pengaduan layanan umum.
     *
     * @return Collection<int, Koperasi>
     */
    #[Computed]
    public function koperasis(): Collection
    {
        return Koperasi::query()
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /**
     * Daftar 20 pesanan terbaru milik pelanggan (untuk ditautkan ke pengaduan secara opsional).
     *
     * @return Collection<int, Order>
     */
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

    /**
     * Daftar riwayat pengaduan milik pelanggan saat ini beserta tanggapan Admin Koperasi.
     *
     * @return LengthAwarePaginator<int, Complaint>
     */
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

    /**
     * Memvalidasi formulir dan mengirim pengaduan baru melalui `CustomerComplaintService`.
     */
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
            unset($this->complaints);
            $this->resetPage();
            session()->flash('status', 'Pengaduan Anda berhasil dikirim. Tanggapan Admin Koperasi akan diinformasikan melalui surel dan halaman ini.');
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
    <div>
        <h1 class="text-2xl font-extrabold text-slate-900 dark:text-white">Pengaduan &amp; Layanan Pelanggan</h1>
        <p class="mt-0.5 text-sm text-slate-500">Sampaikan kendala produk, pelayanan loket, atau pembayaran QRIS kepada Admin Koperasi terkait.</p>
    </div>

    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300">
            {{ session('status') }}
        </div>
    @endif

    @error('complaint')
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-800 dark:border-red-800 dark:bg-red-950/40 dark:text-red-300" role="alert">
            {{ $message }}
        </div>
    @enderror

    {{-- Form Pengajuan Pengaduan Baru --}}
    <section class="rounded-2xl border border-slate-200 bg-white p-5 sm:p-6 dark:border-slate-800 dark:bg-slate-900">
        <h2 class="text-base font-bold text-slate-900 dark:text-white">Buat Tiket Pengaduan Baru</h2>
        <p class="mt-0.5 text-xs text-slate-500">Anda dapat menautkan pengaduan ke nomor pesanan tertentu agar Admin Koperasi lebih cepat memeriksa riwayat transaksi.</p>

        <form wire:submit="submitComplaint" class="mt-5 space-y-4">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <div>
                    <label for="orderId" class="mb-1 block text-sm font-medium text-slate-700 dark:text-slate-200">
                        Tautkan ke Pesanan (Opsional)
                    </label>
                    <select
                        id="orderId"
                        wire:model.live="orderId"
                        class="min-h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm focus:border-slate-900 focus:outline-none dark:border-slate-700 dark:bg-slate-800"
                    >
                        <option value="">— Pengaduan Umum (Tidak Terikat Pesanan) —</option>
                        @foreach ($this->customerOrders as $order)
                            <option value="{{ $order->id }}">
                                {{ $order->order_number }} — {{ $order->koperasi?->name }} ({{ strtoupper((string) $order->status) }})
                            </option>
                        @endforeach
                    </select>
                    @error('orderId') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="koperasiId" class="mb-1 block text-sm font-medium text-slate-700 dark:text-slate-200">
                        Unit Koperasi Tujuan
                    </label>
                    <select
                        id="koperasiId"
                        wire:model="koperasiId"
                        @disabled($orderId !== '')
                        class="min-h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm focus:border-slate-900 focus:outline-none disabled:bg-slate-100 dark:border-slate-700 dark:bg-slate-800 dark:disabled:bg-slate-800/60"
                    >
                        <option value="">Pilih Unit Koperasi…</option>
                        @foreach ($this->koperasis as $kop)
                            <option value="{{ $kop->id }}">{{ $kop->name }}</option>
                        @endforeach
                    </select>
                    @error('koperasiId') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                <div>
                    <label for="category" class="mb-1 block text-sm font-medium text-slate-700 dark:text-slate-200">
                        Kategori Pengaduan
                    </label>
                    <select
                        id="category"
                        wire:model="category"
                        class="min-h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm focus:border-slate-900 focus:outline-none dark:border-slate-700 dark:bg-slate-800"
                    >
                        @foreach ($categoryLabels as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('category') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>

                <div class="md:col-span-2">
                    <x-input
                        name="subject"
                        label="Subjek Singkat Pengaduan"
                        wire:model="subject"
                        placeholder="Mis. Kemasan minyak goreng bocor saat diterima"
                        required
                    />
                    @error('subject') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
            </div>

            <div>
                <label for="description" class="mb-1 block text-sm font-medium text-slate-700 dark:text-slate-200">
                    Uraian Lengkap Kejadian
                </label>
                <textarea
                    id="description"
                    wire:model="description"
                    rows="4"
                    placeholder="Jelaskan kronologi, nama produk, atau detail kendala yang Anda alami…"
                    required
                    class="w-full rounded-lg border border-slate-300 bg-white p-3 text-sm focus:border-slate-900 focus:outline-none dark:border-slate-700 dark:bg-slate-800"
                ></textarea>
                @error('description') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="attachment" class="mb-1 block text-sm font-medium text-slate-700 dark:text-slate-200">
                    Foto Bukti Lampiran (Opsional — JPG/PNG/WebP, maks. 3 MB)
                </label>
                <input
                    id="attachment"
                    type="file"
                    wire:model="attachment"
                    accept="image/jpeg,image/png,image/webp"
                    class="block w-full rounded-lg border border-slate-300 bg-white p-2 text-xs text-slate-600 file:me-3 file:rounded-md file:border-0 file:bg-slate-900 file:px-3 file:py-2 file:text-xs file:font-semibold file:text-white dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300 dark:file:bg-white dark:file:text-slate-900"
                />
                @error('attachment') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            <div class="flex justify-end">
                <x-button type="submit" wire:loading.attr="disabled" wire:target="submitComplaint,attachment">
                    <span wire:loading.remove wire:target="submitComplaint">Kirim Pengaduan</span>
                    <span wire:loading wire:target="submitComplaint">Mengirim Pengaduan…</span>
                </x-button>
            </div>
        </form>
    </section>

    {{-- Daftar Riwayat Pengaduan & Tanggapan Admin Koperasi --}}
    <section class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-lg font-bold text-slate-900 dark:text-white">Riwayat Pengaduan Saya</h2>

            <select
                wire:model.live="statusFilter"
                class="min-h-11 rounded-lg border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-800"
            >
                <option value="">Semua Status Tiket</option>
                <option value="open">Terbuka (Menunggu)</option>
                <option value="processing">Sedang Ditindaklanjuti</option>
                <option value="resolved">Terselesaikan</option>
                <option value="rejected">Ditolak</option>
            </select>
        </div>

        <div class="space-y-3">
            @forelse ($this->complaints as $complaint)
                @php
                    [$badgeStatus, $statusText] = match ($complaint->status) {
                        'open' => ['pending', 'MENUNGGU'],
                        'processing' => ['pending', 'DITINDAKLANJUTI'],
                        'resolved' => ['active', 'SELESAI'],
                        'rejected' => ['inactive', 'DITOLAK'],
                        default => ['default', strtoupper((string) $complaint->status)],
                    };
                    $attachmentUrl = $complaint->attachment_path
                        ? Storage::disk('public')->url($complaint->attachment_path)
                        : null;
                @endphp

                <article wire:key="cust-comp-{{ $complaint->id }}" class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-bold text-slate-700 dark:bg-slate-800 dark:text-slate-300">
                                    {{ $categoryLabels[$complaint->category] ?? $complaint->category }}
                                </span>
                                <x-status-badge :status="$badgeStatus">{{ $statusText }}</x-status-badge>
                                @if ($complaint->order)
                                    <a
                                        href="{{ route('customer.orders.show', ['orderNumber' => $complaint->order->order_number]) }}"
                                        class="font-mono text-xs font-semibold text-slate-600 underline hover:text-slate-900 dark:text-slate-400"
                                    >
                                        {{ $complaint->order->order_number }}
                                    </a>
                                @endif
                            </div>

                            <h3 class="mt-2 text-base font-bold text-slate-900 dark:text-white">{{ $complaint->subject }}</h3>
                            <p class="mt-0.5 text-xs text-slate-500">
                                {{ $complaint->koperasi?->name }} ·
                                {{ optional($complaint->created_at)?->setTimezone($tz)->format('d M Y, H:i') }} WIB
                            </p>
                        </div>
                    </div>

                    <p class="mt-3 whitespace-pre-line text-sm text-slate-700 dark:text-slate-300">{{ $complaint->description }}</p>

                    @if ($attachmentUrl)
                        <div class="mt-3">
                            <a href="{{ $attachmentUrl }}" target="_blank" class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 underline hover:text-slate-900 dark:text-slate-300">
                                Lihat Foto Bukti Lampiran ↗
                            </a>
                        </div>
                    @endif

                    @if ($complaint->admin_response)
                        <div class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 p-4 dark:border-emerald-800 dark:bg-emerald-950/30">
                            <p class="text-xs font-bold uppercase tracking-wider text-emerald-800 dark:text-emerald-300">
                                Tanggapan Resmi Admin {{ $complaint->koperasi?->name }}
                            </p>
                            <p class="mt-1 whitespace-pre-line text-sm text-emerald-900 dark:text-emerald-200">
                                {{ $complaint->admin_response }}
                            </p>
                        </div>
                    @endif
                </article>
            @empty
                <div class="rounded-2xl border border-slate-200 bg-white p-8 dark:border-slate-800 dark:bg-slate-900">
                    <x-empty-state
                        title="Belum ada pengaduan"
                        description="Anda belum pernah mengajukan tiket pengaduan yang sesuai dengan filter saat ini."
                    />
                </div>
            @endforelse
        </div>

        @if ($this->complaints->hasPages())
            <div>
                {{ $this->complaints->links() }}
            </div>
        @endif
    </section>
</div>