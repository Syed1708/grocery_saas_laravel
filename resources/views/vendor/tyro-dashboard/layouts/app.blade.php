<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="light">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="color-scheme" content="light dark">

    <title>@yield('title', 'Dashboard') - {{ $branding['app_name'] ?? config('app.name', 'Laravel') }}</title>
    @if ($favicon = $branding['favicon'] ?? config('tyro-dashboard.branding.favicon'))
        @php
            if (\Illuminate\Support\Str::startsWith($favicon, ['http://', 'https://'])) {
                $faviconUrl = $favicon;
            } elseif (\Illuminate\Support\Str::startsWith($favicon, '/')) {
                $faviconUrl = asset($favicon); // For files in public/ root (e.g. /favicon.svg)
            } else {
                $faviconUrl = \Illuminate\Support\Facades\Storage::url($favicon); // For storage uploads
            }
        @endphp
        <link rel="icon" href="{{ $faviconUrl }}">
    @endif
    <!-- Fonts: loaded non-blocking so a slow CDN cannot delay first paint -->
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet"
        media="print" onload="this.media='all'">
    <noscript><link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet"></noscript>

    @include('tyro-dashboard::partials.styles')
    @stack('styles')
</head>

<body>
    @include('tyro-dashboard::partials.admin-bar')
    <div class="dashboard-layout">
        <!-- Sidebar - Conditional based on role -->
        @hasanyrole('admin', 'superadmin')
            @include('tyro-dashboard::partials.admin-sidebar')
        @else
            @include('tyro-dashboard::partials.user-sidebar')
        @endhasanyrole

        <!-- Main Content -->
        <div class="main-content">
            <!-- Top Bar -->
            @include('tyro-dashboard::partials.topbar')

            <!-- Impersonation Banner -->
            @include('tyro-dashboard::partials.impersonation-banner')

            <!-- Page Content -->
            <main class="page-content">
                <!-- Flash Messages -->
                @include('tyro-dashboard::partials.flash-messages')

                @yield('content')
            </main>
        </div>
    </div>

    <!-- Mobile Sidebar Overlay -->
    <div class="sidebar-overlay" onclick="toggleSidebar()"></div>

    <!-- Global Modal -->
    @include('tyro-dashboard::partials.modal')

    @include('tyro-dashboard::partials.scripts')
    @stack('scripts')
</body>

</html>
