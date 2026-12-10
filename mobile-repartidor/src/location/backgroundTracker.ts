import * as Location from "expo-location";
import * as TaskManager from "expo-task-manager";
import { apiRequest, getToken } from "../api/client";

export const LOCATION_TASK_NAME = "pop-repartidor-background-location";

TaskManager.defineTask(LOCATION_TASK_NAME, async ({ data, error }) => {
  if (error || !data) return;

  const { locations } = data as { locations?: Location.LocationObject[] };
  const latest = locations?.[locations.length - 1];
  if (!latest) return;

  const token = await getToken();
  if (!token) return;

  try {
    await apiRequest("/repartidor/ubicacion", {
      method: "POST",
      body: JSON.stringify({
        lat: Number(latest.coords.latitude.toFixed(7)),
        lng: Number(latest.coords.longitude.toFixed(7)),
      }),
    });
  } catch {
    // Silencioso en segundo plano; se reintenta en la siguiente actualización
  }
});

export async function startBackgroundTracking(): Promise<boolean> {
  const fg = await Location.requestForegroundPermissionsAsync();
  if (fg.status !== "granted") {
    return false;
  }

  const bg = await Location.requestBackgroundPermissionsAsync();
  if (bg.status !== "granted") {
    return false;
  }

  const alreadyRunning = await Location.hasStartedLocationUpdatesAsync(LOCATION_TASK_NAME);
  if (alreadyRunning) return true;

  await Location.startLocationUpdatesAsync(LOCATION_TASK_NAME, {
    accuracy: Location.Accuracy.Balanced,
    timeInterval: 12000,
    distanceInterval: 25,
    foregroundService: {
      notificationTitle: "POP Repartidor",
      notificationBody: "Compartiendo tu ubicación de entrega en tiempo real.",
      notificationColor: "#D96725",
    },
  });

  return true;
}

export async function stopBackgroundTracking(): Promise<void> {
  const running = await Location.hasStartedLocationUpdatesAsync(LOCATION_TASK_NAME);
  if (running) {
    await Location.stopLocationUpdatesAsync(LOCATION_TASK_NAME);
  }
}
