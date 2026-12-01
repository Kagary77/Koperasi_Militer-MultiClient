<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => view('reporting::pusat.dashboard'))
    ->name('dashboard');

Route::get('/koperasi', fn () => view('koperasi::pusat.index'))
        ->name('koperasi.index');
