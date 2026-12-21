@php
    // The approvals waiting for the person, beside the bell (finance request of 2026-12-02: the menu moved to the side).
    $approvals = auth()->user()?->canOnScreen('inbox') ? app(\App\Services\Home\ApprovalsInbox::class)->count(auth()->user()) : null;
@endphp

{{-- The top bar: the menu button, logo, page moves, then search, approvals, notifications, language, theme and the user. The menu is at the side. --}}
<flux:header
    sticky
    class="shell-bar z-40 min-h-16 gap-2 border-b border-secondary-soft bg-white px-3 py-2 lg:px-4 dark:border-line dark:bg-surface-1"
    data-top-bar-actions
>
    <flux:sidebar.toggle class="size-11! touch-manipulation lg:hidden" icon="bars-2" inset="left" :aria-label="__('common.open_menu')" />

    <a href="{{ route('home') }}" wire:navigate class="me-1 shrink-0 touch-manipulation border-e border-secondary-soft pe-4 dark:border-line" data-test="home-link">
        <img src="{{ asset('logo.png') }}" alt="{{ __('common.app_name') }}" class="h-9 w-auto" data-no-dim />
    </a>

    {{-- Back, forward and refresh (finance request of 2026-11-26); refresh reloads the page in place, without a full browser reload. --}}
    <div class="hidden shrink-0 items-center gap-0.5 sm:flex" role="group" aria-label="{{ __('common.page_moves') }}" data-test="page-moves">
        <flux:button x-on:click="history.back()" variant="ghost" size="sm" square class="size-8! touch-manipulation text-secondary-medium! hover:text-secondary-dark! dark:text-ink-muted! dark:hover:text-ink!" :aria-label="__('common.go_back')" :tooltip="__('common.go_back')" data-test="go-back">
            <flux:icon.arrow-left variant="outline" class="size-4.5! rtl:-scale-x-100" />
        </flux:button>
        <flux:button x-on:click="history.forward()" variant="ghost" size="sm" square class="size-8! touch-manipulation text-secondary-medium! hover:text-secondary-dark! dark:text-ink-muted! dark:hover:text-ink!" :aria-label="__('common.go_forward')" :tooltip="__('common.go_forward')" data-test="go-forward">
            <flux:icon.arrow-right variant="outline" class="size-4.5! rtl:-scale-x-100" />
        </flux:button>
        <flux:button x-on:click="window.Livewire ? Livewire.navigate(window.location.href) : window.location.reload()" variant="ghost" size="sm" square class="size-8! touch-manipulation text-secondary-medium! hover:text-secondary-dark! dark:text-ink-muted! dark:hover:text-ink!" :aria-label="__('common.reload')" :tooltip="__('common.reload')" data-test="reload-page">
            <flux:icon.arrow-path variant="outline" class="size-4.5!" />
        </flux:button>
    </div>

    <div class="min-w-0 flex-1"></div>

    <div class="flex shrink-0 items-center gap-2">
        <x-navigation.new-voucher />

        <livewire:search-dialog />

        @if ($approvals !== null)
            <a href="{{ route(\App\Support\Navigation::routeName('inbox')) }}" wire:navigate class="relative inline-flex size-8 touch-manipulation items-center justify-center rounded-lg text-secondary-medium hover:bg-secondary-soft/70 hover:text-secondary-dark dark:text-ink-muted dark:hover:bg-white/10 dark:hover:text-ink" title="{{ __('navigation.menu.approvals') }}" aria-label="{{ __('navigation.menu.approvals') }}" data-test="top-approvals">
                <flux:icon name="check-badge" variant="outline" class="size-5" />
                @if ($approvals > 0)
                    <span class="nav-badge absolute -top-1 -end-1" data-test="top-approvals-count">{{ $approvals }}</span>
                @endif
            </a>
        @endif

        <livewire:notification-bell />

        <x-locale-toggle class="hidden sm:inline-flex" />

        <flux:button
            x-data
            x-on:click="hcToggleAppearance()"
            variant="ghost"
            size="sm"
            square
            class="size-8! touch-manipulation text-secondary-medium! hover:text-secondary-dark! dark:text-ink-muted! dark:hover:text-ink!"
            :aria-label="__('common.appearance')"
            data-theme-toggle
        >
            <flux:icon.sun x-show="! $flux.dark" x-cloak variant="outline" class="size-4.5!" />
            <flux:icon.moon x-show="$flux.dark" x-cloak variant="outline" class="size-4.5!" />
        </flux:button>

        <div class="border-s border-secondary-soft ps-2 dark:border-line">
            <flux:dropdown position="bottom" align="end">
                <flux:profile
                    :name="auth()->user()->name"
                    :initials="auth()->user()->initials()"
                    circle
                    class="touch-manipulation text-secondary-dark! hover:bg-secondary-soft/70! dark:text-ink! dark:hover:bg-white/10!"
                    data-test="user-menu-button"
                />

                <flux:menu>
                    <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                        <flux:avatar :name="auth()->user()->name" :initials="auth()->user()->initials()" />
                        <div class="grid flex-1 text-start text-sm leading-tight">
                            <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                            <flux:text class="truncate">{{ auth()->user()->roleRecord?->name }}</flux:text>
                        </div>
                    </div>

                    <flux:menu.separator />

                    <flux:menu.item icon="pencil-square" :href="route('settings.my-signature')" wire:navigate class="w-full" data-test="my-signature-link">
                        {{ __('signatures.title') }}
                    </flux:menu.item>

                    <flux:menu.item icon="command-line" kbd="?" x-on:click="$dispatch('hc-shortcuts-open')" class="w-full cursor-pointer" data-test="shortcuts-button">
                        {{ __('shortcuts.title') }}
                    </flux:menu.item>

                    {{-- Install as an app (2026-12-02): shown only while the browser offers it. --}}
                    <div x-data="{ state: window.hcFinanceApp?.state() ?? 'unavailable' }" x-on:hc-app-install-change.window="state = $event.detail" x-show="state === 'available'" x-cloak class="contents">
                        <flux:menu.item icon="arrow-down-tray" x-on:click="window.hcFinanceApp.install()" class="w-full cursor-pointer" data-test="install-app">
                            {{ __('common.install_app') }}
                        </flux:menu.item>
                    </div>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full cursor-pointer rtl:[&_svg]:-scale-x-100" data-test="logout-button">
                            {{ __('common.log_out') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </div>
    </div>

</flux:header>
