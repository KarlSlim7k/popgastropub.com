import React, { useCallback, useEffect, useState } from "react";
import {
  ActivityIndicator,
  FlatList,
  Pressable,
  RefreshControl,
  StyleSheet,
  Text,
  View,
} from "react-native";
import { NativeStackScreenProps } from "@react-navigation/native-stack";
import { apiRequest } from "../api/client";
import { useAuth } from "../auth/AuthContext";
import { startBackgroundTracking, stopBackgroundTracking } from "../location/backgroundTracker";
import { registerForPushNotifications } from "../notifications/pushSetup";
import { DeliveryOrder } from "../types/order";
import { RootStackParamList } from "../../App";

type Props = NativeStackScreenProps<RootStackParamList, "Deliveries">;

export function DeliveriesScreen({ navigation }: Props) {
  const { user, logout } = useAuth();
  const [orders, setOrders] = useState<DeliveryOrder[]>([]);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [gpsActive, setGpsActive] = useState(false);

  const loadOrders = useCallback(async () => {
    try {
      const res = await apiRequest<{ data: DeliveryOrder[] }>("/repartidor/pedidos");
      const list = res.data || [];
      setOrders(list);

      const hasInTransit = list.some((o) => o.estado === "en_camino");
      if (hasInTransit) {
        const started = await startBackgroundTracking();
        setGpsActive(started);
      } else {
        await stopBackgroundTracking();
        setGpsActive(false);
      }
    } catch {
      // Mantiene la última lista en pantalla si falla temporalmente la red
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  }, []);

  useEffect(() => {
    registerForPushNotifications();
  }, []);

  useEffect(() => {
    const unsubscribe = navigation.addListener("focus", () => {
      loadOrders();
    });
    loadOrders();
    const timer = setInterval(loadOrders, 15000);
    return () => {
      unsubscribe();
      clearInterval(timer);
    };
  }, [navigation, loadOrders]);

  const onRefresh = () => {
    setRefreshing(true);
    loadOrders();
  };

  return (
    <View style={styles.container}>
      <View style={styles.header}>
        <View>
          <Text style={styles.greeting}>Hola, {user?.name}</Text>
          <Text style={styles.gpsStatus}>
            {gpsActive ? "GPS en vivo activo (en ruta)" : "GPS en espera de ruta"}
          </Text>
        </View>
        <Pressable onPress={logout} style={styles.logoutBtn}>
          <Text style={styles.logoutText}>Salir</Text>
        </Pressable>
      </View>

      {loading ? (
        <View style={styles.center}>
          <ActivityIndicator size="large" color="#F2C777" />
        </View>
      ) : (
        <FlatList
          data={orders}
          keyExtractor={(item) => String(item.id)}
          refreshControl={
            <RefreshControl refreshing={refreshing} onRefresh={onRefresh} tintColor="#F2C777" />
          }
          contentContainerStyle={styles.list}
          ListEmptyComponent={
            <View style={styles.empty}>
              <Text style={styles.emptyTitle}>Sin entregas asignadas</Text>
              <Text style={styles.emptyText}>
                Cuando oficina te asigne un pedido a domicilio aparecerá aquí.
              </Text>
            </View>
          }
          renderItem={({ item }) => (
            <Pressable
              style={styles.card}
              onPress={() => navigation.navigate("DeliveryDetail", { order: item })}
            >
              <View style={styles.cardTop}>
                <Text style={styles.folio}>#{item.folio}</Text>
                <View
                  style={[
                    styles.badge,
                    item.estado === "en_camino"
                      ? styles.badgeTransit
                      : item.estado === "entregado"
                        ? styles.badgeDone
                        : styles.badgeReady,
                  ]}
                >
                  <Text style={styles.badgeText}>{item.estado_label}</Text>
                </View>
              </View>

              <Text style={styles.client}>{item.cliente_nombre}</Text>
              <Text style={styles.address} numberOfLines={2}>
                {item.direccion_envio || (item.ubicacion_maps_url ? "Ubicación exacta GPS" : "Sin dirección")}
              </Text>

              <View style={styles.cardBottom}>
                <Text style={styles.total}>${Number(item.total).toFixed(2)} MXN</Text>
                <Text style={styles.payment}>{item.metodo_pago.toUpperCase()}</Text>
              </View>
            </Pressable>
          )}
        />
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  container: { flex: 1, backgroundColor: "#0D0D0D" },
  header: {
    paddingHorizontal: 18,
    paddingTop: 14,
    paddingBottom: 12,
    borderBottomWidth: 1,
    borderBottomColor: "rgba(255,255,255,0.08)",
    flexDirection: "row",
    justifyContent: "space-between",
    alignItems: "center",
  },
  greeting: { color: "#FFFFFF", fontSize: 18, fontWeight: "900" },
  gpsStatus: { color: "#F2C777", fontSize: 11, fontWeight: "700", marginTop: 2 },
  logoutBtn: {
    borderWidth: 1,
    borderColor: "#732817",
    paddingHorizontal: 12,
    paddingVertical: 6,
    borderRadius: 10,
  },
  logoutText: { color: "#F2C894", fontSize: 11, fontWeight: "800", textTransform: "uppercase" },
  center: { flex: 1, justifyContent: "center", alignItems: "center" },
  list: { padding: 16, gap: 12 },
  empty: { paddingTop: 60, alignItems: "center", gap: 6 },
  emptyTitle: { color: "#FFFFFF", fontSize: 16, fontWeight: "900" },
  emptyText: { color: "#888", fontSize: 13, textAlign: "center", paddingHorizontal: 24 },
  card: {
    backgroundColor: "#1C1C1C",
    borderRadius: 16,
    padding: 16,
    borderWidth: 1,
    borderColor: "rgba(255,255,255,0.08)",
    gap: 8,
  },
  cardTop: { flexDirection: "row", justifyContent: "space-between", alignItems: "center" },
  folio: { color: "#FFFFFF", fontSize: 16, fontWeight: "900" },
  badge: { paddingHorizontal: 10, paddingVertical: 4, borderRadius: 8 },
  badgeTransit: { backgroundColor: "rgba(217,103,37,0.25)" },
  badgeDone: { backgroundColor: "rgba(34,197,94,0.2)" },
  badgeReady: { backgroundColor: "rgba(242,199,119,0.2)" },
  badgeText: { color: "#F2C777", fontSize: 10, fontWeight: "900", textTransform: "uppercase" },
  client: { color: "#FFFFFF", fontSize: 14, fontWeight: "700" },
  address: { color: "#A3A3A3", fontSize: 12 },
  cardBottom: {
    flexDirection: "row",
    justifyContent: "space-between",
    alignItems: "center",
    paddingTop: 8,
    borderTopWidth: 1,
    borderTopColor: "rgba(255,255,255,0.06)",
  },
  total: { color: "#F2C777", fontSize: 16, fontWeight: "900" },
  payment: { color: "#D4D4D4", fontSize: 11, fontWeight: "800" },
});
