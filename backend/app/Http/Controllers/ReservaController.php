<?php

namespace App\Http\Controllers;

use App\Models\Reserva;
use App\Services\ReservaMailService;
use App\Services\RestaurantScheduleService;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class ReservaController extends Controller
{
    public function index(Request $request)
    {
        if ($request->user()) {
            return response()->json($request->user()->reservas()->orderBy('fecha', 'desc')->get());
        }

        return response()->json([]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nombre' => 'required|string|max:255',
            'telefono' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'fecha' => 'required|date|after_or_equal:today',
            'hora' => 'required|date_format:H:i',
            'personas' => 'required|integer|min:1|max:20',
            'notas' => 'nullable|string',
        ]);

        $validated['email'] = $validated['email'] ?? $request->user()?->email;
        if (empty($validated['email'])) {
            return response()->json(['message' => 'El correo electrónico es obligatorio.'], 422);
        }

        $dateStr = $validated['fecha'] . ' ' . $validated['hora'];
        $dateTime = Carbon::parse($dateStr, 'America/Mexico_City');

        $scheduleError = RestaurantScheduleService::validateForDateTime($dateTime);
        if ($scheduleError) {
            return response()->json(['message' => $scheduleError], 422);
        }

        $validated['estado'] = 'pendiente';
        if ($request->user()) {
            $validated['user_id'] = $request->user()->id;
        }

        $reserva = Reserva::create($validated);
        \App\Services\EventoService::emitir('reserva', ['admin', 'mesero'], 'Reserva nueva', "{$reserva->nombre} · {$reserva->personas} personas · {$reserva->fecha} {$reserva->hora}", '/staff/reservaciones');

        Log::channel('single')->info('NUEVA_RESERVA', [
            'id' => $reserva->id,
            'nombre' => $reserva->nombre,
            'telefono' => $reserva->telefono,
            'email' => $reserva->email,
            'fecha' => $reserva->fecha,
            'hora' => $reserva->hora,
            'personas' => $reserva->personas,
            'user_id' => $reserva->user_id,
        ]);

        $mailer = app(ReservaMailService::class);
        $mailer->notifyStaff($reserva);
        $mailer->notifyCustomer($reserva, 'pendiente');

        return response()->json([
            'reserva' => $reserva,
            'message' => 'Reservación creada exitosamente. El equipo de POP confirmará tu reservación.',
        ], 201);
    }

    public function cancel(Request $request, $id)
    {
        $reserva = Reserva::where('id', $id)->where('user_id', $request->user()->id)->firstOrFail();

        if ($reserva->estado === 'cancelada') {
            return response()->json(['message' => 'La reserva ya está cancelada.'], 422);
        }

        $reserva->update(['estado' => 'cancelada']);

        return response()->json(['message' => 'Reserva cancelada exitosamente.']);
    }
}
