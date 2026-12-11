<?php

namespace App\Http\Controllers;

use App\Mcp\McpServer;
use Illuminate\Http\Request;

/** Punto de entrada MCP (solo lectura). Protegido por token con habilidad mcp:read y rol admin. */
class McpController extends Controller
{
    public function handle(Request $request, McpServer $server)
    {
        $msg = $request->json()->all();

        // Lotes JSON-RPC: se procesan uno a uno con el mismo servidor de solo lectura.
        if (array_is_list($msg) && $msg !== []) {
            $respuestas = array_values(array_filter(array_map(
                fn ($m) => is_array($m) ? $server->manejar($m) : null,
                array_slice($msg, 0, 20)
            )));

            return $respuestas === [] ? response()->noContent(202) : response()->json($respuestas);
        }

        $respuesta = $server->manejar($msg);

        return $respuesta === null ? response()->noContent(202) : response()->json($respuesta);
    }
}
