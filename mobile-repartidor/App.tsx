import React from "react";
import { ActivityIndicator, View } from "react-native";
import { NavigationContainer } from "@react-navigation/native";
import { createNativeStackNavigator } from "@react-navigation/native-stack";
import { StatusBar } from "expo-status-bar";
import { AuthProvider, useAuth } from "./src/auth/AuthContext";
import { DeliveriesScreen } from "./src/screens/DeliveriesScreen";
import { DeliveryDetailScreen } from "./src/screens/DeliveryDetailScreen";
import { LoginScreen } from "./src/screens/LoginScreen";
import { DeliveryOrder } from "./src/types/order";

export type RootStackParamList = {
  Login: undefined;
  Deliveries: undefined;
  DeliveryDetail: { order: DeliveryOrder };
};

const Stack = createNativeStackNavigator<RootStackParamList>();

function AppNavigator() {
  const { user, loading } = useAuth();

  if (loading) {
    return (
      <View style={{ flex: 1, backgroundColor: "#0D0D0D", justifyContent: "center", alignItems: "center" }}>
        <ActivityIndicator size="large" color="#F2C777" />
      </View>
    );
  }

  return (
    <Stack.Navigator
      screenOptions={{
        headerStyle: { backgroundColor: "#141414" },
        headerTintColor: "#F2C777",
        headerTitleStyle: { fontWeight: "900" },
        contentStyle: { backgroundColor: "#0D0D0D" },
      }}
    >
      {!user ? (
        <Stack.Screen name="Login" component={LoginScreen} options={{ headerShown: false }} />
      ) : (
        <>
          <Stack.Screen
            name="Deliveries"
            component={DeliveriesScreen}
            options={{ title: "Mis Entregas" }}
          />
          <Stack.Screen
            name="DeliveryDetail"
            component={DeliveryDetailScreen}
            options={({ route }) => ({ title: `Pedido #${route.params.order.folio}` })}
          />
        </>
      )}
    </Stack.Navigator>
  );
}

export default function App() {
  return (
    <AuthProvider>
      <NavigationContainer>
        <StatusBar style="light" />
        <AppNavigator />
      </NavigationContainer>
    </AuthProvider>
  );
}
