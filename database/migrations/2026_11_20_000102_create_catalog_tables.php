<?php

/**
 * ============================================================================
 * MIGRASI 2 — KATALOG PRODUK, SATUAN, KATEGORI, & MUTASI STOK
 * ============================================================================
 * Fungsi:
 *   Membangun seluruh struktur data inventaris dan katalog lintas tenant:
 *   1. `categories`      : Kategori global (`koperasi_id = NULL`) milik Pusat
 *                          dan kategori tambahan khusus milik masing-masing koperasi.
 *   2. `units`           : Master satuan baku (pcs, kg, liter, dus, pack).
 *   3. `products`        : Katalog produk per koperasi beserta harga jual, HPP,
 *                          stok, status ketersediaan (1-ketukan), dan foto WebP.
 *   4. `stock_mutations` : Buku besar (ledger) setiap perubahan stok keluar/masuk.
 *
 * Korelasi:
 *   - Dikelola oleh modul `Catalog` (ProductStockService) & `Pusat` (GlobalCategoryService).
 *   - Dikonsumsi oleh modul `Pos` (penjualan kasir & void) dan `Ordering` (pesanan online).
 * ============================================================================
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Kategori Global (koperasi_id = NULL) & Kategori Lokal Koperasi
        Schema::create('categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('koperasi_id')
                ->nullable()
                ->constrained('koperasis')
                ->restrictOnDelete();
            $table->string('name', 100);
            $table->string('slug', 120);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['koperasi_id', 'is_active']);
            $table->index(['koperasi_id', 'slug']);
        });

        // 2. Satuan Produk Standar Nasional (diisi UnitSeeder)
        Schema::create('units', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 50)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('is_active');
        });

        // 3. Produk Koperasi (terisolasi ketat per koperasi_id)
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('koperasi_id')->constrained('koperasis')->restrictOnDelete();
            $table->foreignId('category_id')->constrained('categories')->restrictOnDelete();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->string('name', 180);
            $table->string('slug', 200);
            $table->text('description')->nullable();
            $table->string('barcode', 80)->nullable();
            $table->unsignedBigInteger('price'); // harga jual (Rupiah bulat)
            $table->unsignedBigInteger('cost_price')->default(0); // HPP untuk laporan laba kotor
            $table->unsignedInteger('stock')->default(0);
            $table->boolean('is_available')->default(true);
            $table->string('image_path', 255)->nullable(); // path foto terkompresi WebP
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['koperasi_id', 'slug']);
            $table->unique(['koperasi_id', 'barcode']);
            $table->index(['koperasi_id', 'category_id', 'is_available']);
            $table->index(['koperasi_id', 'is_available', 'stock']);
        });

        // 4. Buku Besar Mutasi Stok (immutable audit trail pergerakan barang)
        Schema::create('stock_mutations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('koperasi_id')->constrained('koperasis')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->enum('type', ['in', 'out_pos', 'out_online', 'return_online', 'return_pos', 'adjustment']);
            $table->integer('quantity'); // positif = stok masuk, negatif = stok keluar
            $table->enum('reference_type', ['order', 'sale', 'adjustment', 'reversal']);
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['koperasi_id', 'product_id', 'created_at']);
            $table->index(['reference_type', 'reference_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_mutations');
        Schema::dropIfExists('products');
        Schema::dropIfExists('units');
        Schema::dropIfExists('categories');
    }
};
