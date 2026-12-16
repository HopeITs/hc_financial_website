<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ \App\Enums\Locale::current()->direction() }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-ground antialiased dark:bg-surface-0">
        @if (auth()->user()?->isSuperUser())
            <div class="bg-status-critical px-4 py-2 text-center text-sm font-semibold text-white" role="alert" data-test="super-user-banner">{{ __('roles.super_banner') }}</div>
        @endif
        <x-navigation.topbar />
        <x-navigation.sidebar />

        <flux:main class="bg-ground text-secondary-dark dark:bg-surface-0 dark:text-ink" data-shell-main>
            @auth
                @persist('page-tabs')
                    <x-navigation.page-tabs />
                @endpersist
            @endauth
            {{-- The page's menu group, for its tab's icon (components/navigation/page-tabs). --}}
            <span hidden data-page-tab data-group="{{ request()->routeIs('home') ? 'home' : (\App\Support\Navigation::groupOf(is_string(request()->route('screen')) ? request()->route('screen') : null) ?? 'other') }}"></span>
            <div class="mx-auto flex min-h-full w-full max-w-[90rem] min-[150rem]:max-w-[110rem] flex-1 flex-col pt-4" data-shell-content>
                {{ $slot }}
            </div>
        </flux:main>

        <flux:footer class="border-t border-secondary-soft bg-white py-4 text-center dark:border-line dark:bg-surface-1" data-shell-footer>
            <p class="text-xs text-secondary-medium dark:text-ink-muted">
                {{ __('common.copyright_notice', ['year' => now()->year]) }}
            </p>
        </flux:footer>

        @auth
            <x-shortcuts-help />
            <x-session-expired />
            <x-request-feedback />

            @persist('assistant')
                <livewire:assistant-panel />
            @endpersist
        @endauth

        @persist('toast')
            <flux:toast.group position="center">
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
