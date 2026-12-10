import React, { createContext, useContext, useEffect, useState } from "react";
import * as SecureStore from "expo-secure-store";
import { apiRequest, clearToken, getToken, saveToken } from "../api/client";
import { stopBackgroundTracking } from "../location/backgroundTracker";

const USER_KEY = "pop_repartidor_user";

export interface AuthUser {
  id: number;
  name: string;
  email: string;
  role: string;
}

interface AuthContextValue {
  user: AuthUser | null;
  loading: boolean;
  login: (loginValue: string, password: string) => Promise<void>;
  logout: () => Promise<void>;
}

const AuthContext = createContext<AuthContextValue | null>(null);

export function AuthProvider({ children }: { children: React.ReactNode }) {
  const [user, setUser] = useState<AuthUser | null>(null);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    (async () => {
      try {
        const [token, rawUser] = await Promise.all([
          getToken(),
          SecureStore.getItemAsync(USER_KEY),
        ]);
        if (token && rawUser) {
          setUser(JSON.parse(rawUser) as AuthUser);
        }
      } finally {
        setLoading(false);
      }
    })();
  }, []);

  const login = async (loginValue: string, password: string) => {
    const res = await apiRequest<{ user: AuthUser; token?: string; requires_2fa?: boolean }>(
      "/auth/login",
      {
        method: "POST",
        body: JSON.stringify({ login: loginValue.trim(), password }),
      }
    );

    if (res.requires_2fa || !res.token) {
      throw new Error("Tu cuenta requiere verificación 2FA o no devolvió token de acceso.");
    }

    if (res.user.role !== "repartidor" && res.user.role !== "admin") {
      throw new Error("Esta aplicación es exclusiva para repartidores de POP Perote.");
    }

    await saveToken(res.token);
    await SecureStore.setItemAsync(USER_KEY, JSON.stringify(res.user));
    setUser(res.user);
  };

  const logout = async () => {
    try {
      await stopBackgroundTracking();
      await apiRequest("/auth/logout", { method: "POST" });
    } catch {
      // Ignorar errores de red al cerrar sesión local
    } finally {
      await clearToken();
      await SecureStore.deleteItemAsync(USER_KEY);
      setUser(null);
    }
  };

  return (
    <AuthContext.Provider value={{ user, loading, login, logout }}>
      {children}
    </AuthContext.Provider>
  );
}

export function useAuth(): AuthContextValue {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error("useAuth debe usarse dentro de AuthProvider");
  return ctx;
}
