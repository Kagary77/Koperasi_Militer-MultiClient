<?php

/**
 * ============================================================================
 * KOMPONEN LIVEWIRE: MANAJEMEN PENGADUAN PELANGGAN (`ordering::complaint-manager`)
 * ============================================================================
 * Fungsi:
 *   Antarmuka minimalis khusus Admin Koperasi untuk meninjau & menanggapi tiket
 *   pengaduan pelanggan (`UC-17`), lengkap dengan pratinjau bukti foto WebP,
 *   nomor pesanan terkait, serta pengiriman notifikasi Email + in-app otomatis.
 *
 * Korelasi:
 *   - Layanan domain : `App\Modules\Ordering\Services\ComplaintService`.
 *   - Tabel DB       : `complaints`, `customers`, `orders` (bebas N+1).
 * ============================================================================
 */

use App\Models\Complaint;
use App\Models\Koperasi;
use App\Models\User;
use App\Modules\Ordering\Exceptions\OrderingException;
use App\Modules\Ordering\Services\ComplaintService;
use App\Support\Tenancy\KoperasiContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public int $koperasiId = 0;

    public string $statusFilter = 'open';

    /** @var array<int, string> */
    public array $responses = [];

    /** @var array<int, string> */
    public array $targetStatuses = [];

    public function mount(int $koperasiId): void
    {
        $this->koperasiId = $koperasiId;
    }

    /**
     * Penjaga otorisasi khusus Admin Koperasi & pemulihan `KoperasiContext`.
     */
    public function booted(): void
    {
        $user = Auth::guard('web')->user();

        abort_unless(
            $user instanceof User
            && $user->isAdminKoperasi()
            && (int) $user->koperasi_id === $this->koperasiId,
            403,
        );

        app(KoperasiContext::class)->set(Koperasi::query()->findOrFail($this->koperasiId));
    }

    /** @return Collection<int, Complaint> */
    #[Computed]
    public function complaints(): Collection
    {
        return Complaint::query()
            ->with(['customer:id,name,email,phone', 'order:id,order_number,status'])
            ->when(
                in_array($this->statusFilter, ['open', 'processing', 'resolved', 'rejected'], true),
                fn ($q) => $q->where('status', $this->statusFilter),
            )
            ->latest('id')
            ->limit(30)
            ->get();
    }

    public function submitResponse(int $complaintId): void
    {
        $this->resetErrorBag('complaintAction');

        $complaint = Complaint::query()->findOrFail($complaintId);
        $koperasi = app(KoperasiContext::class)->koperasi();
        /** @var User $admin */
        $admin = Auth::guard('web')->user();

        $status = $this->targetStatuses[$complaintId] ?? 'resolved';
        $message = $this->responses[$complaintId] ?? '';

        try {
            app(ComplaintService::class)->respond($koperasi, $complaint, $admin, $status, $message);
            unset($this->responses[$complaintId], $this->targetStatuses[$complaintId], $this->complaints);
            session()->flash('status', "Tanggapan untuk \"{$complaint->subject}\" terkirim.");
        } catch (OrderingException $e) {
            $this->addError('complaintAction', $e->getMessage());
        }
    }
};
?>

@php
    $tz = (string) config('app.display_timezone', 'Asia/Jakarta');
    $tabs = [
        'open' => 'Baru',
        'processing' => 'Diproses',
        'resolved' => 'Selesai',
        'rejected' => 'Ditolak',
        'all' => 'Semua',
    ];
@endphp

<div class="space-y-5">
    @if (session('status'))
        <div class="flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-900/60 dark:bg-emerald-950/40 dark:text-emerald-300">
            <span class="size-2 shrink-0 rounded-full bg-emerald-500"></span>
            <span>{{ session('status') }}</span>
        </div>
    @endif

    @error('complaintAction')
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-300" role="alert">
            {{ $message }}
        </div>
    @enderror

    {{-- Filter Status Tiket --}}
    <section class="flex flex-wrap gap-1.5">
        @foreach ($tabs as $key => $label)
            <button
                type="button"
                wire:click="$set('statusFilter', '{{ $key }}')"
                @class([
                    'min-h-10 rounded-xl px-3.5 text-xs font-semibold transition',
                    'bg-brand-900 text-white shadow-2xs dark:bg-brand-500 dark:text-brand-950' => $statusFilter === $key,
                    'border border-slate-200 bg-white text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300' => $statusFilter !== $key,
                ])
            >
                {{ $label }}
            </button>
        @endforeach
    </section>

    {{-- Daftar Kartu Tiket Pengaduan --}}
    <section class="space-y-3.5">
        @forelse ($this->complaints as $complaint)
            @php
                [$badgeStatus, $statusLabel] = match ($complaint->status) {
                    'open' => ['pending', 'Baru'],
                    'processing' => ['pending', 'Diproses'],
                    'resolved' => ['active', 'Selesai'],
                    'rejected' => ['inactive', 'Ditolak'],
                    default => ['default', strtoupper((string) $complaint->status)],
                };

                $categoryLabel = match ($complaint->category) {
                    'product_quality' => 'Produk',
                    'service' => 'Loket',
                    'payment' => 'QRIS',
                    default => 'Lainnya',
                };

                $attachmentUrl = $complaint->attachment_path
                    ? Storage::disk('public')->url($complaint->attachment_path)
                    : null;
            @endphp

            <article wire:key="cmp-{{ $complaint->id }}" class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="text-sm font-bold text-slate-900 dark:text-white">{{ $complaint->subject }}</h3>
                            <x-status-badge :status="$badgeStatus">{{ $statusLabel }}</x-status-badge>
                            <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                                {{ $categoryLabel }}
                            </span>
                        </div>
                        <p class="mt-1 text-xs text-slate-500">
                            <strong class="text-slate-800 dark:text-slate-200">{{ $complaint->customer?->name ?? 'Anggota' }}</strong>
                            @if ($complaint->customer?->email)
                                · <span class="font-mono text-[11px]">{{ $complaint->customer->email }}</span>
                            @endif
                            @if ($complaint->order)
                                · <span class="font-mono font-semibold text-brand-800 dark:text-brand-400">{{ $complaint->order->order_number }}</span>
                            @endif
                            · <span class="font-mono text-[11px]">{{ optional($complaint->created_at)?->setTimezone($tz)->format('d/m H:i') }} WIB</span>
                        </p>
                    </div>
                </div>

                <p class="mt-3 whitespace-pre-line text-sm text-slate-700 dark:text-slate-300">{{ $complaint->description }}</p>

                @if ($attachmentUrl)
                    <div class="mt-3">
                        <a
                            href="{{ $attachmentUrl }}"
                            target="_blank"
                            class="inline-flex items-center gap-3 rounded-xl border border-slate-200 bg-canvas p-2 transition hover:border-brand-400 dark:border-slate-700 dark:bg-slate-800"
                        >
                            <img src="{{ $attachmentUrl }}" alt="Bukti {{ $complaint->subject }}" loading="lazy" class="size-14 rounded-lg object-cover" />
                            <span class="pe-2 text-xs font-semibold text-brand-800 dark:text-brand-400">Lihat Bukti ↗</span>
                        </a>
                    </div>
                @endif

                @if ($complaint->admin_response)
                    <div class="mt-3 rounded-xl bg-emerald-50/70 px-3.5 py-2.5 text-xs text-emerald-900 dark:bg-emerald-950/30 dark:text-emerald-200">
                        <p class="font-bold">Tanggapan Admin</p>
                        <p class="mt-0.5 whitespace-pre-line">{{ $complaint->admin_response }}</p>
                    </div>
                @endif

                @if (! in_array($complaint->status, ['resolved', 'rejected'], true))
                    <form wire:submit="submitResponse({{ $complaint->id }})" class="mt-4 space-y-3 border-t border-slate-100 pt-4 dark:border-slate-800">
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div class="flex flex-col gap-1.5">
                                <label for="status-{{ $complaint->id }}" class="text-xs font-semibold text-slate-600 dark:text-slate-300">Status</label>
                                <select
                                    id="status-{{ $complaint->id }}"
                                    wire:model="targetStatuses.{{ $complaint->id }}"
                                    class="min-h-11 rounded-xl border border-slate-200 bg-white px-3.5 text-sm dark:border-slate-700 dark:bg-slate-900"
                                >
                                    <option value="resolved">Selesai</option>
                                    <option value="processing">Diproses</option>
                                    <option value="rejected">Ditolak</option>
                                </select>
                            </div>
                            <div class="sm:col-span-2">
                                <x-input
                                    name="response-{{ $complaint->id }}"
                                    label="Tanggapan Admin"
                                    wire:model="responses.{{ $complaint->id }}"
                                    placeholder="Tulis solusi atau tindak lanjut…"
                                    required
                                />
                            </div>
                        </div>
                        <div class="flex justify-end">
                            <x-button type="submit">Kirim Tanggapan</x-button>
                        </div>
                    </form>
                @endif
            </article>
        @empty
            <x-empty-state title="Tidak ada pengaduan" description="Belum ada tiket pada filter status ini." />
        @endforelse
    </section>
</div>