{{-- Draw / edit a delivery-zone polygon. Stores GeoJSON {type: Polygon, coordinates: [[[lng, lat], ...]]}. --}}
<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <link rel="stylesheet" href="https://unpkg.com/leaflet-draw@1.0.4/dist/leaflet.draw.css" />

    <div
        wire:ignore
        x-data="{
            state: $wire.$entangle(@js($getStatePath())),
            map: null,
            layer: null,
            async init() {
                await this.load('https://unpkg.com/leaflet@1.9.4/dist/leaflet.js', () => window.L);
                await this.load('https://unpkg.com/leaflet-draw@1.0.4/dist/leaflet.draw.js', () => window.L && L.Control.Draw);

                this.map = L.map(this.$refs.map, { zoomControl: false, attributionControl: false }).setView([33.8938, 35.5018], 13);
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    maxZoom: 19, attribution: '&copy; OpenStreetMap',
                }).addTo(this.map);
                L.control.attribution({ prefix: false }).addTo(this.map);

                const drawn = new L.FeatureGroup().addTo(this.map);

                if (this.state && this.state.coordinates) {
                    this.layer = L.geoJSON(this.state, { style: { color: '#C2410C' } }).getLayers()[0];
                    drawn.addLayer(this.layer);
                    this.map.fitBounds(this.layer.getBounds(), { padding: [20, 20] });
                }

                this.map.addControl(new L.Control.Draw({
                    draw: { polygon: { shapeOptions: { color: '#C2410C' } }, rectangle: { shapeOptions: { color: '#C2410C' } },
                            polyline: false, circle: false, marker: false, circlemarker: false },
                    edit: { featureGroup: drawn },
                }));

                const save = (layer) => { this.state = layer.toGeoJSON().geometry; };

                this.map.on(L.Draw.Event.CREATED, (e) => { drawn.clearLayers(); drawn.addLayer(e.layer); save(e.layer); });
                this.map.on(L.Draw.Event.EDITED, (e) => e.layers.eachLayer(save));
                this.map.on(L.Draw.Event.DELETED, () => { this.state = null; });

                setTimeout(() => this.map.invalidateSize(), 200);
            },
            load(src, ready) {
                return new Promise((resolve) => {
                    if (ready()) return resolve();
                    const s = document.createElement('script');
                    s.src = src; s.onload = resolve;
                    document.head.appendChild(s);
                });
            },
        }"
    >
        <div x-ref="map" style="height: 420px; border-radius: .75rem; z-index: 0" class="ring-1 ring-gray-950/10 dark:ring-white/20"></div>
        <p class="mt-2 text-xs text-gray-500">Draw the zone with the polygon or rectangle tool. Zones must not overlap.</p>
    </div>
</x-dynamic-component>
