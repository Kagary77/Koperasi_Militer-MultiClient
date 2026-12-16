{{--
============================================================================
HALAMAN KOTAK MASUK NOTIFIKASI PELANGGAN (SIKOPMAS)
============================================================================
Fungsi:
  Menampilkan notifikasi in-app persisten dari tabel `notifications` (status
  pesanan, tanggapan pengaduan, & penyesuaian keranjang) dengan aksi tandai dibaca.

Korelasi:
  - Controller : `App\Http\Controllers\Customer\CustomerAccountController@notifications`
  - Rute aksi  : `customer.notifications.read-all` & `customer.notifications.read`
============================================================================
--}}

@php
    $tz = (string) config('app.display_timezone', 'Asia/Jakarta');
@endphp

<x-layouts.customer title="Notifikasi">
    <div class="mx-auto max-w-3xl space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-extrabold tracking-tight text-slate-900 sm:text-2xl dark:text-white">Notifikasi</h1>
                <p class="mt-0.5 font-mono text-xs text-slate-400">{{ $customer->email }}</p>
            </div>

            @if ($customer->unreadNotifications()->exists())
                <form method="POST" action="{{ route('customer.notifications.read-all') }}">
                    @csrf
                    <x-button type="submit" variant="secondary" class="min-h-10 text-xs">Tandai Semua Dibaca</x-button>
                </form>
            @endif
        </div>

        <section class="divide-y divide-slate-100 overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-2xs dark:divide-slate-800 dark:border-slate-800 dark:bg-slate-900">
            @forelse ($notifications as $notification)
                @php
                    $data = is_array($notification->data) ? $notification->data : [];
                    $isUnread = $notification->read_at === null;
                    $type = (string) ($data['type'] ?? 'info');
                    $typeLabel = match ($type) {
                        'order_status_changed' => 'Pesanan',
                        'complaint_responded' => 'Pengaduan',
                        'cart_item_removed' => 'Keranjang',
                        default => 'Info',
                    };
                @endphp

                <div @class([
                    'flex flex-col justify-between gap-3 p-4 sm:flex-row sm:items-start',
                    'bg-brand-50/50 dark:bg-brand-950/20' => $isUnread,
                ])>
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                                {{ $typeLabel }}
                            </span>
                            @if ($isUnread)
                                <x-status-badge status="active">Baru</x-status-badge>
                            @endif
                            <span class="font-mono text-[11px] text-slate-400 tabular-nums">
                                {{ optional($notification->created_at)?->setTimezone($tz)->format('d M Y, H:i') }} WIB
                            </span>
                        </div>

                        <p class="text-sm text-slate-800 dark:text-slate-200">
                            {{ (string) ($data['message'] ?? 'Anda memiliki pembaruan baru dari koperasi.') }}
                        </p>
                    </div>

                    @if ($isUnread)
                        <form method="POST" action="{{ route('customer.notifications.read', ['notificationId' => $notification->id]) }}" class="shrink-0">
                            @csrf
                            <button
                                type="submit"
                                class="min-h-9 rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                            >
                                Dibaca
                            </button>
                        </form>
                    @endif
                </div>
            @empty
                <div class="p-6">
                    <x-empty-state title="Belum ada notifikasi" description="Pembaruan pesanan, QRIS, dan pengaduan akan tampil di sini." />
                </div>
            @endforelse
        </section>

        @if ($notifications->hasPages())
            <div>
                {{ $notifications->links() }}
            </div>
        @endif
    </div>
</x-layouts.customer>