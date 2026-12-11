<!DOCTYPE html>
<html lang="es">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Cierre del día — POP Perote</title></head>
<body style="margin:0; padding:0; background-color:#0D0D0D; font-family:'Helvetica Neue', Arial, sans-serif;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#0D0D0D; padding:32px 16px;">
<tr><td align="center">
<table role="presentation" width="520" cellspacing="0" cellpadding="0" style="max-width:520px; width:100%; background-color:#1a1a1a; border-radius:12px; overflow:hidden; border:1px solid #333;">
    <tr><td style="background:#732817; padding:24px 32px; text-align:center;">
        <h1 style="margin:0; color:#F2C777; font-size:24px; letter-spacing:2px;">POP PEROTE</h1>
        <p style="margin:6px 0 0; color:#F2C894; font-size:13px;">Cierre del día · {{ $r['fecha'] }}</p>
    </td></tr>
    <tr><td style="padding:28px 32px; color:#e0e0e0; font-size:15px; line-height:1.6;">
        <p style="margin:0 0 4px; color:#F2C894; font-size:13px;">Ventas cobradas (ingresos, no utilidad)</p>
        <p style="margin:0 0 20px; color:#F2C777; font-size:32px; font-weight:800;">${{ number_format($r['ventas_cobradas'], 2) }}</p>
        <p style="margin:0 0 20px;">{{ $r['pedidos_cobrados'] }} pedidos cobrados · ticket promedio ${{ number_format($r['ticket_promedio'], 2) }}</p>

        @if(count($r['por_metodo']))
        <h3 style="margin:0 0 8px; color:#D96725; font-size:14px;">Por método de pago</h3>
        @foreach($r['por_metodo'] as $m)
            <p style="margin:0;">{{ ucfirst($m['metodo']) }}: ${{ number_format($m['ventas'], 2) }} ({{ $m['pagos'] }})</p>
        @endforeach
        <p style="margin:0 0 20px;"></p>
        @endif

        @if(count($r['top_productos']))
        <h3 style="margin:0 0 8px; color:#D96725; font-size:14px;">Lo más vendido</h3>
        @foreach($r['top_productos'] as $p)
            <p style="margin:0;">{{ $p['nombre'] }} — {{ $p['cantidad'] }}</p>
        @endforeach
        <p style="margin:0 0 20px;"></p>
        @endif

        <h3 style="margin:0 0 8px; color:#D96725; font-size:14px;">Bebidas que puntúan (Bar Stars)</h3>
        <p style="margin:0 0 20px;">{{ $r['bebidas_que_puntuan']['aprobadas'] }} aprobadas · {{ $r['bebidas_que_puntuan']['puntos'] }} puntos · {{ $r['bebidas_que_puntuan']['pendientes_de_aprobar'] }} ventas por aprobar</p>

        <h3 style="margin:0 0 8px; color:#D96725; font-size:14px;">Tickets subidos hoy</h3>
        <p style="margin:0 0 20px;">{{ $r['tickets_subidos']['ventas_manuales_al_ranking'] }} ventas al ranking · {{ $r['tickets_subidos']['tickets_canjeados'] }} tickets canjeados</p>

        <h3 style="margin:0 0 8px; color:#D96725; font-size:14px;">Pendientes</h3>
        <p style="margin:0;">{{ $r['por_cobrar'] }} por cobrar · {{ $r['transferencias_sin_validar'] }} transferencias sin validar</p>
    </td></tr>
</table>
</td></tr>
</table>
</body>
</html>
