<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => view('reporting::pusat.dashboard'))
    ->name('dashboard');

Route::get('/koperasi', fn () => view('koperasi::pusat.index'))
        ->name('koperasi.index');

Route::get('/kategori-global', fn () => view('koperasi::pusat.global-categories'))
    ->name('categories.index');

Route::get('/tarif-pengaturan', fn () => view('koperasi::pusat.national-tariffs'))
    ->name('settings.index');

Route::get('/tata-kelola', fn () => view('koperasi::pusat.governance'))
    ->name('governance.index');

Route::get('/audit-logs', fn () => view('koperasi::pusat.audit-logs'))
    ->name('audit-logs.index');

Route::get('/laporan', fn () => view('koperasi::pusat.reports'))
    ->name('reports.index');
