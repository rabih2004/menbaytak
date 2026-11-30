<x-filament-panels::page>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />

    @php($data = $this->getMapData())

    <div class="grid gap-4 sm:grid-cols-5">
        @foreach ([
            ['Drivers online', $data['counts']['drivers'], 'info'],
            ['Free drivers', $data['counts']['free'], 'success'],
            ['Active orders', $data['counts']['orders'], 'primary'],
            ['Late', $data['counts']['late'], 'danger'],
            ['Need a driver', $data['counts']['needs_driver'], 'warning'],
        ] as [$label, $value, $tone])
            <x-filament::section compact>
                <div class="text-xs text-gray-500">{{ __($label) }}</div>
                <div class="text-2xl font-semibold mt-1 text-{{ $tone === 'danger' && $value ? 'danger-600' : 'gray-950 dark:text-white' }}">{{ $value }}</div>
            </x-filament::section>
        @endforeach
    </div>

    <div
        wire:ignore
        x-data="liveMap(@js($data))"
        x-on:map-data.window="update($event.detail.data)"
        class="relative"
    >
        <div x-ref="map" style="height: 68vh; border-radius: .75rem; z-index: 0" class="ring-1 ring-gray-950/10 dark:ring-white/20"></div>

        <div class="absolute top-3 end-3 z-[400] rounded-lg bg-white/95 dark:bg-gray-900/95 shadow p-3 text-xs space-y-1.5">
            <div class="flex items-center gap-2"><span class="inline-block size-3 rounded-full" style="background:#15803D"></span>{{ __('Free driver') }}</div>
            <div class="flex items-center gap-2"><span class="inline-block size-3 rounded-full" style="background:#1D4ED8"></span>{{ __('Driver on a job') }}</div>
            <div class="flex items-center gap-2"><span class="inline-block size-3 rounded-sm" style="background:#C2410C"></span>{{ __('Active order (kitchen)') }}</div>
            <div class="flex items-center gap-2"><span class="inline-block size-3 rounded-sm" style="background:#BE123C"></span>{{ __('Late order') }}</div>
            <div class="flex items-center gap-2"><span class="inline-block size-3 rounded-full" style="background:#A855F7;opacity:.5"></span>{{ __('Search with no kitchen (7 days)') }}</div>
            <div class="pt-1 text-gray-400" x-text="'{{ __('Updated') }} ' + at"></div>
        </div>
    </div>

    <div wire:poll.15s="refreshMap"></div>

    @script
    <script>
        Alpine.data('liveMap', (initial) => ({
            map: null, layers: null, at: initial.at,
            async init() {
                if (! window.L) {
                    await new Promise((r) => { const s = document.createElement('script'); s.src = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js'; s.onload = r; document.head.appendChild(s); });
                }
                this.map = L.map(this.$refs.map, { zoomControl: false, attributionControl: false }).setView([33.8938, 35.5018], 13);
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap' }).addTo(this.map);
                L.control.attribution({ prefix: false }).addTo(this.map);
                this.layers = L.layerGroup().addTo(this.map);
                this.update(initial);
            },
            update(data) {
                this.at = data.at;
                this.layers.clearLayers();

                data.zones.forEach((z) => L.geoJSON(z.polygon, { style: { color: z.color, weight: 1.5, fillOpacity: .05 } }).bindTooltip(z.name).addTo(this.layers));
                data.unmet.forEach(([lat, lng]) => L.circleMarker([lat, lng], { radius: 6, stroke: false, fillColor: '#A855F7', fillOpacity: .35 }).addTo(this.layers));

                data.orders.forEach((o) => {
                    const color = o.late ? '#BE123C' : '#C2410C';
                    const k = L.circleMarker([o.kitchen.lat, o.kitchen.lng], { radius: 9, color: '#fff', weight: 2, fillColor: color, fillOpacity: 1 })
                        .bindPopup(`<b>${o.number}</b><br>${o.kitchen.name}<br>${o.status}${o.needs_driver ? '<br><b style="color:#BE123C">Needs a driver</b>' : ''}<br><a href="${o.url}">Open order →</a>`)
                        .addTo(this.layers);
                    if (o.dropoff) {
                        L.polyline([[o.kitchen.lat, o.kitchen.lng], [o.dropoff.lat, o.dropoff.lng]], { color, weight: 2, dashArray: '4 6', opacity: .7 }).addTo(this.layers);
                    }
                });

                data.drivers.forEach((d) => {
                    L.circleMarker([d.lat, d.lng], { radius: 7, color: '#fff', weight: 2, fillColor: d.busy ? '#1D4ED8' : '#15803D', fillOpacity: d.stale ? .4 : 1 })
                        .bindPopup(`<b>${d.name}</b><br>${d.vehicle ?? ''} · cash $${d.cash.toFixed(2)}${d.stale ? '<br><i>GPS stale</i>' : ''}<br><a href="${d.url}">Open driver →</a>`)
                        .addTo(this.layers);
                });
            },
        }));
    </script>
    @endscript
</x-filament-panels::page>
