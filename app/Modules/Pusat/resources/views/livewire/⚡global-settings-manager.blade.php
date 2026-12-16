<?php

/**
 * ============================================================================
 * KOMPONEN LIVEWIRE: TATA KELOLA & TARIF NASIONAL (`pusat::global-settings-manager`)
 * ============================================================================
 * Fungsi:
 *   Antarmuka terpadu Super Admin Pusat untuk mengelola dua kebijakan nasional:
 *   1. Tarif & Parameter Nasional (PPN %, biaya layanan %, biaya platform tetap,
 *      dan minimum transaksi) yang disimpan persisten di `global_settings`.
 *   2. Master Kategori Global (`categories.koperasi_id = NULL`) sebagai acuan
 *      katalog produk di seluruh unit koperasi.
 *
 * Korelasi:
 *   - Service domain : `NationalTariffService`, `GlobalCategoryService`.
 *   - Model & Tabel  : `GlobalSetting` (`global_settings`), `Category` (`categories`).
 *   - Konsumen data  : Modul `Catalog` & Modul `Ordering`.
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
     * Daftar kategori standar global (`koperasi_id = NULL`) terurut alfabetis.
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

        session()->flash('status', 'Tarif & parameter nasional berhasil disimpan.');
    }

    /**
     * Menambahkan kategori global baru melalui `GlobalCategoryService`.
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
        session()->flash('status', "Kategori \"{$category->name}\" berhasil ditambahkan.");
    }

    /**
     * Membuka form ubah khusus kategori global (`koperasi_id = NULL`).
     */
    public function startEditCategory(int $categoryId): void
    {
        $category = Category::query()->whereNull('koperasi_id')->findOrFail($categoryId);

        $this->editingCategoryId = (int) $category->id;
        $this->editCategoryName = (string) $category->name;
        $this->editCategoryActive = (bool) $category->is_active;
        $this->resetValidation();
    }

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
        <div class="flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-900/60 dark:bg-emerald-950/40 dark:text-emerald-300">
            <span class="size-2 shrink-0 rounded-full bg-emerald-500"></span>
            <span>{{ session('status') }}</span>
        </div>
    @endif

    {{-- Bagian 1: Tarif & Parameter Nasional --}}
    <section class="rounded-2xl border border-slate-200/80 bg-white p-6 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
        <div class="flex items-center justify-between gap-2">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">Tarif Nasional</h2>
            <span class="font-mono text-[11px] text-slate-400">global_settings</span>
        </div>

        <form wire:submit="saveTariffs" class="mt-4 space-y-4">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <x-input name="ppnRate" label="PPN (%)" type="number" step="0.01" wire:model="ppnRate" required />
                    @error('ppnRate') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <x-input name="serviceFeeRate" label="Biaya Layanan (%)" type="number" step="0.01" wire:model="serviceFeeRate" required />
                    @error('serviceFeeRate') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <x-input name="platformFeeFlat" label="Platform Fee (Rp)" type="number" wire:model="platformFeeFlat" required />
                    @error('platformFeeFlat') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <x-input name="minOrderAmount" label="Min. Transaksi (Rp)" type="number" wire:model="minOrderAmount" required />
                    @error('minOrderAmount') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="flex justify-end">
                <x-button type="submit">Simpan Tarif</x-button>
            </div>
        </form>
    </section>

    {{-- Bagian 2: Master Kategori Global --}}
    <section class="rounded-2xl border border-slate-200/80 bg-white p-6 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
        <div class="flex items-center justify-between gap-2">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">Kategori Global</h2>
            <span class="text-xs text-slate-400 tabular-nums">{{ $this->categories->count() }} kategori</span>
        </div>

        <form wire:submit="createCategory" class="mt-4 flex flex-wrap items-end gap-3">
            <div class="min-w-[16rem] flex-1">
                <x-input name="categoryName" label="Kategori Baru" wire:model="categoryName" placeholder="Perlengkapan Lapangan" required />
                @error('categoryName') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
            <label class="inline-flex min-h-11 items-center gap-2 rounded-xl border border-slate-200 px-3.5 text-xs font-semibold text-slate-700 dark:border-slate-700 dark:text-slate-200">
                <input type="checkbox" wire:model="categoryActive" class="rounded border-slate-300 text-brand-900" />
                <span>Aktif</span>
            </label>
            <x-button type="submit">+ Tambah</x-button>
        </form>

        @if ($editingCategoryId !== null)
            <div class="mt-4 rounded-xl border border-amber-300/80 bg-amber-50/50 p-4 dark:border-amber-700/60 dark:bg-amber-950/20">
                <p class="text-xs font-bold text-amber-900 dark:text-amber-300">Ubah Kategori</p>
                <form wire:submit="saveCategory" class="mt-3 flex flex-wrap items-end gap-3">
                    <div class="min-w-[16rem] flex-1">
                        <x-input name="editCategoryName" label="Nama Kategori" wire:model="editCategoryName" required />
                        @error('editCategoryName') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <label class="inline-flex min-h-11 items-center gap-2 rounded-xl border border-amber-200 bg-white px-3.5 text-xs font-semibold text-slate-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">
                        <input type="checkbox" wire:model="editCategoryActive" class="rounded border-slate-300 text-brand-900" />
                        <span>Aktif</span>
                    </label>
                    <x-button type="submit">Simpan</x-button>
                    <x-button type="button" variant="secondary" wire:click="cancelEditCategory">Batal</x-button>
                </form>
            </div>
        @endif

        <div class="mt-5 overflow-x-auto">
            <table class="w-full min-w-[34rem] text-left text-xs">
                <thead class="border-b border-slate-100 text-[11px] uppercase tracking-wider text-slate-400 dark:border-slate-800">
                    <tr>
                        <th class="pb-2.5 pe-3 font-semibold">Nama</th>
                        <th class="pb-2.5 pe-3 font-semibold">Slug</th>
                        <th class="pb-2.5 pe-3 font-semibold">Status</th>
                        <th class="pb-2.5 text-right font-semibold">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800/80">
                    @forelse ($this->categories as $cat)
                        <tr wire:key="global-cat-{{ $cat->id }}" class="transition hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="py-3 pe-3 text-sm font-semibold text-slate-900 dark:text-white">{{ $cat->name }}</td>
                            <td class="py-3 pe-3 font-mono text-slate-400">{{ $cat->slug }}</td>
                            <td class="py-3 pe-3">
                                <x-status-badge :status="$cat->is_active ? 'active' : 'inactive'">
                                    {{ $cat->is_active ? 'Aktif' : 'Nonaktif' }}
                                </x-status-badge>
                            </td>
                            <td class="py-3 text-right">
                                <button
                                    type="button"
                                    wire:click="startEditCategory({{ $cat->id }})"
                                    class="min-h-9 rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                                >
                                    Ubah
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="py-6">
                                <x-empty-state title="Belum ada kategori global" />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>