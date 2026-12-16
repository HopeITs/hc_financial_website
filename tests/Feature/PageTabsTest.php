<?php

use App\Enums\RoleId;
use App\Models\User;
use App\Support\Navigation;

beforeEach(function () {
    createFinanceSchema();
    createLegacyHomeSchema();
    seedChartWithTestProjects();
});

function tabsUser(): User
{
    return User::query()->findOrFail(createFinanceUser('Ann', 'secret pass', RoleId::HeadOffice->name, RoleId::HeadOffice->value));
}

it('puts the page tabs above every signed-in page, kept across pages, with the page\'s menu group for its icon', function () {
    $html = $this->actingAs(tabsUser())->get('/chart')->getContent();

    // The chart of accounts is under the accounting since the side menu (2026-12-02).
    expect($html)->toContain('x-persist="page-tabs"')
        ->and($html)->toContain('data-test="page-tabs"')
        ->and($html)->toContain('data-page-tab data-group="entries"')
        ->and($html)->toContain('data-tab-icon="entries"')
        ->and($html)->toContain(__('common.tabs.close_others'));
});

it('has Chrome-like tabs with a new tab button, a split screen, and a bare page inside the split pane', function () {
    // Finance request of 2026-12-03.
    $html = $this->actingAs(tabsUser())->get('/chart')->getContent();

    expect($html)->toContain('data-test="page-tab-new"')
        ->and($html)->toContain('data-test="page-tab-split"')
        ->and($html)->toContain('chromeTabs(')
        ->and($html)->toContain(__('common.tabs.reopen'))
        ->and($html)->toContain('html[data-embedded] [data-top-bar-actions]')
        ->and($html)->toContain('data-shell-main');
});

it('lets a tab move between the main screen and the split screen, by its menu or by dragging it', function () {
    // Finance request of 2026-12-03.
    $html = $this->actingAs(tabsUser())->get('/chart')->getContent();

    expect($html)->toContain('data-test="split-tabs"')
        ->and($html)->toContain('data-test="page-tab-move"')
        ->and($html)->toContain('data-test="drop-split"')
        ->and($html)->toContain('data-test="drop-main"')
        ->and($html)->toContain(e(__('common.tabs.move_split')))
        ->and($html)->toContain(e(__('common.tabs.drop_split')));
});

it('keeps the split screen\'s pages loaded and lets the side menu open pages in the side in focus', function () {
    // Finance request of 2026-12-03: no reload at every move, and the side menu opens pages in the second screen too.
    $html = $this->actingAs(tabsUser())->get('/chart')->getContent();

    expect($html)->toContain('ensureFrame(tab)')
        ->and($html)->toContain('routeClick(event)')
        ->and($html)->toContain('pointerDown($event, tab)');
});

it('keeps every tab\'s page loaded, so moving between tabs shows it at once, as it was left', function () {
    // Finance request of 2026-12-16: no reload between tabs. The window's own page steps aside once the tab's page is up.
    $html = $this->actingAs(tabsUser())->get('/chart')->getContent();

    expect($html)->toContain('data-shell-content')
        ->and($html)->toContain('html[data-ct-host] [data-shell-content]')
        ->and($html)->toContain('const LIVE = 8;')
        ->and($html)->toContain('mayLeave(tab)')
        ->and($html)->toContain(e(__('drafts.leave_warning')));
});

it('loads tabs ahead, keeps the split screen out of the page swap, and shows no red loading line', function () {
    // Finance request of 2026-12-03: smoother tabs; the blue loading line is enough.
    $html = $this->actingAs(tabsUser())->get('/chart')->getContent();

    expect($html)->toContain('data-ct-prefetch x-navigate.hover')
        ->and($html)->toContain('data-ct-pane')
        ->and($html)->toContain("['mousedown', 'mouseup', 'click']")
        ->and($html)->not->toContain('ct-progress');
});

it('sends every page the side menu opens to the second screen when it is in focus, and keeps the pane bare', function () {
    // Finance feedback of 2026-12-03: the menu still opened pages in the first screen.
    $html = $this->actingAs(tabsUser())->get('/chart')->getContent();

    expect($html)->toContain("document.addEventListener('alpine:navigate'")
        ->and($html)->toContain('data-test="split-menu-here"')
        ->and($html)->toContain(__('common.tabs.menu_here'))
        ->and($html)->toContain("event.detail?.onSwap?.(mark)");
});

it('names each menu screen by its address and group, for a tab opened in the background', function () {
    $screens = Navigation::tabScreens();

    expect($screens['home'])->toBe(['group' => 'home', 'label' => __('home.title')])
        ->and($screens[Navigation::path('single')])->toBe(['group' => 'entries', 'label' => __('navigation.screens.single')])
        ->and(Navigation::groupOf('tb'))->toBe('reports')
        ->and(Navigation::groupOf('nothing'))->toBeNull();
});

it('says in a short message when a request does not go through, and when the connection goes or comes back', function () {
    // Finance request of 2026-12-03: general polish of every signed-in page.
    $html = $this->actingAs(tabsUser())->get('/chart')->getContent();

    expect($html)->toContain('window.hcRequestFeedback')
        ->and($html)->toContain(e(__('errors.request.forbidden')))
        ->and($html)->toContain("window.addEventListener('offline'")
        ->and($html)->toContain("a[wire\\\\:navigate]");
});
