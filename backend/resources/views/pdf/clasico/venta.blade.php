@php($ver = $doc['mostrar'])
@php($rollo = $doc['papel'] !== 'carta')
@php($f = fn ($px) => round($px * $s['k'], 2).'px')
@php($m = fn ($mm) => round($mm * $s['margen'], 1).'mm')
@php($alinear = ['izquierda' => 'left', 'centro' => 'center', 'derecha' => 'right'][$doc['logo_pos']])
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Ticket {{ $venta->folio }}</title>
    <style>
        /* ticket de 80 o 58 mm (o carta) de ancho (dompdf); lo que se muestra, la letra y el orden los elige cada taller */
        @page { margin: {{ $angosto ? $m(2.5) : ($rollo ? $m(4) : $m(15).' '.$m(60)) }}; }
        body { font-family: {!! $s['letra'] !!}; font-size: {{ $f($angosto ? 7.5 : ($rollo ? 9 : 11)) }}; color: #000; }
        .centro { text-align: center; }
        .linea { border-top: 1px dashed #000; margin: 5px 0; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: top; padding: 1px 0; }
        .der { text-align: right; white-space: nowrap; }
        .grande { font-size: {{ $f($angosto ? 10 : ($rollo ? 12 : 15)) }}; font-weight: bold; }
        .color { color: {{ $doc['color'] }}; }
        .chico { font-size: {{ $f($angosto ? 6.5 : ($rollo ? 7.5 : 9)) }}; }
    </style>
</head>
<body>
    @if ($logo)<div style="text-align: {{ $alinear }};"><img src="{{ $logo }}" style="max-height: {{ round(55 * $s['logo']) }}px; max-width: {{ round(($angosto ? 110 : 150) * min(1, $s['logo'])) }}px;"></div>@endif
    <div class="centro">
        <div class="grande color">{{ $venta->taller->nombre }}</div>
        @if ($doc['encabezado'] !== '')<div>{!! nl2br(e($doc['encabezado'])) !!}</div>@endif
        @if ($ver['direccion'])
            @if ($venta->sucursal?->nombre)<div>Sucursal {{ $venta->sucursal->nombre }}</div>@endif
            @if ($venta->sucursal->direccion)<div>{{ $venta->sucursal->direccion }}</div>@endif
            @if ($venta->sucursal->telefono || $venta->taller->whatsapp)<div>Tel. {{ $venta->sucursal->telefono ?: $venta->taller->whatsapp }}</div>@endif
        @endif
    </div>

    @foreach ($doc['bloques'] as $bloque)
        @switch($bloque)
            @case('datos')
                <div class="linea"></div>
                <div>{{ $doc['titulo'] }} N° {{ str_pad($venta->folio, 5, '0', STR_PAD_LEFT) }}</div>
                <div>{{ $venta->created_at->format('d/m/Y H:i') }}{{ $ver['vendedor'] && $venta->user ? ' · ' . $venta->user->name : '' }}</div>
                @if ($ver['cliente'] && $venta->cliente_nombre)<div>{{ $venta->tipo === 'LOCATARIO' ? 'Locatario' : $e['cliente'] }}: {{ $venta->cliente_nombre }}</div>@endif
                @if ($venta->estatus === 'CANCELADA')<div class="grande centro">*** CANCELADA ***</div>@endif
                @break

            @case('productos')
                <div class="linea"></div>
                <table>
                    @foreach ($venta->detalles as $d)
                        <tr><td colspan="2">{{ $d->nombre }}</td></tr>
                        <tr><td>&nbsp; {{ $d->cantidad }} x {{ dinero($d->precio) }}</td><td class="der">{{ dinero($d->importe) }}</td></tr>
                    @endforeach
                </table>
                @break

            @case('totales')
                <div class="linea"></div>
                <table>
                    @if ((float) $venta->descuento > 0)
                        <tr><td>{{ $e['subtotal'] }}</td><td class="der">{{ dinero($venta->subtotal) }}</td></tr>
                        <tr><td>{{ $e['descuento'] }}</td><td class="der">-{{ dinero($venta->descuento) }}</td></tr>
                    @endif
                    <tr class="grande"><td>{{ $e['total'] }}</td><td class="der">{{ dinero($venta->total) }}</td></tr>
                    @if ($venta->metodo === \App\Models\Venta::MIXTO)
                        @foreach ($venta->desglose() as $forma => $monto)<tr><td>{{ ucfirst(mb_strtolower($forma)) }}</td><td class="der">{{ dinero($monto) }}</td></tr>@endforeach
                        @if ($venta->recibido !== null)<tr><td>Pagó con</td><td class="der">{{ dinero($venta->recibido) }}</td></tr>@endif
                    @else
                    <tr><td>{{ ucfirst(mb_strtolower($venta->metodo)) }}</td><td class="der">{{ $venta->recibido !== null ? dinero($venta->recibido) : '' }}</td></tr>
                    @endif
                    @if ($venta->recibido !== null)<tr><td>{{ $e['cambio'] }}</td><td class="der">{{ dinero($venta->cambio) }}</td></tr>@endif
                </table>
                @break

            @case('clausulas')
                @if ($doc['clausulas'] !== '')
                    <div class="linea"></div>
                    <div class="chico">
                        <div style="font-weight: bold;">{{ $e['clausulas'] }}</div>
                        @foreach (array_filter(array_map('trim', explode("\n", $doc['clausulas']))) as $t)<div>• {{ $t }}</div>@endforeach
                    </div>
                @endif
                @break

            @case('texto')
                @if ($doc['texto'] !== '')
                    <div class="linea"></div>
                    <div>{!! nl2br(e($doc['texto'])) !!}</div>
                @endif
                @break
        @endswitch
    @endforeach

    @if ($pie !== '')
        <div class="linea"></div>
        <div class="centro">{!! nl2br(e($pie)) !!}</div>
    @endif
</body>
</html>
