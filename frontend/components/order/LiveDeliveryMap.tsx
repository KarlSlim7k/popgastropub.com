"use client";

import React, { useEffect, useRef } from "react";
import L from "leaflet";
import "leaflet/dist/leaflet.css";

interface Props {
  driverLat?: number | null;
  driverLng?: number | null;
  customerLat?: number | null;
  customerLng?: number | null;
  driverName?: string;
  updatedAt?: string | null;
}

const POP_RESTAURANT_COORDS: [number, number] = [19.56241, -97.24123];

function createBadgeIcon(label: string, bg: string, textColor = "#0D0D0D") {
  return L.divIcon({
    className: "",
    html: `<div style="background:${bg};color:${textColor};font-weight:900;font-size:11px;padding:4px 8px;border-radius:9999px;border:2px solid #0D0D0D;box-shadow:0 4px 12px rgba(0,0,0,0.45);white-space:nowrap;transform:translate(-50%,-50%);">${label}</div>`,
    iconSize: [0, 0],
    iconAnchor: [0, 0],
  });
}

export default function LiveDeliveryMap({
  driverLat,
  driverLng,
  customerLat,
  customerLng,
  driverName,
  updatedAt,
}: Props) {
  const containerRef = useRef<HTMLDivElement | null>(null);
  const mapRef = useRef<L.Map | null>(null);
  const driverMarkerRef = useRef<L.Marker | null>(null);

  const hasDriver = typeof driverLat === "number" && typeof driverLng === "number";
  const hasCustomer = typeof customerLat === "number" && typeof customerLng === "number";

  useEffect(() => {
    if (!containerRef.current || mapRef.current) return;

    const initialCenter: [number, number] = hasDriver
      ? [driverLat!, driverLng!]
      : hasCustomer
        ? [customerLat!, customerLng!]
        : POP_RESTAURANT_COORDS;

    const map = L.map(containerRef.current, {
      center: initialCenter,
      zoom: 15,
      zoomControl: true,
    });

    L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", {
      attribution: "&copy; OpenStreetMap",
      maxZoom: 19,
    }).addTo(map);

    L.marker(POP_RESTAURANT_COORDS, {
      icon: createBadgeIcon("POP Perote", "#732817", "#F2C777"),
    })
      .addTo(map)
      .bindPopup("POP Perote (Justo Sierra #11)");

    if (hasCustomer) {
      L.marker([customerLat!, customerLng!], {
        icon: createBadgeIcon("Tu destino", "#F2C777", "#0D0D0D"),
      })
        .addTo(map)
        .bindPopup("Tu ubicación de entrega");
    }

    mapRef.current = map;

    return () => {
      map.remove();
      mapRef.current = null;
      driverMarkerRef.current = null;
    };
  }, [hasCustomer, customerLat, customerLng]);

  useEffect(() => {
    const map = mapRef.current;
    if (!map) return;

    if (hasDriver) {
      const coords: [number, number] = [driverLat!, driverLng!];
      if (!driverMarkerRef.current) {
        driverMarkerRef.current = L.marker(coords, {
          icon: createBadgeIcon(`🛵 ${driverName || "Repartidor"}`, "#D96725", "#FFFFFF"),
        })
          .addTo(map)
          .bindPopup(driverName ? `Repartidor: ${driverName}` : "Repartidor en camino");
      } else {
        driverMarkerRef.current.setLatLng(coords);
      }

      const points: [number, number][] = [coords];
      if (hasCustomer) points.push([customerLat!, customerLng!]);
      if (points.length > 1) {
        map.fitBounds(L.latLngBounds(points), { padding: [45, 45], maxZoom: 16 });
      } else {
        map.panTo(coords);
      }
    }
  }, [hasDriver, driverLat, driverLng, hasCustomer, customerLat, customerLng, driverName]);

  return (
    <div className="space-y-2">
      <div
        ref={containerRef}
        className="w-full h-64 md:h-72 rounded-2xl overflow-hidden border border-white/10 z-0"
      />
      <div className="flex flex-wrap items-center justify-between gap-2 text-[11px] text-white/60">
        <span>
          {hasDriver
            ? `Ubicación en vivo de ${driverName || "tu repartidor"}`
            : "Esperando señal GPS del repartidor..."}
        </span>
        {updatedAt && (
          <span>Actualizado: {new Date(updatedAt).toLocaleTimeString("es-MX")}</span>
        )}
      </div>
    </div>
  );
}
