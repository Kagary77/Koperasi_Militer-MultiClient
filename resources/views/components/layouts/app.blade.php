<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title ?? 'Koperasi Militer' }}</title>
    
    <!-- WAJIB ADA UNTUK LIVEWIRE -->
    @livewireStyles
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="antialiased bg-gray-50">
    
    <!-- Konten Halaman -->
    {{ $slot }}
    
    <!-- WAJIB ADA UNTUK LIVEWIRE -->
    @livewireScripts
</body>
</html>