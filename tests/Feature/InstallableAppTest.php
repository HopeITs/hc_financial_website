<?php

/*
 * The site is installable as the "HC Finance" app, like HC Tracking (finance request of 2026-12-02).
 */

it('describes the app in its manifest, with icons that exist', function () {
    $manifest = json_decode((string) file_get_contents(public_path('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);

    expect($manifest['display'])->toBe('standalone')
        ->and($manifest['start_url'])->toBe('/home')
        ->and(collect($manifest['icons'])->pluck('sizes')->all())->toContain('192x192', '512x512');

    foreach ($manifest['icons'] as $icon) {
        expect(file_exists(public_path(ltrim($icon['src'], '/'))))->toBeTrue();
    }

    expect(file_exists(public_path('sw.js')))->toBeTrue()
        ->and(file_exists(public_path('app-icons/apple-touch-icon.png')))->toBeTrue();
});

it('links the manifest from every page', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('manifest.webmanifest', false)
        ->assertSee('app-icons/apple-touch-icon.png', false);
});
