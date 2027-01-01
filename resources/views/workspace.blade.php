<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Workspace · Pilih aplikasi</title>
    @vite('resources/css/workspace.css')
</head>
<body>
<header>
    <strong><x-heroicon-o-squares-2x2 /> Workspace</strong>
    <form method="post" onsubmit="localStorage.removeItem('outbound-device')" action="{{ route('logout') }}">@csrf<button>Keluar</button></form>
</header>
<main>
    <p>{{ auth()->user()->name }}</p>
    <h1>Pilih aplikasi</h1>
    <section>
        @can('finance')
            <a href="{{ route('dashboard') }}">
                <x-heroicon-o-banknotes />
                <h2>Finance</h2>
                <p>Kelola kas, absensi, payroll, dan laporan keuangan.</p>
                <strong>Buka Finance <x-heroicon-o-arrow-right /></strong>
            </a>
        @endcan
        @can('outbound')
            <a class="outbound" href="{{ route('outbound.page', 'dashboard') }}">
                <x-heroicon-o-cube />
                <h2>Outbound</h2>
                <p>Scan resi, pantau paket, dan cocokkan hasil ekspor toko.</p>
                <strong>Buka Outbound <x-heroicon-o-arrow-right /></strong>
            </a>
        @endcan
        @can('angga')
            <a href="{{ route('angga') }}">
                <x-heroicon-o-banknotes />
                <h2>NEXUS Finance</h2>
                <p>Dompet, anggaran, dan tabungan pribadi.</p>
                <strong>Buka NEXUS <x-heroicon-o-arrow-right /></strong>
            </a>
        @endcan
    </section>
    @cannot('angga')
    @cannot('finance')
        @cannot('outbound')
            <p>Akun ini belum punya akses aplikasi. Hubungi admin untuk mengaktifkan peranmu.</p>
        @endcannot
    @endcannot
    @endcannot
</main>
</body>
</html>
