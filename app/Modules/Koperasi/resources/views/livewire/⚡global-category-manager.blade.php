<?php

use App\Models\Category;
use App\Models\User;
use App\Modules\Koperasi\Services\GlobalCategoryService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public string $name = '';

    public bool $isActive = true;

    public ?int $editingId = null;

    public string $editName = '';

    public bool $editIsActive = true;

    public function booted(): void
    {
        $user = Auth::guard('web')->user();

        abort_unless($user instanceof User && $user->isSuperAdmin() && $user->isActive(), 403);
    }

    /**
     * @return Collection<int, Category>
     */
    #[Computed]
    public function categories(): Collection
    {
        return Category::query()
            ->when(Schema::hasColumn('categories', 'koperasi_id'), fn ($q) => $q->whereNull('koperasi_id'))
            ->orderBy('name')
            ->get();
    }

    public function createCategory(GlobalCategoryService $service): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'isActive' => ['boolean'],
        ], [], ['name' => 'nama kategori global']);

        /** @var User $actor */
        $actor = Auth::guard('web')->user();

        $service->create([
            'name' => $validated['name'],
            'is_active' => $validated['isActive'],
        ], $actor);

        $this->reset(['name']);
        $this->isActive = true;
        unset($this->categories);
        session()->flash('status', 'Kategori global berhasil ditambahkan.');
    }

    public function startEdit(int $id): void
    {
        $category = Category::query()->findOrFail($id);
        $this->editingId = (int) $category->id;
        $this->editName = (string) $category->name;
        $this->editIsActive = Schema::hasColumn('categories', 'is_active')
            ? (bool) $category->is_active
            : (($category->status ?? 'active') === 'active');
        $this->resetValidation();
    }

    public function cancelEdit(): void
    {
        $this->editingId = null;
        $this->reset(['editName']);
        $this->editIsActive = true;
        $this->resetValidation();
    }

    public function saveEdit(GlobalCategoryService $service): void
    {
        if ($this->editingId === null) {
            return;
        }

        $category = Category::query()->findOrFail($this->editingId);
        $validated = $this->validate([
            'editName' => ['required', 'string', 'max:120'],
            'editIsActive' => ['boolean'],
        ], [], ['editName' => 'nama kategori global']);

        /** @var User $actor */
        $actor = Auth::guard('web')->user();

        $service->update($category, [
            'name' => $validated['editName'],
            'is_active' => $validated['editIsActive'],
        ], $actor);

        $this->cancelEdit();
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

    <section class="rounded-xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
        <h2 class="text-base font-bold">Tambah Kategori Global</h2>
        <p class="mt-1 text-xs text-slate-500">Kategori standar pusat yang menjadi acuan bersama seluruh unit koperasi.</p>

        <form wire:submit="createCategory" class="mt-4 flex flex-wrap items-end gap-3">
            <div class="min-w-[16rem] flex-1">
                <x-input name="name" label="Nama Kategori Global" wire:model="name" placeholder="Perlengkapan Satuan" required />
                @error('name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
            <label class="inline-flex min-h-11 items-center gap-2 text-sm">
                <input type="checkbox" wire:model="isActive" class="rounded border-slate-300" />
                <span>Aktif</span>
            </label>
            <x-button type="submit">+ Simpan Kategori</x-button>
        </form>
    </section>

    @if ($editingId !== null)
        <section class="rounded-xl border border-amber-300 bg-white p-6 dark:border-amber-700 dark:bg-slate-900">
            <h2 class="text-base font-bold">Ubah Kategori Global</h2>
            <form wire:submit="saveEdit" class="mt-4 flex flex-wrap items-end gap-3">
                <div class="min-w-[16rem] flex-1">
                    <x-input name="editName" label="Nama Kategori" wire:model="editName" required />
                    @error('editName') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <label class="inline-flex min-h-11 items-center gap-2 text-sm">
                    <input type="checkbox" wire:model="editIsActive" class="rounded border-slate-300" />
                    <span>Aktif</span>
                </label>
                <x-button type="submit">Simpan Perubahan</x-button>
                <x-button type="button" variant="secondary" wire:click="cancelEdit">Batal</x-button>
            </form>
        </section>
    @endif

    <section class="rounded-xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
        <h2 class="text-base font-bold">Daftar Kategori Global ({{ $this->categories->count() }})</h2>
        <div class="mt-4 overflow-x-auto">
            <table class="w-full min-w-[36rem] text-left text-sm">
                <thead class="border-b border-slate-200 text-xs uppercase text-slate-500 dark:border-slate-800">
                    <tr>
                        <th class="py-2 pe-3">Nama</th>
                        <th class="py-2 pe-3">Slug</th>
                        <th class="py-2 pe-3">Status</th>
                        <th class="py-2 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                    @forelse ($this->categories as $category)
                        @php($active = \Illuminate\Support\Facades\Schema::hasColumn('categories', 'is_active') ? (bool) $category->is_active : (($category->status ?? 'active') === 'active'))
                        <tr wire:key="cat-{{ $category->id }}">
                            <td class="py-3 pe-3 font-semibold">{{ $category->name }}</td>
                            <td class="py-3 pe-3 font-mono text-xs text-slate-500">{{ $category->slug }}</td>
                            <td class="py-3 pe-3">
                                <x-status-badge :status="$active ? 'active' : 'inactive'">
                                    {{ $active ? 'AKTIF' : 'NONAKTIF' }}
                                </x-status-badge>
                            </td>
                            <td class="py-3 text-right">
                                <button
                                    type="button"
                                    wire:click="startEdit({{ $category->id }})"
                                    class="min-h-11 rounded-lg border border-slate-300 px-3 text-xs font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800"
                                >
                                    Ubah
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="py-6">
                                <x-empty-state title="Belum ada kategori global" description="Tambahkan kategori global pertama untuk unit koperasi." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>