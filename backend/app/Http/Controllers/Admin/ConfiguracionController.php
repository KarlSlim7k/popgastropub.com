<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\HomeConfigController;
use App\Models\Setting;
use App\Services\PedidoConfigService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class ConfiguracionController extends Controller
{
    public function index()
    {
        return response()->json([
            'general' => Setting::getGroup('general'),
            'notificaciones' => Setting::getGroup('notificaciones'),
            'apariencia' => Setting::getGroup('apariencia'),
            'seguridad' => Setting::getGroup('seguridad'),
            'pedidos' => PedidoConfigService::getGroup(),
            'home_menu' => ['cards' => HomeConfigController::resolveCards()],
        ]);
    }

    public function update(Request $request)
    {
        $request->validate([
            'group' => 'required|string|in:general,notificaciones,apariencia,seguridad,home_menu,pedidos',
            'data' => 'required|array',
        ]);

        $group = $request->input('group');

        if ($group === 'home_menu') {
            return $this->updateHomeMenu($request);
        }

        if ($group === 'pedidos') {
            $data = $request->input('data');

            if (isset($data['horarios_json']) && ! isset($data['horarios'])) {
                $data['horarios'] = $data['horarios_json'];
            }
            unset($data['horarios_json']);

            if (isset($data['auto_imprimir']) && ! isset($data['auto_imprimir_confirmar'])) {
                $data['auto_imprimir_confirmar'] = $data['auto_imprimir'];
            }
            if (isset($data['foodbooking_activo']) && ! isset($data['mostrar_enlace_foodbooking'])) {
                $data['mostrar_enlace_foodbooking'] = $data['foodbooking_activo'];
            }
            if (isset($data['tiempo_estimado_defecto']) && ! isset($data['tiempo_estimado_domicilio_min'])) {
                $data['tiempo_estimado_domicilio_min'] = $data['tiempo_estimado_defecto'];
            }

            if (isset($data['zonas_envio']) && is_array($data['zonas_envio'])) {
                $data['zonas_envio'] = json_encode($data['zonas_envio']);
            }
            if (isset($data['horarios']) && is_array($data['horarios'])) {
                $data['horarios'] = json_encode($data['horarios']);
            }

            Setting::setGroup('pedidos', $data);

            return response()->json(['message' => 'Configuración de pedidos guardada']);
        }

        Setting::setGroup($group, $request->input('data'));

        return response()->json(['message' => 'Configuración guardada']);
    }

    /**
     * Validate, persist, and clean up orphaned images for Home menu cards.
     */
    private function updateHomeMenu(Request $request)
    {
        $validated = $request->validate([
            'data.cards' => 'present|array|max:' . HomeConfigController::MAX_CARDS,
            'data.cards.*.id' => ['required', 'string', 'max:50', 'regex:/^[a-zA-Z0-9_-]+$/', 'distinct'],
            'data.cards.*.title' => 'required|string|max:60',
            'data.cards.*.desc' => 'nullable|string|max:200',
            'data.cards.*.label' => 'nullable|string|max:30',
            'data.cards.*.active' => 'required|boolean',
            'data.cards.*.image' => [
                'required',
                'string',
                'max:500',
                function (string $attribute, mixed $value, \Closure $fail) {
                    if (! HomeConfigController::isAllowedImageUrl((string) $value)) {
                        $fail('La imagen debe subirse desde el panel o pertenecer a un dominio permitido.');
                    }
                },
            ],
        ]);

        $oldPaths = $this->extractStoredHomePaths();

        $cards = array_map(function (array $card): array {
            $label = trim((string) ($card['label'] ?? ''));

            return [
                'id' => trim((string) $card['id']),
                'title' => trim((string) $card['title']),
                'desc' => trim((string) ($card['desc'] ?? '')),
                'label' => $label !== '' ? $label : null,
                'image' => trim((string) $card['image']),
                'active' => (bool) $card['active'],
            ];
        }, array_values($validated['data']['cards']));

        Setting::setGroup('home_menu', ['cards' => $cards]);
        Cache::forget(HomeConfigController::CACHE_KEY);

        $newPaths = $this->collectHomePaths($cards);
        $disk = Storage::disk('public');
        foreach (array_diff($oldPaths, $newPaths) as $orphanPath) {
            if ($disk->exists($orphanPath)) {
                $disk->delete($orphanPath);
            }
        }

        return response()->json([
            'message' => 'Configuración guardada',
            'cards' => $cards,
        ]);
    }

    /**
     * @return array<int, string>
     */
    private function extractStoredHomePaths(): array
    {
        $raw = Setting::getGroup('home_menu')['cards'] ?? null;
        if (! is_string($raw) || $raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $this->collectHomePaths($decoded) : [];
    }

    /**
     * @param array<int, mixed> $cards
     * @return array<int, string>
     */
    private function collectHomePaths(array $cards): array
    {
        $paths = [];
        foreach ($cards as $card) {
            if (! is_array($card)) {
                continue;
            }
            $path = HomeConfigController::extractHomeStoragePath($card['image'] ?? null);
            if ($path !== null) {
                $paths[] = $path;
            }
        }

        return array_values(array_unique($paths));
    }
}
