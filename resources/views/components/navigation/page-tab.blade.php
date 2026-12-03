{{-- One tab of components/navigation/page-tabs, on the main side or in the split screen's head ($side). --}}
<div
    role="tab"
    tabindex="0"
    draggable="true"
    :aria-selected="isActive(tab).toString()"
    :data-active="isActive(tab) ? '' : null"
    :data-pinned="tab.pinned ? '' : null"
    :data-dragging="dragging === tab.id ? '' : null"
    :title="tab.title"
    class="ct-tab"
    :class="{ 'ct-fresh': tab.fresh, 'ct-closing': tab.closing }"
    x-on:click="activate(tab)"
    x-on:keydown.enter.prevent="activate(tab)"
    x-on:auxclick.prevent="$event.button === 1 && close(tab)"
    x-on:mousedown="$event.button === 1 && $event.preventDefault()"
    x-on:contextmenu.prevent="openMenu($event, tab)"
    x-on:dragstart="dragStart($event, tab)"
    x-on:dragover="dragOverTab($event, tab)"
    x-on:drop.prevent.stop="dropOnTab(tab)"
    x-on:dragend="dragEnd()"
    data-test="{{ $side === 'split' ? 'split-tab' : 'page-tab' }}"
>
    <span class="ct-icon" aria-hidden="true">
        <span x-show="isActive(tab) && tab.side !== 'split' && loading" class="ct-spin"></span>
        <span x-show="! (isActive(tab) && tab.side !== 'split' && loading)" x-html="icon(tab.group)"></span>
    </span>
    <span x-show="! tab.pinned" class="ct-title" x-text="tab.title"></span>
    <button type="button" x-show="canClose(tab)" class="ct-close" x-on:click.stop="close(tab)" aria-label="{{ __('common.tabs.close') }}" title="{{ __('common.tabs.close') }} (Alt+Shift+W)" data-test="page-tab-close">
        <flux:icon.x-mark variant="micro" class="size-3.5" />
    </button>
    <span class="ct-sep" aria-hidden="true"></span>
</div>
