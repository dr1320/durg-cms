<p class="text-sm {{ $stale ? 'text-amber-700 dark:text-amber-300' : 'text-gray-500 dark:text-gray-400' }}">
    @if ($intel){{ __('Vulnerability pack of') }} {{ \Illuminate\Support\Carbon::parse($intel['created'])->toDateString() }} ({{ trans_choice('{0} today|{1} 1 day old|[2,*] :count days old', $age) }}).@if ($stale) {{ __('It is old: newer vulnerabilities are missing here.') }}@endif
    @else{{ __('No vulnerability pack has been imported yet (durgctl intel-key, durgctl intel-import).') }}@endif
</p>
