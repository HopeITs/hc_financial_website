<div class="flex flex-col gap-6 px-4 pb-10 lg:px-8" data-test="my-signature">
    <x-ui.page-header :title="__('signatures.title')" :subtitle="__('signatures.intro')" />

    @if ($notice)
        <div class="rounded-lg border border-status-success px-4 py-2 text-sm text-status-success" role="status" data-test="notice">{{ $notice }}</div>
    @endif
    @if ($failures !== [])
        <div class="rounded-lg border border-status-critical bg-status-critical-soft px-4 py-2 text-sm text-status-critical" role="alert" data-test="failures">
            @foreach ($failures as $message)
                <p>{{ $message }}</p>
            @endforeach
        </div>
    @endif

    @if (! $available)
        <x-ui.panel class="p-4 text-sm" data-test="signatures-unavailable">{{ __('signatures.unavailable') }}</x-ui.panel>
    @else
        @if ($saved)
            <x-ui.panel :title="__('signatures.current')" class="flex flex-col gap-2 p-4" data-test="current-signature">
                <img src="{{ $saved }}" alt="{{ __('signatures.current') }}" class="h-20 w-auto self-start rounded border border-secondary-soft bg-white p-1 dark:border-line">
                <p class="text-xs text-secondary-medium dark:text-ink-muted">{{ __('signatures.updated', ['date' => $updatedAt?->format('d/m/Y H:i')]) }}</p>
            </x-ui.panel>
        @endif

        <x-ui.panel :title="$saved ? __('signatures.change') : __('signatures.set_up')" class="flex flex-col gap-4 p-4">
            {{-- The pad: drawn with a finger, a pen or the mouse, or filled from a picture; sent as a PNG. The ink is the
                 pad's own text colour (the theme's dark ink, on white paper in both themes). --}}
            <div x-data="signaturePad($wire)" class="flex flex-col gap-2" data-test="signature-pad">
                <p class="text-sm text-secondary-medium dark:text-ink-muted">{{ __('signatures.draw_hint') }}</p>
                <canvas x-ref="pad" width="600" height="200" class="h-40 w-full max-w-xl touch-none rounded-lg border border-secondary-light bg-white text-secondary-dark dark:border-line-strong"
                    x-on:pointerdown="start($event)" x-on:pointermove="move($event)" x-on:pointerup="end()" x-on:pointerleave="end()" aria-label="{{ __('signatures.pad') }}"></canvas>
                <div class="flex flex-wrap items-end gap-3">
                    <x-ui.button size="sm" icon="arrow-uturn-left" x-on:click="clear()" data-test="pad-clear">{{ __('signatures.clear') }}</x-ui.button>
                    <x-ui.form-input type="file" accept="image/png,image/jpeg" x-on:change="load($event)" :label="__('signatures.upload')" data-test="pad-upload" />
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-3">
                @if ($saved)
                    <x-ui.form-input type="password" inputmode="numeric" autocomplete="off" wire:model="currentPin" :label="__('signatures.current_pin')" data-test="current-pin" />
                @endif
                <x-ui.form-input type="password" inputmode="numeric" autocomplete="new-password" wire:model="pin" :label="__('signatures.pin')" :help="__('signatures.pin_help')" data-test="pin" />
                <x-ui.form-input type="password" inputmode="numeric" autocomplete="new-password" wire:model="confirm" :label="__('signatures.confirm')" data-test="confirm" />
            </div>

            <div><x-ui.button tone="primary" icon="check" wire:click="save" data-test="save-signature">{{ __('signatures.save') }}</x-ui.button></div>
            <p class="text-xs text-secondary-medium dark:text-ink-muted">{{ __('signatures.privacy') }}</p>
        </x-ui.panel>
    @endif
</div>

@script
<script>
    Alpine.data('signaturePad', (wire) => ({
        drawing: false,
        init() { this.clear(); },
        ctx() { return this.$refs.pad.getContext('2d'); },
        point(event) {
            const box = this.$refs.pad.getBoundingClientRect();
            return [(event.clientX - box.left) * this.$refs.pad.width / box.width, (event.clientY - box.top) * this.$refs.pad.height / box.height];
        },
        clear() {
            this.ctx().clearRect(0, 0, this.$refs.pad.width, this.$refs.pad.height);
            wire.set('image', '', false);
        },
        start(event) {
            this.drawing = true;
            const ctx = this.ctx();
            ctx.lineWidth = 3; ctx.lineCap = 'round'; ctx.lineJoin = 'round';
            ctx.strokeStyle = getComputedStyle(this.$refs.pad).color;
            ctx.beginPath();
            ctx.moveTo(...this.point(event));
        },
        move(event) {
            if (! this.drawing) { return; }
            this.ctx().lineTo(...this.point(event));
            this.ctx().stroke();
        },
        end() {
            if (! this.drawing) { return; }
            this.drawing = false;
            wire.set('image', this.$refs.pad.toDataURL('image/png'), false);
        },
        load(event) {
            const file = event.target.files[0];
            if (! file) { return; }
            const picture = new Image();
            picture.onload = () => {
                const pad = this.$refs.pad, ctx = this.ctx();
                ctx.clearRect(0, 0, pad.width, pad.height);
                const scale = Math.min(pad.width / picture.width, pad.height / picture.height);
                const w = picture.width * scale, h = picture.height * scale;
                ctx.drawImage(picture, (pad.width - w) / 2, (pad.height - h) / 2, w, h);
                URL.revokeObjectURL(picture.src);
                wire.set('image', pad.toDataURL('image/png'), false);
            };
            picture.src = URL.createObjectURL(file);
        },
    }));
</script>
@endscript
