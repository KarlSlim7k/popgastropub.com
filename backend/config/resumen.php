<?php

return [
    // Destinatario del cierre del día. Vacío = no se envía.
    'email' => env('RESUMEN_DIARIO_EMAIL', ''),
    // Hora local (America/Mexico_City) del envío, formato HH:MM.
    'hora' => env('RESUMEN_DIARIO_HORA', '22:30'),
];
