"use client";

import { useCallback, useEffect, useRef } from "react";
import type * as Leaflet from "leaflet";
import "leaflet/dist/leaflet.css";

export type MapMarker = { id: string; lat: number; lng: number; kind: "kitchen" | "home" | "driver"; label?: string };

const BEIRUT: [number, number] = [33.8938, 35.5018];

const pinHtml = (kind: MapMarker["kind"]) => {
  const colors = { kitchen: "#C2410C", home: "#2A1D15", driver: "#4D7C0F" };
  const glyph = {
    kitchen: '<path d="M8 3 2 8v7h12V8L8 3Z" fill="#fff"/>',
    home: '<circle cx="8" cy="8" r="3.5" fill="#fff"/>',
    driver: '<path d="M3 11h10l-1.5-4h-7L3 11Zm1 1.5a1.5 1.5 0 1 0 3 0m2 0a1.5 1.5 0 1 0 3 0" stroke="#fff" stroke-width="1.4" fill="none"/>',
  };
  return `<div style="width:34px;height:34px;border-radius:50% 50% 50% 0;transform:rotate(-45deg);background:${colors[kind]};box-shadow:0 6px 14px -4px rgba(0,0,0,.45);display:grid;place-items:center;border:2px solid #fff">
    <svg width="16" height="16" viewBox="0 0 16 16" style="transform:rotate(45deg)">${glyph[kind]}</svg></div>`;
};

/**
 * Lightweight Leaflet map (OpenStreetMap tiles; no API key needed).
 * - markers: static pins
 * - draggable: one movable pin reporting its position (address picker)
 * - route: a line between points (order tracking)
 */
export function MapView({
  markers = [],
  draggable,
  onMove,
  route,
  className = "h-72",
  zoom = 15,
}: {
  markers?: MapMarker[];
  draggable?: { lat: number; lng: number };
  onMove?: (pos: { lat: number; lng: number }) => void;
  route?: [number, number][];
  className?: string;
  zoom?: number;
}) {
  const el = useRef<HTMLDivElement>(null);
  const map = useRef<Leaflet.Map | null>(null);
  const L = useRef<typeof Leaflet | null>(null);
  const layer = useRef<Leaflet.LayerGroup | null>(null);
  const pin = useRef<Leaflet.Marker | null>(null);
  const resize = useRef<ResizeObserver | null>(null);
  const moveRef = useRef(onMove);
  const start = useRef(draggable ?? markers[0] ?? { lat: BEIRUT[0], lng: BEIRUT[1] });
  const hasPin = useRef(Boolean(draggable));

  const draw = useCallback(() => {
    const leaflet = L.current;
    if (!leaflet || !layer.current || !map.current) return;

    layer.current.clearLayers();

    markers.forEach((m) => {
      const marker = leaflet.marker([m.lat, m.lng], { icon: leaflet.divIcon({ html: pinHtml(m.kind), className: "", iconSize: [34, 34], iconAnchor: [17, 34] }) });
      if (m.label) marker.bindTooltip(m.label, { direction: "top", offset: [0, -30] });
      marker.addTo(layer.current!);
    });

    if (route && route.length > 1) {
      leaflet.polyline(route, { color: "#C2410C", weight: 4, opacity: 0.75, dashArray: "6 8" }).addTo(layer.current);
    }

    if (!hasPin.current && markers.length > 1) {
      map.current.fitBounds(leaflet.latLngBounds(markers.map((m) => [m.lat, m.lng])), { padding: [40, 40], maxZoom: 16 });
    }
  }, [markers, route]);

  const drawRef = useRef(draw);

  useEffect(() => {
    moveRef.current = onMove;
  }, [onMove]);

  useEffect(() => {
    drawRef.current = draw;
    draw();
  }, [draw]);

  // Create the map once
  useEffect(() => {
    let cancelled = false;

    import("leaflet").then((leaflet) => {
      if (cancelled || !el.current || map.current) return;
      L.current = leaflet;

      // No +/− buttons (pinch / scroll zoom stay); attribution without the Leaflet prefix
      map.current = leaflet.map(el.current, { zoomControl: false, attributionControl: false }).setView([start.current.lat, start.current.lng], zoom);
      leaflet.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", { maxZoom: 19, attribution: "&copy; OpenStreetMap" }).addTo(map.current);
      leaflet.control.attribution({ prefix: false }).addTo(map.current);
      layer.current = leaflet.layerGroup().addTo(map.current);

      if (hasPin.current) {
        pin.current = leaflet
          .marker([start.current.lat, start.current.lng], { draggable: true, icon: leaflet.divIcon({ html: pinHtml("home"), className: "", iconSize: [34, 34], iconAnchor: [17, 34] }) })
          .addTo(map.current);
        pin.current.on("dragend", () => {
          const p = pin.current!.getLatLng();
          moveRef.current?.({ lat: p.lat, lng: p.lng });
        });
        map.current.on("click", (e: Leaflet.LeafletMouseEvent) => {
          pin.current?.setLatLng(e.latlng);
          moveRef.current?.({ lat: e.latlng.lat, lng: e.latlng.lng });
        });
      }

      drawRef.current();

      // Maps inside a dialog or a tab start at 0×0: re-measure whenever the box changes size,
      // otherwise only the first tile loads and the rest stays grey
      resize.current = new ResizeObserver(() => map.current?.invalidateSize());
      resize.current.observe(el.current);
    });

    return () => {
      cancelled = true;
      resize.current?.disconnect();
      map.current?.remove();
      map.current = null;
    };
  }, [zoom]);

  // Keep the draggable pin in sync when the position changes from outside (e.g. "use my location")
  const lat = draggable?.lat;
  const lng = draggable?.lng;
  useEffect(() => {
    if (lat === undefined || lng === undefined || !pin.current || !map.current) return;
    const cur = pin.current.getLatLng();
    if (Math.abs(cur.lat - lat) > 1e-6 || Math.abs(cur.lng - lng) > 1e-6) {
      pin.current.setLatLng([lat, lng]);
      map.current.setView([lat, lng], Math.max(map.current.getZoom(), 16));
    }
  }, [lat, lng]);

  return <div ref={el} className={`${className} w-full overflow-hidden rounded-[var(--radius-card)] bg-sand`} />;
}
