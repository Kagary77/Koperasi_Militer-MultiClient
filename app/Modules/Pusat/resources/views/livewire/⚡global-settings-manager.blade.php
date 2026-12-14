<?php

/**
 * ============================================================================
 * KOMPONEN LIVEWIRE: TATA KELOLA & TARIF NASIONAL (`pusat::global-settings-manager`)
 * ============================================================================
 * Fungsi:
 *   Antarmuka terpadu Super Admin Pusat untuk mengelola dua kebijakan nasional:
 *   1. Tarif & Parameter Nasional (PPN %, biaya layanan %, biaya platform tetap,
 *      dan nominal minimum pesanan) yang disimpan persisten di `global_settings`.
 *   2. Master Kategori Global (`categories.koperasi_id = NULL`) yang menjadi
 *      acuan kategori produk di seluruh unit koperasi.
 *
 * Korelasi:
 *   - Service domain : App\Modules\Pusat\Services\NationalTariffService,
 *                      App\Modules\Pusat\Services\GlobalCategoryService.
 *   - Model & Tabel  : App\Models\GlobalSetting (`global_settings`),
 *                      App\Models\Category (`categories`).
 *   - Konsumen data  : Modul Catalog (menampilkan kategori global ke Admin Koperasi)
 *                      dan Modul Ordering (membaca tarif PPN/fee saat checkout).
 * ============================================================================
 */

use App\Models\Category;
use App\Models\User;
use App\Modules\Pusat\Services\GlobalCategoryService;
use App\Modules\Pusat\Services\NationalTariffService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    // ------------------------------------------------------------------------
    // State Form Tarif & Parameter Nasional
    // ------------------------------------------------------------------------
    public string $ppnRate = '11';

    public string $serviceFeeRate = '0';

    public string $platformFeeFlat = '0';

    public string $minOrderAmount = '0';

    // ------------------------------------------------------------------------
    // State Form Kategori Global (Tambah & Ubah)
    // ------------------------------------------------------------------------
    public string $categoryName = '';

    public bool $categoryActive = true;

    public ?int $editingCategoryId = null;

    public string $editCategoryName = '';

    public bool $editCategoryActive = true;

    /**
     * Penjaga otorisasi sisi server: khusus Super Admin aktif.
     */
    public function booted(): void
    {
        $user = Auth::guard('web')->user();

        abort_unless($user instanceof User && $user->isSuperAdmin() && $user->isActive(), 403);
    }

    /**
     * Memuat konfigurasi tarif nasional aktif dari database/cache saat komponen dibuka.
     */
    public function mount(NationalTariffService $tariffService): void
    {
        $tariffs = $tariffService->current();
        $this->ppnRate = (string) $tariffs['ppn_rate'];
        $this->serviceFeeRate = (string) $tariffs['service_fee_rate'];
        $this->platformFeeFlat = (string) $tariffs['platform_fee_flat'];
        $this->minOrderAmount = (string) $tariffs['min_order_amount'];
    }

    /**
     * Daftar kategori standar global (koperasi_id = NULL) terurut alfabetis.
     *
     * @return Collection<int, Category>
     */
    #[Computed]
    public function categories(): Collection
    {
        return Category::query()
            ->whereNull('koperasi_id')
            ->orderBy('name')
            ->get();
    }

    /**
     * Memvalidasi dan menyimpan parameter tarif nasional secara persisten ke `global_settings`.
     */
    public function saveTariffs(NationalTariffService $tariffService): void
    {
        $validated = $this->validate([
            'ppnRate' => ['required', 'numeric', 'min:0', 'max:100'],
            'serviceFeeRate' => ['required', 'numeric', 'min:0', 'max:100'],
            'platformFeeFlat' => ['required', 'integer', 'min:0'],
            'minOrderAmount' => ['required', 'integer', 'min:0'],
        ], [], [
            'ppnRate' => 'tarif PPN',
            'serviceFeeRate' => 'tarif biaya layanan',
            'platformFeeFlat' => 'biaya platform tetap',
            'minOrderAmount' => 'minimum nominal pesanan',
        ]);

        /** @var User $actor */
        $actor = Auth::guard('web')->user();

        $tariffService->update([
            'ppn_rate' => $validated['ppnRate'],
            'service_fee_rate' => $validated['serviceFeeRate'],
            'platform_fee_flat' => $validated['platformFeeFlat'],
            'min_order_amount' => $validated['minOrderAmount'],
        ], $actor);

        session()->flash('status', 'Pengaturan tarif & parameter nasional berhasil disimpan ke database.');
    }

    /**
     * Menambahkan kategori global baru melalui GlobalCategoryService.
     */
    public function createCategory(GlobalCategoryService $categoryService): void
    {
        $validated = $this->validate([
            'categoryName' => ['required', 'string', 'max:100'],
            'categoryActive' => ['boolean'],
        ], [], [
            'categoryName' => 'nama kategori global',
        ]);

        /** @var User $actor */
        $actor = Auth::guard('web')->user();

        $category = $categoryService->create([
            'name' => $validated['categoryName'],
            'is_active' => $validated['categoryActive'],
        ], $actor);

        $this->reset(['categoryName']);
        $this->categoryActive = true;
        unset($this->categories);
        session()->flash('status', "Kategori global \"{$category->name}\" berhasil ditambahkan.");
    }

    /**
     * Membuka form ubah khusus kategori global (memastikan koperasi_id = NULL).
     */
    public function startEditCategory(int $categoryId): void
    {
        $category = Category::query()->whereNull('koperasi_id')->findOrFail($categoryId);

        $this->editingCategoryId = (int) $category->id;
        $this->editCategoryName = (string) $category->name;
        $this->editCategoryActive = (bool) $category->is_active;
        $this->resetValidation();
    }

    /**
     * Menutup form ubah kategori global.
     */
    public function cancelEditCategory(): void
    {
        $this->editingCategoryId = null;
        $this->reset(['editCategoryName']);
        $this->editCategoryActive = true;
        $this->resetValidation();
    }

    /**
     * Menyimpan perubahan kategori global ke tabel `categories`.
     */
    public function saveCategory(GlobalCategoryService $categoryService): void
    {
        if ($this->editingCategoryId === null) {
            return;
        }

        $category = Category::query()->whereNull('koperasi_id')->findOrFail($this->editingCategoryId);

        $validated = $this->validate([
            'editCategoryName' => ['required', 'string', 'max:100'],
            'editCategoryActive' => ['boolean'],
        ], [], [
            'editCategoryName' => 'nama kategori global',
        ]);

        /** @var User $actor */
        $actor = Auth::guard('web')->user();

        $categoryService->update($category, [
            'name' => $validated['editCategoryName'],
            'is_active' => $validated['editCategoryActive'],
        ], $actor);

        $this->cancelEditCategory();
        unset($this->categories);
        session()->flash('status', 'Kategori global berhasil diperbarui.');
    }
};
?>

<div class="space-y-6">
    @if (session('status'))
        <div class="rounded-lg bg-emerald-100 px-4 py-3 text-sm font-medium text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300">
            {{ session('status') }}
        </div>
    @endif

    {{-- Bagian 1: Pengaturan Tarif & Parameter Nasional --}}
    <section class="rounded-xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
        <h2 class="text-base font-bold">Pengaturan Tarif &amp; Parameter Nasional</h2>
        <p class="mt-1 text-xs text-slate-500">
            Disimpan permanen pada tabel <code>global_settings</code> dan menjadi acuan transaksi online di seluruh unit koperasi.
        </p>

        <form wire:submit="saveTariffs" class="mt-4 space-y-4">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-4">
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
                <x-button type="submit">Simpan Tarif Nasional</x-button>
            </div>
        </form>
    </section>

    {{-- Bagian 2: Master Kategori Global --}}
    <section class="rounded-xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
        <h2 class="text-base font-bold">Master Kategori Global ({{ $this->categories->count() }})</h2>
        <p class="mt-1 text-xs text-slate-500">Daftar kategori standar pusat yang otomatis tersedia bagi seluruh koperasi.</p>

        <form wire:submit="createCategory" class="mt-4 flex flex-wrap items-end gap-3">
            <div class="min-w-[16rem] flex-1">
                <x-input name="categoryName" label="Nama Kategori Global Baru" wire:model="categoryName" placeholder="Perlengkapan Lapangan" required />
                @error('categoryName') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
            <label class="inline-flex min-h-11 items-center gap-2 text-sm">
                <input type="checkbox" wire:model="categoryActive" class="rounded border-slate-300" />
                <span>Aktif</span>
            </label>
            <x-button type="submit">+ Tambah Kategori</x-button>
        </form>

        @if ($editingCategoryId !== null)
            <div class="mt-4 rounded-lg border border-amber-300 bg-amber-50/50 p-4 dark:border-amber-700 dark:bg-amber-950/20">
                <h3 class="text-sm font-bold">Ubah Kategori Global</h3>
                <form wire:submit="saveCategory" class="mt-3 flex flex-wrap items-end gap-3">
                    <div class="min-w-[16rem] flex-1">
                        <x-input name="editCategoryName" label="Nama Kategori" wire:model="editCategoryName" required />
                        @error('editCategoryName') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <label class="inline-flex min-h-11 items-center gap-2 text-sm">
                        <input type="checkbox" wire:model="editCategoryActive" class="rounded border-slate-300" />
                        <span>Aktif</span>
                    </label>
                    <x-button type="submit">Simpan</x-button>
                    <x-button type="button" variant="secondary" wire:click="cancelEditCategory">Batal</x-button>
                </form>
            </div>
        @endif

        <div class="mt-5 overflow-x-auto">
            <table class="w-full min-w-[36rem] text-left text-sm">
                <thead class="border-b border-slate-200 text-xs uppercase text-slate-500 dark:border-slate-800">
                    <tr>
                        <th class="py-2 pe-3">Nama Kategori</th>
                        <th class="py-2 pe-3">Slug</th>
                        <th class="py-2 pe-3">Status</th>
                        <th class="py-2 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                    @forelse ($this->categories as $cat)
                        <tr wire:key="global-cat-{{ $cat->id }}">
                            <td class="py-3 pe-3 font-semibold">{{ $cat->name }}</td>
                            <td class="py-3 pe-3 font-mono text-xs text-slate-500">{{ $cat->slug }}</td>
                            <td class="py-3 pe-3">
                                <x-status-badge :status="$cat->is_active ? 'active' : 'inactive'">
                                    {{ $cat->is_active ? 'AKTIF' : 'NONAKTIF' }}
                                </x-status-badge>
                            </td>
                            <td class="py-3 text-right">
                                <button
                                    type="button"
                                    wire:click="startEditCategory({{ $cat->id }})"
                                    class="min-h-11 rounded-lg border border-slate-300 px-3 text-xs font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800"
                                >
                                    Ubah
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="py-6">
                                <x-empty-state title="Belum ada kategori global" description="Tambahkan kategori global pertama untuk menyelaraskan katalog unit koperasi." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>