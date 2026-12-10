import React, { useState } from "react";
import {
  ActivityIndicator,
  Alert,
  Linking,
  Pressable,
  ScrollView,
  StyleSheet,
  Text,
  View,
} from "react-native";
import { NativeStackScreenProps } from "@react-navigation/native-stack";
import { apiRequest } from "../api/client";
import { startBackgroundTracking, stopBackgroundTracking } from "../location/backgroundTracker";
import { DeliveryOrder } from "../types/order";
import { RootStackParamList } from "../../App";

type Props = NativeStackScreenProps<RootStackParamList, "DeliveryDetail">;

export function DeliveryDetailScreen({ route, navigation }: Props) {
  const [order, setOrder] = useState<DeliveryOrder>(route.params.order);
  const [updating, setUpdating] = useState(false);

  const openMaps = () => {
    const url =
      order.ubicacion_maps_url ||
      `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(
        `${order.direccion_envio || ""} Perote Veracruz`
      )}`;
    Linking.openURL(url).catch(() =>
      Alert.alert("Error", "No se pudo abrir la aplicación de mapas.")
    );
  };

  const callCustomer = () => {
    if (!order.cliente_telefono) return;
    Linking.openURL(`tel:${order.cliente_telefono}`);
  };

  const updateStatus = async (nuevoEstado: "en_camino" | "entregado") => {
    setUpdating(true);
    try {
      if (nuevoEstado === "en_camino") {
        const granted = await startBackgroundTracking();
        if (!granted) {
          Alert.alert(
            "Permiso de ubicación",
            "Activa el permiso de ubicación 'Permitir siempre' para compartir tu ruta con el cliente."
          );
        }
      }

      const res = await apiRequest<{ pedido: DeliveryOrder }>(
        `/repartidor/pedidos/${order.id}/estado`,
        {
          method: "PATCH",
          body: JSON.stringify({ estado: nuevoEstado }),
        }
      );

      setOrder(res.pedido);

      if (nuevoEstado === "entregado") {
        await stopBackgroundTracking();
        Alert.alert(
          "Entrega completada",
          "Oficina fue notificada. Recuerda liquidar el pedido al regresar al restaurante.",
          [{ text: "OK", onPress: () => navigation.goBack() }]
        );
      }
    } catch (err: any) {
      Alert.alert("No se pudo actualizar", err?.message || "Intenta de nuevo.");
    } finally {
      setUpdating(false);
    }
  };

  return (
    <ScrollView style={styles.container} contentContainerStyle={styles.content}>
      <View style={styles.section}>
        <Text style={styles.sectionTitle}>Pedido #{order.folio}</Text>
        <Text style={styles.status}>{order.estado_label}</Text>
        <Text style={styles.text}>Cliente: {order.cliente_nombre}</Text>
        {order.cliente_telefono && (
          <Pressable onPress={callCustomer} style={styles.secondaryBtn}>
            <Text style={styles.secondaryBtnText}>Llamar: {order.cliente_telefono}</Text>
          </Pressable>
        )}
      </View>

      <View style={styles.section}>
        <Text style={styles.sectionTitle}>Dirección de entrega</Text>
        <Text style={styles.text}>
          {order.direccion_envio || (order.ubicacion_maps_url ? "Ubicación exacta GPS" : "Sin dirección")}
        </Text>
        {order.direccion_referencias && (
          <Text style={styles.muted}>Referencias: {order.direccion_referencias}</Text>
        )}
        <Pressable onPress={openMaps} style={styles.goldBtn}>
          <Text style={styles.goldBtnText}>Abrir navegación en Google Maps</Text>
        </Pressable>
      </View>

      <View style={styles.section}>
        <Text style={styles.sectionTitle}>Cobro al entregar</Text>
        <View style={styles.row}>
          <Text style={styles.muted}>Método de pago:</Text>
          <Text style={styles.highlight}>{order.metodo_pago.toUpperCase()}</Text>
        </View>
        <View style={styles.row}>
          <Text style={styles.muted}>Total a cobrar:</Text>
          <Text style={styles.total}>${Number(order.total).toFixed(2)} MXN</Text>
        </View>
        {order.metodo_pago === "efectivo" && order.pago_con ? (
          <View style={styles.row}>
            <Text style={styles.muted}>Paga con / Cambio:</Text>
            <Text style={styles.text}>
              ${Number(order.pago_con).toFixed(2)} (Cambio ${Number(order.cambio || 0).toFixed(2)})
            </Text>
          </View>
        ) : null}
        {order.metodo_pago === "transferencia" && (
          <Text style={styles.muted}>
            {order.pago_validado_at
              ? "Transferencia validada por oficina."
              : "Pendiente de validación por oficina."}
          </Text>
        )}
      </View>

      <View style={styles.section}>
        <Text style={styles.sectionTitle}>Productos ({order.items?.length || 0})</Text>
        {(order.items || []).map((it, idx) => (
          <View key={idx} style={styles.itemRow}>
            <Text style={styles.text}>
              {it.cantidad}x {it.nombre}
            </Text>
            {it.opciones_resumen ? <Text style={styles.muted}>{it.opciones_resumen}</Text> : null}
          </View>
        ))}
        {order.notas ? <Text style={styles.highlight}>Notas: {order.notas}</Text> : null}
      </View>

      {order.estado === "listo" && (
        <Pressable
          style={[styles.primaryBtn, updating && styles.disabled]}
          onPress={() => updateStatus("en_camino")}
          disabled={updating}
        >
          {updating ? (
            <ActivityIndicator color="#FFFFFF" />
          ) : (
            <Text style={styles.primaryBtnText}>Iniciar ruta (En camino)</Text>
          )}
        </Pressable>
      )}

      {order.estado === "en_camino" && (
        <Pressable
          style={[styles.doneBtn, updating && styles.disabled]}
          onPress={() => updateStatus("entregado")}
          disabled={updating}
        >
          {updating ? (
            <ActivityIndicator color="#0D0D0D" />
          ) : (
            <Text style={styles.doneBtnText}>Marcar como Entregado</Text>
          )}
        </Pressable>
      )}
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  container: { flex: 1, backgroundColor: "#0D0D0D" },
  content: { padding: 16, gap: 14, paddingBottom: 36 },
  section: {
    backgroundColor: "#1C1C1C",
    borderRadius: 16,
    padding: 16,
    borderWidth: 1,
    borderColor: "rgba(255,255,255,0.08)",
    gap: 8,
  },
  sectionTitle: {
    color: "#F2C777",
    fontSize: 11,
    fontWeight: "900",
    textTransform: "uppercase",
    letterSpacing: 1,
  },
  status: { color: "#FFFFFF", fontSize: 18, fontWeight: "900" },
  text: { color: "#FFFFFF", fontSize: 14, fontWeight: "600" },
  muted: { color: "#A3A3A3", fontSize: 12 },
  highlight: { color: "#F2C777", fontSize: 13, fontWeight: "800" },
  total: { color: "#F2C777", fontSize: 18, fontWeight: "900" },
  row: { flexDirection: "row", justifyContent: "space-between", alignItems: "center" },
  itemRow: { paddingVertical: 4, borderBottomWidth: 1, borderBottomColor: "rgba(255,255,255,0.05)" },
  goldBtn: {
    backgroundColor: "#F2C777",
    borderRadius: 12,
    paddingVertical: 12,
    alignItems: "center",
    marginTop: 4,
  },
  goldBtnText: { color: "#0D0D0D", fontWeight: "900", fontSize: 12, textTransform: "uppercase" },
  secondaryBtn: {
    borderWidth: 1,
    borderColor: "rgba(255,255,255,0.2)",
    borderRadius: 10,
    paddingVertical: 10,
    alignItems: "center",
  },
  secondaryBtnText: { color: "#FFFFFF", fontWeight: "800", fontSize: 12 },
  primaryBtn: {
    backgroundColor: "#D96725",
    borderRadius: 14,
    paddingVertical: 16,
    alignItems: "center",
  },
  primaryBtnText: { color: "#FFFFFF", fontWeight: "900", fontSize: 13, textTransform: "uppercase" },
  doneBtn: {
    backgroundColor: "#22C55E",
    borderRadius: 14,
    paddingVertical: 16,
    alignItems: "center",
  },
  doneBtnText: { color: "#0D0D0D", fontWeight: "900", fontSize: 13, textTransform: "uppercase" },
  disabled: { opacity: 0.6 },
});
