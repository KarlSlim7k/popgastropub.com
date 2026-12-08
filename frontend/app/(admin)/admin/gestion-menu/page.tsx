"use client";

import Image from "next/image";
import { useState, useEffect } from "react";
import { toast } from "sonner";
import { fetchWithAuth } from "@/lib/api";
import { getAuthSession } from "@/lib/auth-session";
import { ImageUpload } from "@/components/ui/ImageUpload";
import { Icon } from "@/components/ui/Icon";
import { IconPicker } from "@/components/ui/IconPicker";
import { CATEGORY_ICONS, categoryIcon } from "@/lib/category-icons";

interface OptionItem {
  /** Se conserva al editar: los pedidos y carritos guardan este id. */
  id?: string;
  name: string;
  price_extra: number;
  disponible?: boolean;
  /** Tipo Bar Stars de esta opción (p. ej. jarra = pitcher); vacío = el del producto. */
  bar_type?: string | null;
}

interface OptionGroup {
  id?: string;
  group_name: string;
  required: boolean;
  multiple: boolean;
  min: number;
  max: number;
  options: OptionItem[];
}

interface MenuItem {
  id: string | number;
  name: string;
  description: string;
  category: string;
  bar_type: string | null;
  ranking_points: number;
  kitchenStation?: "cocina" | "barra" | "barra2" | null;
  price: number;
  cost: number;
  stock: number;
  status: "available" | "low" | "out";
  active: boolean;
  featured: boolean;
  image: string;
  onlineOrderable?: boolean;
  prepTimeMinutes?: number;
  optionGroups?: OptionGroup[];
  grupos_opciones?: OptionGroup[];
  allergens: string[];
}

const BEVERAGE_CATEGORIES = ["BEBIDAS.", "MIXOLOGIA", "Bebidas", "Mixología", "Coctelería"];

interface CategoryModel {
  id: number;
  name: string;
  slug?: string;
  emoji?: string;
  visible_online?: boolean;
  is_bar_stars?: boolean;
  estacion?: "cocina" | "barra" | "barra2";
  sort_order?: number;
}

/** Id único para grupos u opciones nuevas: el servidor no debe numerarlas por posición. */
function nuevoId(prefijo: "g" | "o"): string {
  return `${prefijo}_${Date.now().toString(36)}${Math.random().toString(36).slice(2, 7)}`;
}

interface DrinkType {
  id: number;
  slug: string;
  label: string;
  points: number;
  icon: string;
  active: boolean;
  sort_order: number;
}

export default function AdminGestionMenuPage() {
  const [activeSubTab, setActiveSubTab] = useState<"productos" | "categorias">("productos");
  const [searchTerm, setSearchTerm] = useState("");
  const [selectedCategoryFilter, setSelectedCategoryFilter] = useState("Todos"); // "Todos" | "En Línea" | "Bebidas Bar Stars" | category name
  
  const [menuItems, setMenuItems] = useState<MenuItem[]>([]);
  const [categories, setCategories] = useState<CategoryModel[]>([]);
  const [drinkTypes, setDrinkTypes] = useState<DrinkType[]>([]);
  const [loading, setLoading] = useState(true);

  // Product modal
  const [showModal, setShowModal] = useState(false);
  const [editingItem, setEditingItem] = useState<MenuItem | null>(null);
  const [form, setForm] = useState<Partial<MenuItem>>({
    name: "",
    description: "",
    category: "",
    bar_type: null,
    ranking_points: 0,
    kitchenStation: null,
    price: 0,
    cost: 0,
    stock: 100,
    status: "available",
    active: true,
    featured: false,
    image: "",
    onlineOrderable: true,
    prepTimeMinutes: 20,
    optionGroups: [],
    allergens: [],
  });

  // Category modal
  const [showCatModal, setShowCatModal] = useState(false);
  const [editingCat, setEditingCat] = useState<CategoryModel | null>(null);
  const [catForm, setCatForm] = useState<Partial<CategoryModel>>({
    name: "",
    emoji: "",
    visible_online: true,
    is_bar_stars: false,
  });

  const fetchData = async () => {
    const session = getAuthSession();
    if (!session) return;
    setLoading(true);
    try {
      const [menuRes, catRes, drinkRes] = await Promise.all([
        fetchWithAuth<any>("/admin/menu?all=true&scope=all", session.token).catch(() => []),
        fetchWithAuth<any>("/admin/menu-categorias", session.token).catch(() => []),
        fetchWithAuth<any>("/admin/drink-types", session.token).catch(() => []),
      ]);

      const items = Array.isArray(menuRes) ? menuRes : menuRes.data ?? [];
      setMenuItems(items);

      const cats = Array.isArray(catRes) ? catRes : catRes.data ?? [];
      setCategories(cats);

      const drinks = Array.isArray(drinkRes) ? drinkRes.filter((t: DrinkType) => t.active) : [];
      setDrinkTypes(drinks);
    } catch {
      toast.error("Error al cargar datos del menú");
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    fetchData();
  }, []);

  const openCreateProduct = () => {
    setEditingItem(null);
    const defaultCat = categories[0]?.name || "Bebidas";
    setForm({
      name: "",
      description: "",
      category: defaultCat,
      bar_type: null,
      ranking_points: 0,
      kitchenStation: null,
      price: 0,
      cost: 0,
      stock: 100,
      status: "available",
      active: true,
      featured: false,
      image: "",
      onlineOrderable: true,
      prepTimeMinutes: 20,
      optionGroups: [],
      allergens: [],
    });
    setShowModal(true);
  };

  const openEditProduct = (item: MenuItem) => {
    const rawGroups = (item.optionGroups || item.grupos_opciones || []) as any[];
    const mappedGroups: OptionGroup[] = rawGroups.map((g) => ({
      id: g.id,
      group_name: g.group_name ?? g.nombre ?? "Opciones",
      required: Boolean(g.required ?? g.requerido ?? false),
      multiple: Boolean(g.multiple ?? true),
      min: Number(g.min ?? g.min_selecciones ?? 0),
      max: Number(g.max ?? g.max_selecciones ?? 1),
      options: Array.isArray(g.options ?? g.opciones)
        ? (g.options ?? g.opciones).map((o: any) => ({
            id: o.id,
            name: o.name ?? o.nombre ?? "",
            price_extra: Number(o.price_extra ?? o.precio_extra ?? 0),
            disponible: o.disponible ?? true,
            bar_type: o.bar_type ?? null,
          }))
        : [],
    }));
    setEditingItem(item);
    setForm({
      ...item,
      optionGroups: mappedGroups,
    });
    setShowModal(true);
  };

  const handleProductSubmit = async () => {
    const session = getAuthSession();
    if (!session) return;
    try {
      const body = JSON.stringify({
        ...form,
        grupos_opciones: form.optionGroups,
      });
      if (editingItem) {
        await fetchWithAuth(`/admin/menu/${editingItem.id}`, session.token, { method: "PUT", body });
        toast.success("Platillo actualizado exitosamente");
      } else {
        await fetchWithAuth("/admin/menu", session.token, { method: "POST", body });
        toast.success("Platillo creado exitosamente");
      }
      setShowModal(false);
      fetchData();
    } catch (err: any) {
      toast.error(err?.message || "Error al guardar platillo");
    }
  };

  const handleDeleteProduct = async (id: string | number) => {
    const session = getAuthSession();
    if (!session || !confirm("¿Eliminar este platillo / bebida?")) return;
    try {
      await fetchWithAuth(`/admin/menu/${id}`, session.token, { method: "DELETE" });
      toast.success("Platillo eliminado");
      fetchData();
    } catch {
      toast.error("Error al eliminar");
    }
  };

  const toggleProductActive = async (id: string | number, current: boolean) => {
    const session = getAuthSession();
    if (!session) return;
    try {
      await fetchWithAuth(`/admin/menu/${id}`, session.token, {
        method: "PUT",
        body: JSON.stringify({ active: !current }),
      });
      setMenuItems((prev) => prev.map((i) => (i.id === id ? { ...i, active: !current } : i)));
    } catch {
      toast.error("Error al cambiar estado");
    }
  };

  // Option Groups builder helpers
  const addOptionGroup = () => {
    const groups = form.optionGroups || [];
    setForm({
      ...form,
      optionGroups: [
        ...groups,
        {
          id: nuevoId("g"),
          group_name: "Nuevo Grupo",
          required: false,
          multiple: true,
          min: 0,
          max: 2,
          options: [{ id: nuevoId("o"), name: "Opción 1", price_extra: 0 }],
        },
      ],
    });
  };

  const updateOptionGroup = (gIdx: number, patch: Partial<OptionGroup>) => {
    const groups = [...(form.optionGroups || [])];
    groups[gIdx] = { ...groups[gIdx], ...patch };
    setForm({ ...form, optionGroups: groups });
  };

  const removeOptionGroup = (gIdx: number) => {
    const groups = [...(form.optionGroups || [])];
    groups.splice(gIdx, 1);
    setForm({ ...form, optionGroups: groups });
  };

  const addOptionItem = (gIdx: number) => {
    const groups = [...(form.optionGroups || [])];
    groups[gIdx].options.push({ id: nuevoId("o"), name: "Nueva opción", price_extra: 0 });
    setForm({ ...form, optionGroups: groups });
  };

  const updateOptionItem = (gIdx: number, oIdx: number, patch: Partial<OptionItem>) => {
    const groups = [...(form.optionGroups || [])];
    groups[gIdx].options[oIdx] = { ...groups[gIdx].options[oIdx], ...patch };
    setForm({ ...form, optionGroups: groups });
  };

  const removeOptionItem = (gIdx: number, oIdx: number) => {
    const groups = [...(form.optionGroups || [])];
    groups[gIdx].options.splice(oIdx, 1);
    setForm({ ...form, optionGroups: groups });
  };

  // Category CRUD & Reorder
  const openCreateCat = () => {
    setEditingCat(null);
    setCatForm({ name: "", emoji: "", visible_online: true, is_bar_stars: false, estacion: "cocina" });
    setShowCatModal(true);
  };

  const openEditCat = (cat: CategoryModel) => {
    setEditingCat(cat);
    setCatForm({ ...cat });
    setShowCatModal(true);
  };

  const handleCatSubmit = async () => {
    const session = getAuthSession();
    if (!session) return;
    try {
      // Solo los campos editados: la categoría cargada trae también los alias en
      // español (nombre, visible_en_linea...) y la API les daría prioridad.
      const body = JSON.stringify({
        name: catForm.name,
        emoji: catForm.emoji,
        visible_online: catForm.visible_online !== false,
        is_bar_stars: Boolean(catForm.is_bar_stars),
        estacion: catForm.estacion ?? "cocina",
      });
      if (editingCat) {
        await fetchWithAuth(`/admin/menu-categorias/${editingCat.id}`, session.token, { method: "PUT", body });
        toast.success("Categoría actualizada");
      } else {
        await fetchWithAuth("/admin/menu-categorias", session.token, { method: "POST", body });
        toast.success("Categoría creada");
      }
      setShowCatModal(false);
      fetchData();
    } catch {
      toast.error("Error al guardar categoría");
    }
  };

  const handleDeleteCat = async (id: number) => {
    const session = getAuthSession();
    if (!session || !confirm("¿Eliminar categoría?")) return;
    try {
      await fetchWithAuth(`/admin/menu-categorias/${id}`, session.token, { method: "DELETE" });
      toast.success("Categoría eliminada");
      fetchData();
    } catch {
      toast.error("Error al eliminar categoría");
    }
  };

  const moveCategory = async (index: number, direction: -1 | 1) => {
    const target = index + direction;
    if (target < 0 || target >= categories.length) return;
    const newCats = [...categories];
    const [moved] = newCats.splice(index, 1);
    newCats.splice(target, 0, moved);
    setCategories(newCats);

    const session = getAuthSession();
    if (!session) return;
    try {
      await fetchWithAuth("/admin/menu-categorias/reorder", session.token, {
        method: "POST",
        body: JSON.stringify({ ids: newCats.map((c) => c.id) }),
      });
    } catch {}
  };

  // Check if current selected category is Bar Stars
  const currentCategoryObj = categories.find((c) => c.name === form.category);
  const isBarStarsCategory = currentCategoryObj?.is_bar_stars || BEVERAGE_CATEGORIES.some((b) => form.category?.toLowerCase().includes(b.toLowerCase()));

  const filteredItems = menuItems.filter((item) => {
    let matchesCategory = true;
    if (selectedCategoryFilter === "En Línea") {
      matchesCategory = !!item.onlineOrderable;
    } else if (selectedCategoryFilter === "Bebidas Bar Stars") {
      matchesCategory = !!item.bar_type;
    } else if (selectedCategoryFilter !== "Todos") {
      matchesCategory = item.category === selectedCategoryFilter;
    }

    const matchesSearch =
      item.name.toLowerCase().includes(searchTerm.toLowerCase()) ||
      String(item.id).toLowerCase().includes(searchTerm.toLowerCase());
    return matchesCategory && matchesSearch;
  });

  return (
    <main className="pt-24 lg:pt-20 p-4 lg:p-10 min-h-screen bg-pop-black">
      <header className="mb-8 flex flex-col md:flex-row justify-between items-start md:items-end gap-6">
        <div>
          <h1 className="text-4xl lg:text-6xl font-black tracking-tighter text-white font-epilogue uppercase leading-none flex items-center gap-4">
            <span className="material-symbols-outlined text-pop-gold text-5xl">restaurant_menu</span>
            Gestión Modular No-Code Menú
          </h1>
          <p className="text-pop-orange mt-2 text-xs font-bold uppercase tracking-[0.3em]">
            Administra platillos, bebidas, categorías y grupos de opciones
          </p>
        </div>
        <div className="flex gap-3 w-full md:w-auto">
          {activeSubTab === "productos" ? (
            <button
              onClick={openCreateProduct}
              className="flex-1 md:flex-none px-6 py-3.5 bg-pop-gold text-pop-black font-black uppercase text-xs tracking-widest rounded-xl hover:bg-pop-lightGold transition-all shadow-lg flex items-center justify-center gap-2"
            >
              <span className="material-symbols-outlined text-lg">add</span>
              Nuevo Platillo / Bebida
            </button>
          ) : (
            <button
              onClick={openCreateCat}
              className="flex-1 md:flex-none px-6 py-3.5 bg-pop-gold text-pop-black font-black uppercase text-xs tracking-widest rounded-xl hover:bg-pop-lightGold transition-all shadow-lg flex items-center justify-center gap-2"
            >
              <span className="material-symbols-outlined text-lg">add</span>
              Nueva Categoría
            </button>
          )}
        </div>
      </header>

      {/* Sub Tabs */}
      <div className="flex gap-2 mb-8 border-b border-white/5 pb-4">
        <button
          onClick={() => setActiveSubTab("productos")}
          className={`px-6 py-3 rounded-xl font-black uppercase text-xs tracking-widest transition-all ${
            activeSubTab === "productos"
              ? "bg-pop-gold text-pop-black shadow-lg"
              : "bg-pop-cardGreen text-gray-400 hover:text-white border border-white/5"
          }`}
        >
          Platillos y Bebidas ({menuItems.length})
        </button>
        <button
          onClick={() => setActiveSubTab("categorias")}
          className={`px-6 py-3 rounded-xl font-black uppercase text-xs tracking-widest transition-all ${
            activeSubTab === "categorias"
              ? "bg-pop-gold text-pop-black shadow-lg"
              : "bg-pop-cardGreen text-gray-400 hover:text-white border border-white/5"
          }`}
        >
          Categorías No-Code ({categories.length})
        </button>
      </div>

      {activeSubTab === "productos" && (
        <>
          {/* Filters */}
          <div className="bg-pop-cardGreen p-5 rounded-2xl border border-white/5 mb-8 space-y-4">
            <div className="relative">
              <span className="material-symbols-outlined absolute left-4 top-1/2 -translate-y-1/2 text-gray-500">search</span>
              <input
                type="text"
                placeholder="Buscar por nombre o ID..."
                value={searchTerm}
                onChange={(e) => setSearchTerm(e.target.value)}
                className="w-full bg-pop-black border border-white/10 rounded-xl py-4 pl-12 pr-6 text-sm text-white focus:border-pop-gold outline-none"
              />
            </div>
            <div className="flex overflow-x-auto gap-2 no-scrollbar py-1">
              {["Todos", "En Línea", "Bebidas Bar Stars", ...categories.map((c) => c.name)].map((cat) => (
                <button
                  key={cat}
                  onClick={() => setSelectedCategoryFilter(cat)}
                  className={`px-4 py-2.5 rounded-lg text-[9px] font-black uppercase tracking-widest transition-all whitespace-nowrap border ${
                    selectedCategoryFilter === cat
                      ? "bg-pop-gold text-pop-black border-pop-gold"
                      : "bg-transparent text-gray-500 border-white/10 hover:border-white/20"
                  }`}
                >
                  {cat}
                </button>
              ))}
            </div>
          </div>

          {/* Items List */}
          <div className="space-y-4">
            <div className="hidden lg:grid grid-cols-7 gap-4 px-8 py-4 bg-white/[0.02] text-[10px] font-black uppercase text-gray-500 tracking-[0.2em] border-b border-white/5">
              <div className="col-span-2">Platillo / Bebida</div>
              <div>Categoría</div>
              <div>Online / Prep</div>
              <div>Precio</div>
              <div>Pts Ranking</div>
              <div className="text-right">Estado / Acciones</div>
            </div>

            {filteredItems.map((item) => (
              <article
                key={item.id}
                className="bg-pop-cardGreen lg:bg-transparent rounded-2xl lg:rounded-none p-5 lg:p-0 border border-white/5 lg:border-none lg:grid lg:grid-cols-7 lg:gap-4 lg:px-8 lg:py-6 lg:items-center hover:bg-white/[0.02] transition-all"
              >
                <div className="lg:col-span-2 flex items-center gap-4 mb-4 lg:mb-0">
                  <div className="relative w-20 h-16 lg:w-16 lg:h-12 rounded-xl bg-pop-black border border-white/10 overflow-hidden shadow-lg">
                    {item.image ? (
                      <Image src={item.image} alt={item.name} fill sizes="80px" className="object-cover" />
                    ) : (
                      <div className="flex h-full w-full items-center justify-center text-[8px] font-black uppercase text-gray-600">
                        Sin imagen
                      </div>
                    )}
                  </div>
                  <div>
                    <p className="text-base lg:text-sm font-black text-white uppercase leading-none">{item.name}</p>
                    <p className="text-[9px] text-gray-500 mt-1 uppercase font-black tracking-widest">ID: {item.id}</p>
                  </div>
                </div>

                <div className="grid grid-cols-2 lg:block gap-4 mb-4 lg:mb-0">
                  <div className="lg:hidden text-[9px] font-black text-gray-500 uppercase">Categoría</div>
                  <div className="text-right lg:text-left">
                    <span className="text-[10px] font-black uppercase tracking-widest text-pop-orange/80">{item.category}</span>
                  </div>

                  <div className="lg:hidden text-[9px] font-black text-gray-500 uppercase">Online</div>
                  <div className="text-right lg:text-left flex items-center gap-2 justify-end lg:justify-start">
                    <span className={`px-2 py-0.5 rounded text-[8px] font-bold uppercase ${item.onlineOrderable !== false ? "bg-green-500/10 text-green-400" : "bg-red-500/10 text-red-400"}`}>
                      {item.onlineOrderable !== false ? "En Línea" : "Solo Barra"}
                    </span>
                    <span className="text-[9px] text-gray-400">{item.prepTimeMinutes || 20}m</span>
                  </div>
                </div>

                <div className="mb-4 lg:mb-0 font-mono">
                  <div className="lg:hidden text-[9px] font-black text-gray-500 uppercase mb-2">Precio</div>
                  <span className="text-white font-bold">${item.price}</span>
                </div>

                <div className="mb-4 lg:mb-0">
                  <div className="lg:hidden text-[9px] font-black text-gray-500 uppercase mb-2">Pts Ranking</div>
                  <span className="text-lg font-black text-pop-gold">{item.ranking_points || 0} pts</span>
                </div>

                <div className="flex items-center justify-between lg:justify-end gap-3 pt-4 lg:pt-0 border-t lg:border-none border-white/5">
                  <button
                    onClick={() => toggleProductActive(item.id, item.active)}
                    className={`px-4 py-2 rounded-lg text-[9px] font-black uppercase tracking-widest transition-all ${
                      item.active
                        ? "bg-green-500/10 text-green-400 border border-green-500/20"
                        : "bg-red-500/10 text-red-400 border border-red-500/20"
                    }`}
                  >
                    {item.active ? "Activo" : "Pausado"}
                  </button>
                  <div className="flex gap-2">
                    <button
                      onClick={() => openEditProduct(item)}
                      className="w-10 h-10 flex items-center justify-center bg-white/5 text-pop-gold rounded-xl hover:bg-pop-gold/10"
                    >
                      <span className="material-symbols-outlined text-base">edit</span>
                    </button>
                    <button
                      onClick={() => handleDeleteProduct(item.id)}
                      className="w-10 h-10 flex items-center justify-center bg-white/5 text-red-400 rounded-xl hover:bg-red-500/10"
                    >
                      <span className="material-symbols-outlined text-base">delete</span>
                    </button>
                  </div>
                </div>
              </article>
            ))}
            {filteredItems.length === 0 && !loading && (
              <div className="text-center py-20 text-gray-500 text-xs uppercase tracking-widest">Sin platillos encontrados</div>
            )}
          </div>
        </>
      )}

      {activeSubTab === "categorias" && (
        <div className="space-y-4 max-w-4xl">
          <div className="bg-pop-cardGreen rounded-2xl border border-white/5 overflow-hidden">
            <div className="p-6 border-b border-white/5 flex justify-between items-center">
              <div>
                <h3 className="text-lg font-black uppercase text-white font-epilogue">Categorías del Menú</h3>
                <p className="text-xs text-gray-400 mt-1">Reordena las categorías o edita su visibilidad en línea y Bar Stars</p>
              </div>
            </div>
            <div className="divide-y divide-white/5">
              {categories.map((cat, idx) => (
                <div key={cat.id} className="p-5 flex items-center justify-between gap-4 hover:bg-white/[0.02]">
                  <div className="flex items-center gap-4">
                    <span className="text-2xl text-pop-gold"><Icon name={categoryIcon(cat.emoji, cat.name)} /></span>
                    <div>
                      <p className="text-sm font-black text-white uppercase">{cat.name}</p>
                      <div className="flex items-center gap-2 mt-1">
                        <span className={`px-2 py-0.5 rounded text-[8px] font-bold uppercase ${cat.visible_online !== false ? "bg-green-500/10 text-green-400" : "bg-red-500/10 text-red-400"}`}>
                          {cat.visible_online !== false ? "Visible Online" : "Oculto Online"}
                        </span>
                        {cat.is_bar_stars && (
                          <span className="px-2 py-0.5 rounded text-[8px] font-bold uppercase bg-pop-gold/10 text-pop-gold">
                            Bar Stars
                          </span>
                        )}
                      </div>
                    </div>
                  </div>

                  <div className="flex items-center gap-2">
                    <button
                      onClick={() => moveCategory(idx, -1)}
                      disabled={idx === 0}
                      className="w-9 h-9 flex items-center justify-center bg-white/5 text-gray-300 rounded-lg disabled:opacity-30 hover:bg-white/10"
                    >
                      <span className="material-symbols-outlined text-sm">arrow_upward</span>
                    </button>
                    <button
                      onClick={() => moveCategory(idx, 1)}
                      disabled={idx === categories.length - 1}
                      className="w-9 h-9 flex items-center justify-center bg-white/5 text-gray-300 rounded-lg disabled:opacity-30 hover:bg-white/10"
                    >
                      <span className="material-symbols-outlined text-sm">arrow_downward</span>
                    </button>
                    <button
                      onClick={() => openEditCat(cat)}
                      className="w-9 h-9 flex items-center justify-center bg-white/5 text-pop-gold rounded-lg hover:bg-pop-gold/10"
                    >
                      <span className="material-symbols-outlined text-sm">edit</span>
                    </button>
                    <button
                      onClick={() => handleDeleteCat(cat.id)}
                      className="w-9 h-9 flex items-center justify-center bg-white/5 text-red-400 rounded-lg hover:bg-red-500/10"
                    >
                      <span className="material-symbols-outlined text-sm">delete</span>
                    </button>
                  </div>
                </div>
              ))}
              {categories.length === 0 && (
                <div className="p-10 text-center text-gray-500 text-xs uppercase">No hay categorías configuradas</div>
              )}
            </div>
          </div>
        </div>
      )}

      {/* Product Modal with No-Code Option Groups Constructor */}
      {showModal && (
        <div className="modal-root modal-sheet fixed inset-0 z-[90] flex items-end md:items-center justify-center">
          <div className="absolute inset-0 bg-pop-black/90 backdrop-blur-xl" onClick={() => setShowModal(false)} />
          <div className="relative bg-pop-cardGreen border-t md:border border-white/10 w-full max-w-3xl rounded-t-3xl md:rounded-3xl overflow-hidden shadow-2xl animate-in slide-in-from-bottom duration-300 desk:max-h-[min(90vh,100%)] pb-[env(safe-area-inset-bottom)] flex flex-col max-h-full">
            <header className="p-4 desk:p-6 desk:lg:p-8 shrink-0 gap-3 border-b border-white/5 flex justify-between items-center bg-white/[0.01]">
              <div>
                <h2 className="text-base desk:text-xl desk:lg:text-2xl font-black uppercase font-epilogue tracking-tighter text-white flex items-center gap-3">
                  <span className="material-symbols-outlined text-pop-gold text-3xl">restaurant</span>
                  {editingItem ? "Editar Platillo / Bebida" : "Nuevo Platillo / Bebida"}
                </h2>
                <p className="text-[10px] text-pop-orange font-bold uppercase tracking-widest mt-1">Configuración No-Code y Modificadores</p>
              </div>
              <button
                onClick={() => setShowModal(false)}
                aria-label="Cerrar"
                className="modal-close w-10 h-10 flex items-center justify-center bg-white/5 rounded-full text-gray-400 hover:text-white"
              >
                <span className="material-symbols-outlined">close</span>
              </button>
            </header>

            <div className="p-4 desk:p-6 desk:lg:p-8 space-y-6 min-h-0 overflow-y-auto overscroll-contain no-scrollbar flex-1">
              <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div className="space-y-2">
                  <label className="text-[9px] font-black uppercase tracking-widest text-gray-500">Nombre</label>
                  <input
                    type="text"
                    value={form.name || ""}
                    onChange={(e) => setForm({ ...form, name: e.target.value })}
                    className="w-full bg-pop-black border border-white/10 rounded-xl p-4 text-white focus:border-pop-gold outline-none"
                  />
                </div>
                <div className="space-y-2">
                  <label className="text-[9px] font-black uppercase tracking-widest text-gray-500">Categoría</label>
                  <select
                    value={form.category || ""}
                    onChange={(e) => setForm({ ...form, category: e.target.value })}
                    className="w-full bg-pop-black border border-white/10 rounded-xl p-4 text-white focus:border-pop-gold outline-none"
                  >
                    {categories.map((c) => (
                      <option key={c.id} value={c.name}>
                        {c.name}
                      </option>
                    ))}
                    {categories.length === 0 && <option value="Bebidas">Bebidas</option>}
                  </select>
                </div>
              </div>

              {/* Online ordering & prep time */}
              <div className="grid grid-cols-1 md:grid-cols-2 gap-6 bg-black/20 p-5 rounded-2xl border border-white/5">
                <div className="flex items-center justify-between">
                  <div>
                    <h4 className="text-white font-bold text-sm">Disponible Online</h4>
                    <p className="text-[8px] text-pop-gold uppercase tracking-widest font-black">Visible en FoodBooking / Web Cart</p>
                  </div>
                  <input
                    type="checkbox"
                    checked={form.onlineOrderable !== false}
                    onChange={(e) => setForm({ ...form, onlineOrderable: e.target.checked })}
                    className="w-6 h-6 accent-pop-gold"
                  />
                </div>
                <div className="space-y-2">
                  <label className="text-[9px] font-black uppercase tracking-widest text-gray-500">Tiempo de Preparación (min)</label>
                  <input
                    type="number"
                    min={5}
                    value={form.prepTimeMinutes || 20}
                    onChange={(e) => setForm({ ...form, prepTimeMinutes: Number(e.target.value) })}
                    className="w-full bg-pop-black border border-white/10 rounded-xl p-3 text-white focus:border-pop-gold outline-none"
                  />
                </div>
              </div>

              <div className="space-y-2">
                <label className="text-[9px] font-black uppercase tracking-widest text-gray-500">Estación en pantallas (cocina / barra)</label>
                <select
                  value={form.kitchenStation || ""}
                  onChange={(e) =>
                    setForm({ ...form, kitchenStation: (e.target.value || null) as MenuItem["kitchenStation"] })
                  }
                  className="w-full bg-pop-black border border-white/10 rounded-xl p-3 text-white focus:border-pop-gold outline-none"
                >
                  <option value="">Automática (según la categoría)</option>
                  <option value="cocina">Cocina</option>
                  <option value="barra">Barra 1 · Mixología</option>
                  <option value="barra2">Barra 2 · Calientes</option>
                </select>
                <p className="text-[10px] text-gray-500">
                  Úsala para bebidas que están en categorías de comida, como &quot;Productos Nuevos&quot;.
                </p>
              </div>

              {/* Bar Stars fields only visible if category is Bar Stars */}
              {isBarStarsCategory && (
                <div className="space-y-4 p-5 rounded-2xl bg-pop-gold/5 border border-pop-gold/20 animate-in fade-in duration-200">
                  <h3 className="text-pop-gold font-bold uppercase text-xs tracking-wider flex items-center gap-2">
                    <span className="material-symbols-outlined text-base">star</span>
                    Configuración POP Bar Stars (Bebida Participante)
                  </h3>
                  <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div className="space-y-2">
                      <label className="text-[9px] font-black uppercase tracking-widest text-gray-500">Tipo de Bebida</label>
                      <select
                        value={form.bar_type || ""}
                        onChange={(e) => {
                          const slug = e.target.value;
                          const dt = drinkTypes.find((t) => t.slug === slug);
                          setForm({
                            ...form,
                            bar_type: slug || null,
                            ranking_points: dt?.points || form.ranking_points || 0,
                          });
                        }}
                        className="w-full bg-pop-black border border-white/10 rounded-xl p-3 text-white focus:border-pop-gold outline-none"
                      >
                        <option value="">-- No otorga puntos Bar Stars --</option>
                        {drinkTypes.map((dt) => (
                          <option key={dt.slug} value={dt.slug}>
                            {dt.label} ({dt.points} pts)
                          </option>
                        ))}
                      </select>
                    </div>
                    <div className="space-y-2">
                      <label className="text-[9px] font-black uppercase tracking-widest text-gray-500">Puntos de Ranking</label>
                      <input
                        type="number"
                        min={0}
                        value={form.ranking_points || 0}
                        onChange={(e) => setForm({ ...form, ranking_points: Number(e.target.value) })}
                        className="w-full bg-pop-black border border-white/10 rounded-xl p-3 text-white focus:border-pop-gold outline-none"
                      />
                    </div>
                  </div>
                </div>
              )}

              <div className="grid grid-cols-2 md:grid-cols-3 gap-6">
                <div className="space-y-2">
                  <label className="text-[9px] font-black uppercase tracking-widest text-gray-500">Precio ($)</label>
                  <input
                    type="number"
                    value={form.price || 0}
                    onChange={(e) => setForm({ ...form, price: Number(e.target.value) })}
                    className="w-full bg-pop-black border border-white/10 rounded-xl p-4 text-white focus:border-pop-gold outline-none"
                  />
                </div>
                <div className="space-y-2">
                  <label className="text-[9px] font-black uppercase tracking-widest text-gray-500">Costo ($)</label>
                  <input
                    type="number"
                    value={form.cost || 0}
                    onChange={(e) => setForm({ ...form, cost: Number(e.target.value) })}
                    className="w-full bg-pop-black border border-white/10 rounded-xl p-4 text-white focus:border-pop-gold outline-none"
                  />
                </div>
                <div className="col-span-2 md:col-span-1 bg-pop-gold/5 border border-pop-gold/10 p-4 rounded-xl flex items-center justify-between">
                  <p className="text-[9px] font-black uppercase tracking-widest text-pop-gold">Margen</p>
                  <p className="text-lg font-black text-white">
                    {form.price && form.cost ? Math.round(((form.price - form.cost) / form.price) * 100) : 0}%
                  </p>
                </div>
              </div>

              <div className="space-y-2">
                <label className="text-[9px] font-black uppercase tracking-widest text-gray-500">Descripción</label>
                <textarea
                  rows={3}
                  value={form.description || ""}
                  onChange={(e) => setForm({ ...form, description: e.target.value })}
                  className="w-full bg-pop-black border border-white/10 rounded-xl p-4 text-white focus:border-pop-gold outline-none resize-none"
                />
              </div>

              <div className="space-y-2">
                <label className="text-[9px] font-black uppercase tracking-widest text-gray-500">Imagen</label>
                <ImageUpload
                  value={form.image || ""}
                  onChange={(url) => setForm({ ...form, image: url })}
                  folder="menu"
                />
              </div>

              {/* CONSTRUCTOR VISUAL NO-CODE DE GRUPOS DE OPCIONES */}
              <div className="space-y-4 pt-4 border-t border-white/5">
                <div className="flex flex-wrap desk:flex-nowrap gap-3 desk:gap-0 justify-between items-center">
                  <div>
                    <h3 className="text-white font-bold text-sm uppercase tracking-wider flex items-center gap-2">
                      <span className="material-symbols-outlined text-pop-gold">tune</span>
                      Constructor Visual No-Code de Modificadores (optionGroups)
                    </h3>
                    <p className="text-[10px] text-gray-400 mt-0.5">Agrega grupos de opciones (ej. Ingredientes extra, Término, Salsa)</p>
                  </div>
                  <button
                    type="button"
                    onClick={addOptionGroup}
                    className="px-4 py-2 bg-pop-gold text-pop-black font-black uppercase text-[10px] tracking-widest rounded-lg hover:bg-pop-lightGold"
                  >
                    + Agregar Grupo
                  </button>
                </div>

                <div className="space-y-4">
                  {(form.optionGroups || []).map((group, gIdx) => (
                    <div key={gIdx} className="bg-pop-black/60 p-5 rounded-2xl border border-white/10 space-y-4">
                      <div className="flex flex-wrap gap-4 items-center justify-between">
                        <div className="flex-1 min-w-[200px] space-y-1">
                          <label className="text-[8px] font-black uppercase tracking-widest text-gray-500">Nombre del Grupo</label>
                          <input
                            type="text"
                            value={group.group_name}
                            onChange={(e) => updateOptionGroup(gIdx, { group_name: e.target.value })}
                            className="w-full bg-pop-cardGreen border border-white/15 rounded-lg p-2.5 text-xs text-white focus:border-pop-gold outline-none"
                          />
                        </div>
                        <div className="flex items-center gap-4">
                          <label className="flex items-center gap-2 text-xs cursor-pointer">
                            <input
                              type="checkbox"
                              checked={group.required}
                              onChange={(e) => updateOptionGroup(gIdx, { required: e.target.checked })}
                              className="w-4 h-4 accent-pop-gold"
                            />
                            <span>Requerido</span>
                          </label>
                          <label className="flex items-center gap-2 text-xs cursor-pointer">
                            <input
                              type="checkbox"
                              checked={group.multiple}
                              onChange={(e) => updateOptionGroup(gIdx, { multiple: e.target.checked })}
                              className="w-4 h-4 accent-pop-gold"
                            />
                            <span>Múltiple</span>
                          </label>
                          <button
                            type="button"
                            onClick={() => removeOptionGroup(gIdx)}
                            className="p-2 text-red-400 hover:bg-red-500/10 rounded-lg"
                          >
                            <span className="material-symbols-outlined text-base">delete</span>
                          </button>
                        </div>
                      </div>

                      <div className="grid grid-cols-2 gap-4">
                        <div className="space-y-1">
                          <label className="text-[8px] font-black uppercase tracking-widest text-gray-500">Mínimo Selecciones</label>
                          <input
                            type="number"
                            min={0}
                            value={group.min}
                            onChange={(e) => updateOptionGroup(gIdx, { min: Number(e.target.value) })}
                            className="w-full bg-pop-cardGreen border border-white/15 rounded-lg p-2 text-xs text-white outline-none"
                          />
                        </div>
                        <div className="space-y-1">
                          <label className="text-[8px] font-black uppercase tracking-widest text-gray-500">Máximo Selecciones</label>
                          <input
                            type="number"
                            min={1}
                            value={group.max}
                            onChange={(e) => updateOptionGroup(gIdx, { max: Number(e.target.value) })}
                            className="w-full bg-pop-cardGreen border border-white/15 rounded-lg p-2 text-xs text-white outline-none"
                          />
                        </div>
                      </div>

                      {/* Options items */}
                      <div className="space-y-2 pt-2 border-t border-white/5">
                        <div className="flex justify-between items-center">
                          <span className="text-[9px] font-black uppercase tracking-widest text-gray-400">Opciones del Grupo</span>
                          <button
                            type="button"
                            onClick={() => addOptionItem(gIdx)}
                            className="px-3 py-1 bg-white/10 text-pop-gold font-bold uppercase text-[9px] rounded hover:bg-white/20"
                          >
                            + Opción
                          </button>
                        </div>
                        <div className="space-y-2">
                          {group.options.map((opt, oIdx) => (
                            <div key={oIdx} className="flex items-center gap-3">
                              <input
                                type="text"
                                placeholder="Nombre opción"
                                value={opt.name}
                                onChange={(e) => updateOptionItem(gIdx, oIdx, { name: e.target.value })}
                                className="flex-1 min-w-0 bg-pop-cardGreen border border-white/10 rounded-lg p-2 text-xs text-white outline-none"
                              />
                              <input
                                type="number"
                                placeholder="Precio extra ($)"
                                value={opt.price_extra}
                                onChange={(e) => updateOptionItem(gIdx, oIdx, { price_extra: Number(e.target.value) })}
                                className="w-24 desk:w-32 bg-pop-cardGreen border border-white/10 rounded-lg p-2 text-xs text-white outline-none font-mono"
                              />
                              {isBarStarsCategory && drinkTypes.length > 0 && (
                                <select
                                  aria-label="Tipo Bar Stars de la opción"
                                  title="Tipo Bar Stars de esta opción (vacío = el del producto)"
                                  value={opt.bar_type ?? ""}
                                  onChange={(e) => updateOptionItem(gIdx, oIdx, { bar_type: e.target.value || null })}
                                  className="w-32 desk:w-40 bg-pop-cardGreen border border-white/10 rounded-lg p-2 text-xs text-white outline-none"
                                >
                                  <option value="">Tipo del producto</option>
                                  {drinkTypes.map((dt) => (
                                    <option key={dt.slug} value={dt.slug}>
                                      {dt.label} ({dt.points} pts)
                                    </option>
                                  ))}
                                </select>
                              )}
                              <button
                                type="button"
                                onClick={() => removeOptionItem(gIdx, oIdx)}
                                className="text-red-400 hover:text-red-300 p-1"
                              >
                                <span className="material-symbols-outlined text-sm">close</span>
                              </button>
                            </div>
                          ))}
                        </div>
                      </div>
                    </div>
                  ))}
                </div>
              </div>
            </div>

            <footer className="p-3 desk:p-6 desk:lg:p-8 shrink-0 border-t border-white/5 flex gap-3 bg-white/[0.01]">
              <button
                onClick={() => setShowModal(false)}
                type="button"
                className="flex-1 py-4 text-gray-400 font-black uppercase text-[10px] tracking-widest hover:text-white"
              >
                Cancelar
              </button>
              <button
                onClick={handleProductSubmit}
                type="button"
                className="flex-[2] py-4 bg-pop-gold text-pop-black font-black uppercase text-[10px] tracking-widest rounded-xl hover:bg-pop-lightGold shadow-lg"
              >
                {editingItem ? "Guardar Cambios" : "Crear Platillo"}
              </button>
            </footer>
          </div>
        </div>
      )}

      {/* Category Modal */}
      {showCatModal && (
        <div className="modal-root modal-pad fixed inset-0 z-[90] flex items-center justify-center">
          <div className="absolute inset-0 bg-pop-black/90 backdrop-blur-xl" onClick={() => setShowCatModal(false)} />
          <div className="relative bg-pop-cardGreen border border-white/10 w-full max-w-lg flex flex-col max-h-full rounded-3xl overflow-hidden shadow-2xl">
            <header className="p-4 desk:p-6 shrink-0 border-b border-white/5 flex justify-between items-center">
              <h3 className="text-lg font-black uppercase text-white font-epilogue">
                {editingCat ? "Editar Categoría" : "Nueva Categoría"}
              </h3>
              <button onClick={() => setShowCatModal(false)} aria-label="Cerrar" className="modal-close text-gray-400 hover:text-white">
                <span className="material-symbols-outlined">close</span>
              </button>
            </header>
            <div className="p-4 desk:p-6 space-y-4 min-h-0 overflow-y-auto overscroll-contain">
              <div className="space-y-2">
                <label className="text-[9px] font-black uppercase tracking-widest text-gray-500">Nombre de la Categoría</label>
                <input
                  type="text"
                  value={catForm.name || ""}
                  onChange={(e) => setCatForm({ ...catForm, name: e.target.value })}
                  className="w-full bg-pop-black border border-white/10 rounded-xl p-3 text-white focus:border-pop-gold outline-none"
                />
              </div>
              <div className="space-y-2">
                <label className="text-[9px] font-black uppercase tracking-widest text-gray-500">Icono</label>
                <IconPicker
                  value={categoryIcon(catForm.emoji, catForm.name)}
                  onChange={(icon) => setCatForm({ ...catForm, emoji: icon })}
                  icons={CATEGORY_ICONS}
                />
              </div>
              <div className="flex items-center justify-between p-4 bg-black/20 rounded-xl">
                <span className="text-xs font-bold text-white uppercase">Visible en Línea (FoodBooking / Web)</span>
                <input
                  type="checkbox"
                  checked={catForm.visible_online !== false}
                  onChange={(e) => setCatForm({ ...catForm, visible_online: e.target.checked })}
                  className="w-5 h-5 accent-pop-gold"
                />
              </div>
              <div className="flex items-center justify-between p-4 bg-black/20 rounded-xl">
                <span className="text-xs font-bold text-white uppercase">Es Categoría Bar Stars (Bebidas)</span>
                <input
                  type="checkbox"
                  checked={!!catForm.is_bar_stars}
                  onChange={(e) => setCatForm({ ...catForm, is_bar_stars: e.target.checked })}
                  className="w-5 h-5 accent-pop-gold"
                />
              </div>
              <div className="flex items-center justify-between p-4 bg-black/20 rounded-xl">
                <label htmlFor="cat-estacion" className="text-xs font-bold text-white uppercase">Estación (KDS)</label>
                <select
                  id="cat-estacion"
                  value={catForm.estacion ?? "cocina"}
                  onChange={(e) => setCatForm({ ...catForm, estacion: e.target.value as "cocina" | "barra" | "barra2" })}
                  className="bg-black/40 text-white text-xs font-bold uppercase rounded-lg px-3 py-2 border border-white/10"
                >
                  <option value="cocina">Cocina</option>
                  <option value="barra">Barra 1 · Mixología</option>
                  <option value="barra2">Barra 2 · Calientes</option>
                </select>
              </div>
            </div>
            <footer className="p-3 desk:p-6 shrink-0 border-t border-white/5 flex gap-3">
              <button
                onClick={() => setShowCatModal(false)}
                className="flex-1 py-3 text-gray-400 font-black uppercase text-xs tracking-widest"
              >
                Cancelar
              </button>
              <button
                onClick={handleCatSubmit}
                className="flex-[2] py-3 bg-pop-gold text-pop-black font-black uppercase text-xs tracking-widest rounded-xl hover:bg-pop-lightGold"
              >
                Guardar Categoría
              </button>
            </footer>
          </div>
        </div>
      )}
    </main>
  );
}
