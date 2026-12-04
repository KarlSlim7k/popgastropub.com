"use client";

import React, { useState, useEffect } from 'react';
import { useAuth } from "@/lib/auth-provider";
import { fetchWithAuth } from "@/lib/api";
import { toast } from "sonner";

interface MenuItem {
  id: number;
  nombre?: string;
  name?: string;
  categoria?: string;
  category?: string;
  precio?: number;
  price?: number;
  disponible?: boolean;
  active?: boolean;
  orden_en_linea?: boolean;
  onlineOrderable?: boolean;
  stock?: number;
}

export default function StaffMenuPage() {
  const { session } = useAuth();
  const [items, setItems] = useState<MenuItem[]>([]);
  const [activeCategory, setActiveCategory] = useState("Todos");
  const [search, setSearch] = useState("");
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  const fetchStaffMenu = async () => {
    if (!session?.token) return;
    setLoading(true);
    try {
      const data = await fetchWithAuth<any>('/staff/menu?scope=all', session.token);
      const list = Array.isArray(data) ? data : data.data ?? [];
      setItems(list);
    } catch (e: any) {
      setError(e.message || 'Error al cargar menú');
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    fetchStaffMenu();
  }, [session?.token]);

  const toggleDisponibilidad = async (id: number, current: boolean) => {
    if (!session?.token) return;
    try {
      const res = await fetchWithAuth<any>(`/staff/menu/${id}/disponibilidad`, session.token, {
        method: "PATCH",
        body: JSON.stringify({ disponible: !current }),
      });
      const nextVal = res.disponible !== undefined ? res.disponible : !current;
      setItems(prev => prev.map(i => i.id === id ? { ...i, disponible: nextVal, active: nextVal } : i));
      toast.success("Disponibilidad actualizada");
    } catch {
      toast.error("Error al actualizar disponibilidad");
    }
  };

  const toggleOrdenEnLinea = async (id: number, current: boolean) => {
    if (!session?.token) return;
    try {
      const res = await fetchWithAuth<any>(`/staff/menu/${id}/orden-en-linea`, session.token, {
        method: "PATCH",
        body: JSON.stringify({ orden_en_linea: !current }),
      });
      const nextVal = res.orden_en_linea !== undefined ? res.orden_en_linea : !current;
      setItems(prev => prev.map(i => i.id === id ? { ...i, orden_en_linea: nextVal, onlineOrderable: nextVal } : i));
      toast.success("Orden en línea actualizada");
    } catch {
      toast.error("Error al actualizar orden en línea");
    }
  };

  const categories = ["Todos", ...Array.from(new Set(items.map(i => i.categoria || i.category).filter(Boolean)))].filter((c): c is string => typeof c === 'string');
  const filtered = items.filter(i => {
    const cat = i.categoria || i.category || "";
    const name = i.nombre || i.name || "";
    const matchCat = activeCategory === "Todos" || cat === activeCategory;
    const matchSearch = !search || name.toLowerCase().includes(search.toLowerCase());
    return matchCat && matchSearch;
  });

  return (
    <main className="pt-24 lg:pt-20 p-6 lg:p-10 min-h-screen bg-pop-black">
      <header className="mb-10">
        <h1 className="text-4xl lg:text-5xl font-black tracking-tighter text-white font-epilogue uppercase">Consulta y Estado de Carta</h1>
        <p className="text-gray-400 mt-3 text-base font-manrope">Activa o pausa disponibilidad y pedidos en línea en tiempo real.</p>
      </header>

      {loading ? (
        <div className="flex items-center justify-center py-20">
          <div className="w-8 h-8 border-2 border-pop-gold border-t-transparent rounded-full animate-spin" />
        </div>
      ) : error ? (
        <div className="text-center py-20">
          <p className="text-red-400 text-sm mb-4">{error}</p>
          <button onClick={fetchStaffMenu} className="px-6 py-3 bg-pop-gold text-pop-black font-black uppercase text-xs tracking-widest rounded-lg">Reintentar</button>
        </div>
      ) : (
      <>
        <div className="mb-6">
          <input
            type="text"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Buscar platillo o bebida..."
            className="w-full max-w-md bg-pop-cardGreen border border-white/10 rounded-lg px-4 py-3 text-sm text-white placeholder-gray-500 focus:outline-none focus:border-pop-gold/50"
          />
        </div>

        <div className="flex overflow-x-auto gap-4 mb-8 pb-4 no-scrollbar">
          {categories.map((cat) => (
            <button
              key={cat}
              onClick={() => setActiveCategory(cat)}
              className={`px-6 py-2.5 rounded-full text-[10px] font-black uppercase tracking-widest transition-all whitespace-nowrap ${
                activeCategory === cat ? "bg-pop-gold text-pop-black shadow-lg" : "bg-white/5 text-gray-400 hover:text-white"
              }`}
            >
              {cat}
            </button>
          ))}
        </div>

        <section className="bg-pop-cardGreen p-8 rounded-xl border border-white/5">
          <div className="overflow-x-auto">
            <table className="w-full text-left">
              <thead>
                <tr className="border-b border-white/5 text-[10px] uppercase tracking-[0.2em] text-gray-500">
                  <th className="pb-4 font-bold">Platillo / Bebida</th>
                  <th className="pb-4 font-bold">Categoría</th>
                  <th className="pb-4 font-bold">Precio</th>
                  <th className="pb-4 font-bold text-center">Disponible</th>
                  <th className="pb-4 text-right font-bold">Orden en Línea</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-white/5">
                {filtered.map((item) => {
                  const name = item.nombre || item.name || "Item";
                  const cat = item.categoria || item.category || "General";
                  const price = item.precio || item.price || 0;
                  const isDisp = item.disponible !== false && item.active !== false;
                  const isOnline = item.orden_en_linea !== false && item.onlineOrderable !== false;

                  return (
                    <tr key={item.id} className="hover:bg-white/[0.02] transition-colors group">
                      <td className="py-6">
                        <span className="text-lg font-bold text-white group-hover:text-pop-gold transition-colors">{name}</span>
                      </td>
                      <td className="py-6">
                        <span className="text-[10px] font-black uppercase tracking-widest text-pop-orange/80">{cat}</span>
                      </td>
                      <td className="py-6 font-mono text-white font-bold">${price.toFixed(2)}</td>
                      <td className="py-6 text-center">
                        <button
                          onClick={() => toggleDisponibilidad(item.id, isDisp)}
                          className={`px-3.5 py-1.5 rounded-full text-[9px] font-black uppercase tracking-widest transition-all ${
                            isDisp ? "bg-green-500/10 text-green-400 border border-green-500/20" : "bg-red-500/10 text-red-400 border border-red-500/20"
                          }`}
                        >
                          {isDisp ? "Disponible" : "Agotado"}
                        </button>
                      </td>
                      <td className="py-6 text-right">
                        <button
                          onClick={() => toggleOrdenEnLinea(item.id, isOnline)}
                          className={`px-3.5 py-1.5 rounded-full text-[9px] font-black uppercase tracking-widest transition-all ${
                            isOnline ? "bg-pop-gold/10 text-pop-gold border border-pop-gold/30" : "bg-gray-800 text-gray-400 border border-white/5"
                          }`}
                        >
                          {isOnline ? "En Línea ON" : "En Línea OFF"}
                        </button>
                      </td>
                    </tr>
                  );
                })}
                {filtered.length === 0 && (
                  <tr>
                    <td colSpan={5} className="py-10 text-center text-gray-500 text-xs uppercase">Sin platillos encontrados</td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>
        </section>
      </>
      )}
    </main>
  );
}
