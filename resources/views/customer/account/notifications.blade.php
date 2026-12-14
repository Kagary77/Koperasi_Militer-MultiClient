{{--
============================================================================
HALAMAN KOTAK MASUK NOTIFIKASI PELANGGAN (resources/views/customer/account/notifications.blade.php)
============================================================================
Fungsi:
  Menampilkan seluruh notifikasi in-app persisten dari tabel `notifications`
  (pelunasan QRIS, perubahan status pesanan, pembatalan, tanggapan pengaduan,
  serta penghapusan item keranjang saat stok habis) beserta tombol tandai dibaca.

Korelasi:
  - Controller : App\Http\Controllers\Customer\CustomerAccountController@notifications
  - Sumber     : OrderStatusChangedNotification, ComplaintRespondedNotification,
                 dan CartItemRemovedNotification (kanal database + mail).
============================================================================
--}}

<x-layouts.customer title="Notifikasi Saya">
    <div class="mx-auto max-w-3xl space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-extrabold text-slate-900 dark:text-white">Kotak Masuk Notifikasi</h1>
                <p class="mt-0.5 text-xs text-slate-500">Salinan pemberitahuan penting juga dikirimkan otomatis ke surel {{ $customer->email }}.</p>
            </div>

            @if ($customer->unreadNotifications()->exists())
                <form method="POST" action="{{ route('customer.notifications.read-all') }}">
                    @csrf
                    <x-button type="submit" variant="secondary">Tandai Semua Dibaca</x-button>
                </form>
            @endif
        </div>

        <section class="divide-y divide-slate-200 overflow-hidden rounded-2xl border border-slate-200 bg-white dark:divide-slate-800 dark:border-slate-800 dark:bg-slate-900">
            @forelse ($notifications as $notification)
                @php
                    $data = is_array($notification->data) ? $notification->data : [];
                    $isUnread = $notification->read_at === null;
                    $type = (string) ($data['type'] ?? 'info');
                    $typeLabel = match ($type) {
                        'order_status_changed' => 'Status Pesanan',
                        'complaint_responded' => 'Tanggapan Pengaduan',
                        'cart_item_removed' => 'Keranjang Belanja',
                        default => 'Pemberitahuan',
                    };
                @endphp

                <div @class([
                    'flex flex-col justify-between gap-3 p-4 sm:flex-row sm:items-start',
                    'bg-emerald-50/40 dark:bg-emerald-950/20' => $isUnread,
                ])>
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-bold uppercase text-slate-700 dark:bg-slate-800 dark:text-slate-300">
                                {{ $typeLabel }}
                            </span>
                            @if ($isUnread)
                                <span class="rounded-full bg-emerald-600 px-2 py-0.5 text-[10px] font-bold uppercase text-white">Baru</span>
                            @endif
                            <span class="font-mono text-xs text-slate-400">
                                {{ optional($notification->created_at)?->setTimezone(config('app.display_timezone', 'Asia/Jakarta'))->format('d M Y, H:i') }} WIB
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
                                class="min-h-11 rounded-lg border border-slate-300 px-3 text-xs font-semibold text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
                            >
                                Tandai Dibaca
                            </button>
                        </form>
                    @endif
                </div>
            @empty
                <div class="p-8">
                    <x-empty-state
                        title="Belum ada notifikasi"
                        description="Pemberitahuan mengenai pesanan, pembayaran QRIS, keranjang, dan pengaduan akan muncul di sini."
                    />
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