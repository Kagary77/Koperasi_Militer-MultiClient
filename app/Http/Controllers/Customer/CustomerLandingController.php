<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Koperasi;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * ============================================================================
 * CONTROLLER BERANDA PORTAL PELANGGAN (UC-01: Pilih Unit Koperasi)
 * ============================================================================
 * Fungsi:
 *   Menampilkan daftar seluruh unit koperasi berstatus aktif (`status = 'active'`)
 *   beserta jumlah produk tersedia, jam operasional, dan fitur pencarian agar
 *   pelanggan dapat memilih satuan koperasi tujuan belanja.
 *
 * Korelasi:
 *   - Rute pemanggil : `GET /` (`customer.landing`) di routes/customer.php.
 *   - Model & Tabel  : App\Models\Koperasi (`koperasis`) + `withCount` produk aktif
 *                      (bebas N+1 query).
 *   - View tujuan    : resources/views/customer/landing.blade.php (Tahap P1B).
 * ============================================================================
 */
final class CustomerLandingController extends Controller
{
    public function __invoke(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $koperasis = Koperasi::query()
            ->where('status', 'active')
            ->withCount([
                'products as available_products_count' => fn ($q) => $q
                    ->withoutGlobalScope('koperasi')
                    ->where('is_available', true)
                    ->where('stock', '>', 0),
            ])
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.$search.'%';
                $query->where(fn ($q) => $q
                    ->where('name', 'like', $like)
                    ->orWhere('address', 'like', $like)
                    ->orWhere('slug', 'like', $like));
            })
            ->orderBy('name')
            ->get();

        return view('customer.landing', [
            'koperasis' => $koperasis,
            'search' => $search,
        ]);
    }
}
