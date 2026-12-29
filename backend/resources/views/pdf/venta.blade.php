@php($ver = $doc['mostrar'])
@php($rollo = $doc['papel'] !== 'carta')
@php($c = $doc['color'])
@php($f = fn ($px) => round($px * $s['k'], 2).'px')
@php($m = fn ($mm) => round($mm * $s['margen'], 1).'mm')
@php($alinear = ['izquierda' => 'left', 'centro' => 'center', 'derecha' => 'right'][$doc['logo_pos']])
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Ticket {{ $venta->folio }}</title>
    <style>
        /* Diseño moderno del ticket (80, 58 mm o carta): franja con el folio, productos en renglones y total resaltado. */
        @page { margin: {{ $angosto ? $m(2.5) : ($rollo ? $m(4) : $m(15).' '.$m(55)) }}; }
        body { font-family: {!! $s['letra'] !!}; font-size: {{ $f($angosto ? 7.5 : ($rollo ? 9 : 11)) }}; color: #000; }
        .centro { text-align: center; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: top; padding: 1px 0; }
        .der { text-align: right; white-space: nowrap; }
        .taller { font-size: {{ $f($angosto ? 11 : ($rollo ? 13.5 : 17)) }}; font-weight: bold; color: {{ $c }}; }
        .chico { font-size: {{ $f($angosto ? 6.3 : ($rollo ? 7.3 : 9)) }}; }
        .franja { background: {{ $c }}; color: #fff; border-radius: 5px; padding: 3px 6px; margin: 5px 0 3px; }
        .franja td { padding: 0; vertical-align: middle; }
        .folio { font-weight: bold; font-size: {{ $f($angosto ? 9.5 : ($rollo ? 11 : 13)) }}; }
        .seccion { font-size: {{ $f($angosto ? 6.5 : ($rollo ? 7.5 : 9)) }}; font-weight: bold; letter-spacing: 1px; text-transform: uppercase; color: {{ $c }}; border-bottom: 1.5px solid {{ $c }}; margin: 5px 0 2px; padding-bottom: 1px; }
        .producto td { border-bottom: 1px dotted #9ca3af; padding: 2px 0; }
        .total { background: {{ $c }}; color: #fff; border-radius: 5px; margin-top: 3px; }
        .total td { padding: 3px 6px; font-weight: bold; font-size: {{ $f($angosto ? 10.5 : ($rollo ? 12.5 : 15)) }}; }
        .cancelada { border: 2px solid #b91c1c; color: #b91c1c; border-radius: 5px; text-align: center; font-weight: bold; padding: 2px; margin: 4px 0; }
        .caja { border: 1px solid #000; border-radius: 5px; padding: 3px 5px; margin-top: 4px; }
        .pie { border-top: 1.5px solid {{ $c }}; margin-top: 7px; padding-top: 4px; text-align: center; }
        @include('pdf.partes.variante', ['pieza' => 'ticket'])
    </style>
</head>
<body>
    {{-- logo a un lado del nombre (izquierda o derecha) o arriba al centro --}}
    @php($logoLado = $logo && $doc['logo_pos'] !== 'centro')
    @php($imgLogo = $logo ? '<img src="'.$logo.'" style="max-height: '.round(45 * $s['logo']).'px; max-width: '.min($angosto ? 85 : 115, round(($angosto ? 55 : 75) * $s['logo'])).'px;">' : '')
    @if ($logo && ! $logoLado)<div class="centro"><img src="{{ $logo }}" style="max-height: {{ round(55 * $s['logo']) }}px; max-width: {{ round(($angosto ? 110 : 150) * min(1, $s['logo'])) }}px;"></div>@endif
    @if ($logoLado)<table><tr>@if ($doc['logo_pos'] === 'izquierda')<td style="width: 1%; padding-right: 5px; vertical-align: middle;">{!! $imgLogo !!}</td>@endif<td style="vertical-align: middle;">@endif
    <div class="centro">
        <div class="taller">{{ $venta->taller->nombre }}</div>
        @if ($doc['encabezado'] !== '')<div class="chico">{!! nl2br(e($doc['encabezado'])) !!}</div>@endif
        @if ($ver['direccion'])
            @if ($venta->sucursal?->nombre)<div class="chico">Sucursal {{ $venta->sucursal->nombre }}</div>@endif
            @if ($venta->sucursal->direccion)<div class="chico">{{ $venta->sucursal->direccion }}</div>@endif
            @if ($venta->sucursal->telefono || $venta->taller->whatsapp)<div class="chico">Tel. {{ $venta->sucursal->telefono ?: $venta->taller->whatsapp }}</div>@endif
        @endif
    </div>
    @if ($logoLado)</td>@if ($doc['logo_pos'] === 'derecha')<td style="width: 1%; padding-left: 5px; vertical-align: middle;">{!! $imgLogo !!}</td>@endif</tr></table>@endif
    @foreach ($doc['bloques'] as $bloque)
        @switch($bloque)
            @case('datos')
                <table class="franja">
                    <tr>
                        <td class="folio">{{ $doc['titulo'] }} N° {{ str_pad($venta->folio, 5, '0', STR_PAD_LEFT) }}</td>
                        <td class="der chico">{{ $venta->created_at->format('d/m/Y H:i') }}</td>
                    </tr>
                </table>
                @if ($ver['vendedor'] && $venta->user)<div class="chico">Atendió: {{ $venta->user->name }}</div>@endif
                @if ($ver['cliente'] && $venta->cliente_nombre)<div>{{ $venta->tipo === 'LOCATARIO' ? 'Locatario' : $e['cliente'] }}: <b>{{ $venta->cliente_nombre }}</b></div>@endif
                @if ($venta->estatus === 'CANCELADA')<div class="cancelada">CANCELADA</div>@endif
                @break

            @case('productos')
                <div class="seccion">Productos</div>
                <table>
                    @foreach ($venta->detalles as $d)
                        <tr class="producto">
                            <td>{{ $d->nombre }}<br><span class="chico">{{ $d->cantidad }} × {{ dinero($d->precio) }}</span></td>
                            <td class="der" style="vertical-align: bottom;">{{ dinero($d->importe) }}</td>
                        </tr>
                    @endforeach
                </table>
                @break

            @case('totales')
                <table style="margin-top: 3px;">
                    @if ((float) $venta->descuento > 0)
                        <tr><td>{{ $e['subtotal'] }}</td><td class="der">{{ dinero($venta->subtotal) }}</td></tr>
                        <tr><td>{{ $e['descuento'] }}</td><td class="der">-{{ dinero($venta->descuento) }}</td></tr>
                    @endif
                </table>
                <table class="total"><tr><td>{{ $e['total'] }}</td><td class="der">{{ dinero($venta->total) }}</td></tr></table>
                <table style="margin-top: 2px;">
                    @if ($venta->metodo === \App\Models\Venta::MIXTO)
                        @foreach ($venta->desglose() as $forma => $monto)<tr><td>{{ ucfirst(mb_strtolower($forma)) }}</td><td class="der">{{ dinero($monto) }}</td></tr>@endforeach
                        @if ($venta->recibido !== null)<tr><td>Pagó con</td><td class="der">{{ dinero($venta->recibido) }}</td></tr>@endif
                    @else
                    <tr><td>{{ ucfirst(mb_strtolower($venta->metodo)) }}</td><td class="der">{{ $venta->recibido !== null ? dinero($venta->recibido) : '' }}</td></tr>
                    @endif
                    @if ($venta->recibido !== null)<tr><td>{{ $e['cambio'] }}</td><td class="der"><b>{{ dinero($venta->cambio) }}</b></td></tr>@endif
                </table>
                @break

            @case('clausulas')
                @if ($doc['clausulas'] !== '')
                    <div class="seccion">{{ $e['clausulas'] }}</div>
                    <div class="chico">
                        @foreach (array_filter(array_map('trim', explode("\n", $doc['clausulas']))) as $t)<div>• {{ $t }}</div>@endforeach
                    </div>
                @endif
                @break

            @case('texto')
                @if ($doc['texto'] !== '')
                    <div class="caja">{!! nl2br(e($doc['texto'])) !!}</div>
                @endif
                @break
        @endswitch
    @endforeach

    @if ($pie !== '')
        <div class="pie">{!! nl2br(e($pie)) !!}</div>
    @endif
</body>
</html>
