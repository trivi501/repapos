@php($ver = $doc['mostrar'])
@php($rollo = $doc['papel'] !== 'carta')
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Ticket {{ $venta->folio }}</title>
    <style>
        /* ticket de 80 o 58 mm (o carta) de ancho (dompdf); lo que se muestra lo elige cada taller */
        @page { margin: {{ $angosto ? '2.5mm' : ($rollo ? '4mm' : '15mm 60mm') }}; }
        body { font-family: "DejaVu Sans Mono", monospace; font-size: {{ $angosto ? '7.5px' : ($rollo ? '9px' : '11px') }}; color: #000; }
        .centro { text-align: center; }
        .linea { border-top: 1px dashed #000; margin: 5px 0; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: top; padding: 1px 0; }
        .der { text-align: right; white-space: nowrap; }
        .grande { font-size: {{ $angosto ? '10px' : ($rollo ? '12px' : '15px') }}; font-weight: bold; }
        .color { color: {{ $doc['color'] }}; }
    </style>
</head>
<body>
    <div class="centro">
        @if ($logo)<img src="{{ $logo }}" style="max-height: 55px; max-width: {{ $angosto ? '110px' : '150px' }};"><br>@endif
        <div class="grande color">{{ $venta->taller->nombre }}</div>
        @if ($doc['encabezado'] !== '')<div>{!! nl2br(e($doc['encabezado'])) !!}</div>@endif
        @if ($ver['direccion'])
            @if ($venta->sucursal->direccion)<div>{{ $venta->sucursal->direccion }}</div>@endif
            @if ($venta->sucursal->telefono)<div>Tel. {{ $venta->sucursal->telefono }}</div>@endif
        @endif
    </div>
    <div class="linea"></div>
    <div>{{ $doc['titulo'] }} N° {{ str_pad($venta->folio, 5, '0', STR_PAD_LEFT) }}</div>
    <div>{{ $venta->created_at->format('d/m/Y H:i') }}{{ $ver['vendedor'] && $venta->user ? ' · ' . $venta->user->name : '' }}</div>
    @if ($ver['cliente'] && $venta->cliente_nombre)<div>{{ $venta->tipo === 'LOCATARIO' ? 'Locatario' : 'Cliente' }}: {{ $venta->cliente_nombre }}</div>@endif
    @if ($venta->estatus === 'CANCELADA')<div class="grande centro">*** CANCELADA ***</div>@endif
    <div class="linea"></div>
    <table>
        @foreach ($venta->detalles as $d)
            <tr><td colspan="2">{{ $d->nombre }}</td></tr>
            <tr><td>&nbsp; {{ $d->cantidad }} x {{ dinero($d->precio) }}</td><td class="der">{{ dinero($d->importe) }}</td></tr>
        @endforeach
    </table>
    <div class="linea"></div>
    <table>
        @if ((float) $venta->descuento > 0)
            <tr><td>Subtotal</td><td class="der">{{ dinero($venta->subtotal) }}</td></tr>
            <tr><td>Descuento</td><td class="der">-{{ dinero($venta->descuento) }}</td></tr>
        @endif
        <tr class="grande"><td>TOTAL</td><td class="der">{{ dinero($venta->total) }}</td></tr>
        <tr><td>{{ ucfirst(mb_strtolower($venta->metodo)) }}</td><td class="der">{{ $venta->recibido !== null ? dinero($venta->recibido) : '' }}</td></tr>
        @if ($venta->recibido !== null)<tr><td>Cambio</td><td class="der">{{ dinero($venta->cambio) }}</td></tr>@endif
    </table>
    @if ($pie !== '')
        <div class="linea"></div>
        <div class="centro">{!! nl2br(e($pie)) !!}</div>
    @endif
</body>
</html>
