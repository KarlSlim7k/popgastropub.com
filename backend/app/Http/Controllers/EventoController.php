<?php

namespace App\Http\Controllers;

use App\Services\EventoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EventoController extends Controller
{
    /**
     * GET /api/eventos?since=<id>
     * Sin "since" devuelve los últimos eventos (para la campana) con inicial=true: el cliente no hace sonar esos.
     */
    public function index(Request $request): JsonResponse
    {
        $since = $request->query('since');
        $since = is_numeric($since) ? (int) $since : null;

        // Atajo barato: si no hay eventos posteriores en toda la tabla, no se filtra nada.
        $ultimo = EventoService::ultimoId();
        if ($since !== null && $since >= $ultimo) {
            return response()->json(['data' => [], 'ultimo_id' => $ultimo, 'inicial' => false]);
        }

        $eventos = EventoService::para($request->user(), $since);

        return response()->json([
            'data' => $eventos->map(fn ($e) => [
                'id' => $e->id,
                'tipo' => $e->tipo,
                'titulo' => $e->titulo,
                'cuerpo' => $e->cuerpo,
                'url' => $e->url,
                'data' => $e->data,
                'created_at' => $e->created_at?->toIso8601String(),
            ])->values(),
            'ultimo_id' => max($ultimo, (int) $eventos->max('id')),
            'inicial' => $since === null,
        ]);
    }
}
