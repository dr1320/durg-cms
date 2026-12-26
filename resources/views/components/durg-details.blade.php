{{-- DURG-CMS 3.0.0: one details panel for every list of alerts, events and log lines.
     A row opens it with  @click="$store.details.show({ title, subtitle, severity, fields: [[label, value], ...], lines: [...], note })".
     Everything is shown as text (x-text), never as HTML: alert and log fields come from the firewalls. --}}
<script>
    document.addEventListener('alpine:init', () => {
        Alpine.store('details', {
            open: false, title: '', subtitle: '', severity: '', fields: [], lines: [], note: '', links: [],
            show(d) {
                this.title = String(d.title || ''); this.subtitle = String(d.subtitle || '');
                this.severity = String(d.severity || ''); this.note = String(d.note || '');
                this.fields = (d.fields || []).filter(f => f && f[1] !== null && f[1] !== undefined && String(f[1]) !== '')
                    .map(f => [String(f[0]), String(f[1])]);
                this.lines = (d.lines || []).map(String); this.links = (d.links || []).filter(l => l && l.href);
                this.open = true;
            },
            close() { this.open = false; },
            badge(s) {
                return s === 'critical' || s === 'high' ? 'bg-red-600 text-white'
                    : (s === 'medium' || s === 'warning' ? 'bg-orange-400 text-gray-900' : 'bg-gray-200 text-gray-800 dark:bg-gray-700 dark:text-gray-100');
            },
        });
    });
</script>
<div x-data x-show="$store.details.open" x-cloak class="fixed inset-0 z-50" @keydown.escape.window="$store.details.close()">
    <div class="absolute inset-0 bg-gray-900/60" @click="$store.details.close()" aria-hidden="true"></div>
    <aside class="absolute right-0 top-0 h-full w-full max-w-xl overflow-y-auto bg-white dark:bg-gray-800 border-l border-gray-200 dark:border-gray-700 p-6 space-y-4 text-gray-900 dark:text-gray-100"
        role="dialog" aria-modal="true" aria-labelledby="durg-details-title">
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <span x-show="$store.details.severity" class="text-[11px] font-bold uppercase tracking-wide rounded px-2 py-0.5" :class="$store.details.badge($store.details.severity)" x-text="$store.details.severity"></span>
                <h2 id="durg-details-title" class="text-lg font-semibold mt-2 break-words" x-text="$store.details.title"></h2>
                <p class="text-sm text-gray-500 dark:text-gray-400 break-words" x-text="$store.details.subtitle"></p>
            </div>
            <button type="button" @click="$store.details.close()" class="text-sm px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600" aria-label="{{ __('Close details') }}">{{ __('Close') }}</button>
        </div>
        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm">
            <template x-for="(f, i) in $store.details.fields" :key="i">
                <div class="rounded-md border border-gray-200 dark:border-gray-700 p-2 min-w-0">
                    <dt class="text-xs text-gray-500 dark:text-gray-400" x-text="f[0]"></dt>
                    <dd class="font-mono text-xs break-all mt-0.5" x-text="f[1]"></dd>
                </div>
            </template>
        </dl>
        <div x-show="$store.details.lines.length">
            <h3 class="text-sm font-semibold mb-1">{{ __('Raw') }}</h3>
            <pre class="rounded-md border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 p-3 font-mono text-xs whitespace-pre-wrap break-all"><template x-for="(l, i) in $store.details.lines" :key="i"><span x-text="l + '\n'"></span></template></pre>
        </div>
        <p x-show="$store.details.note" class="text-sm" x-text="$store.details.note"></p>
        <div class="flex flex-wrap gap-2" x-show="$store.details.links.length">
            <template x-for="(l, i) in $store.details.links" :key="i">
                <a :href="l.href" class="text-sm font-medium px-3 py-1.5 rounded-md bg-indigo-600 hover:bg-indigo-700 text-white" x-text="l.label"></a>
            </template>
        </div>
    </aside>
</div>
