{{-- An account's balance in its own currency and its average rate, as two cells of a chart tree row. --}}
@if (isset($ownCurrency[$code]))
    <span class="fin-num" data-label="{{ __('chart.balance_own') }}" data-test="own-{{ $code }}"><x-money :amount="$ownCurrency[$code]['amount']" :currency="$ownCurrency[$code]['currency']" /></span>
    <span class="fin-num" dir="ltr" data-label="{{ __('chart.average_rate') }}" data-test="rate-{{ $code }}">{{ $ownCurrency[$code]['rate_label'] }}</span>
@else
    <span class="fin-num text-ink-muted max-md:hidden">—</span>
    <span class="fin-num text-ink-muted max-md:hidden">—</span>
@endif
