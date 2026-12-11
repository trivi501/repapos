@php($ver = $doc['mostrar'])
@php($f = fn ($px) => round($px * $s['k'], 2).'px')
@php($m = fn ($mm) => round($mm * $s['margen'], 1).'mm')
@php($alinear = ['izquierda' => 'left', 'centro' => 'center', 'derecha' => 'right'][$doc['logo_pos']])
@php($fechaEntrega = $c->entregado_at?->format('d/m/Y') ?? $c->fecha_entrega?->format('d/m/Y'))
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Recepción {{ $folio }}</title>
    <style>
        /* dompdf: misma hoja que la nota en papel (campos con línea, recuadros redondeados y talón para el cliente) */
        @page { margin: {{ $chica ? $m(6).' '.$m(8) : $m(9).' '.$m(11) }}; }
        body { font-family: {!! $s['letra'] !!}; font-size: {{ $f($chica ? 8 : 10) }}; color: #333; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: bottom; padding: 0 7px; }
        td:first-child { padding-left: 0; }
        td:last-child { padding-right: 0; }
        .etq { font-size: {{ $f(7.5) }}; letter-spacing: 2.2px; color: #444; text-transform: uppercase; }
        .valor { border-bottom: 1px solid #333; min-height: 15px; padding: 3px 1px 2px; font-size: {{ $f($chica ? 9 : 11) }}; color: #111; }
        .chico { font-size: {{ $f(7.5) }}; color: #555; }
        .fila { margin-top: {{ $chica ? '7px' : '11px' }}; }
        .caja { border: 1px solid #333; border-radius: 22px; padding: 9px 18px; margin-top: 13px; }
        .caja .texto { font-size: {{ $f(10.5) }}; color: #111; margin-top: 4px; line-height: 1.35; }
        .marca { text-align: center; }
        .nombre { font-size: {{ $f($chica ? 18 : 25) }}; font-weight: bold; letter-spacing: 2px; color: #3a3a3a; }
        .sub { font-size: {{ $f(9) }}; letter-spacing: 5px; color: #444; text-transform: uppercase; }
        .simbolos span { display: inline-block; vertical-align: middle; }
        .mas { color: #e2d84b; font-size: 22px; font-weight: bold; line-height: 18px; }
        .guion { width: 15px; height: 6px; border-radius: 3px; background: #1a9ad6; margin: 0 3px; }
        .diag { color: #f0b312; font-size: 18px; font-weight: bold; line-height: 18px; }
        .punto { width: 10px; height: 10px; border-radius: 5px; background: {{ $doc['color'] }}; margin-left: 3px; }
        .corte { border-top: 1px dashed #999; margin: 13px -4mm 9px; position: relative; }
        /* en media carta el talón va en la segunda hoja */
        .talon-hoja { {{ $chica ? 'page-break-before: always;' : '' }} }
        .tijera { position: absolute; top: -7px; left: 0; font-size: 10px; color: #999; background: #fff; padding-right: 3px; }
        .firma { border-top: 1px solid #333; text-align: center; padding-top: 3px; margin-top: 38px; }
        .adorno { position: absolute; border-radius: 50%; }
        .contacto { font-size: {{ $f(9) }}; color: #222; line-height: 1.45; }
        .clausulas { font-size: {{ $f(7.5) }}; color: #222; line-height: 1.35; margin: 3px 0 0; padding-left: 12px; }
    </style>
</head>
<body>
    {{-- adornos de fondo, como en la hoja impresa --}}
    @if ($ver['adornos'])
    <div class="adorno" style="top: -8mm; left: 8mm; width: 16mm; height: 16mm; background: #fbd9e8;"></div>
    <div class="adorno" style="top: 100mm; left: -17mm; width: 15mm; height: 15mm; background: #eee3f0;"></div>
    <div class="adorno" style="top: 150mm; right: -17mm; width: 14mm; height: 14mm; background: #fbd9e8;"></div>
    @endif

    {{-- ===================== NOTA DEL TALLER ===================== --}}
    @if ($logo)
        <div style="text-align: {{ $alinear }};"><img src="{{ $logo }}" style="max-height: {{ round(46 * $s['logo']) }}px; max-width: {{ round(160 * $s['logo']) }}px;"></div>
    @endif
    <div class="marca">
        @if ($ver['simbolos'])<div class="simbolos"><span class="mas">+</span><span class="guion"></span><span class="diag">/</span><span class="punto"></span></div>@endif
        <div class="nombre">{{ mb_strtoupper($c->taller->nombre) }}</div>
        <div class="sub">{{ $doc['titulo'] }}</div>
        @if ($doc['encabezado'] !== '')<div class="chico" style="margin-top: 3px;">{!! nl2br(e($doc['encabezado'])) !!}</div>@endif
    </div>

    @foreach ($doc['bloques'] as $bloque)
        @switch($bloque)
            @case('datos')
                <table class="fila">
                    <tr>
                        <td style="width: 46%;"><div class="etq">{{ $e['cliente'] }}</div><div class="valor">{{ $c->cliente }}@if ($c->telefono) <span class="chico">· {{ $c->telefono }}</span>@endif&nbsp;</div></td>
                        <td style="width: 27%;"><div class="etq">{{ $e['fecha'] }}</div><div class="valor">{{ $c->created_at->format('d/m/Y') }}&nbsp;</div></td>
                        <td><div class="etq">{{ $e['folio'] }}</div><div class="valor" style="color: {{ $doc['color'] }}; font-weight: bold;">{{ $folio }}&nbsp;</div></td>
                    </tr>
                </table>
                <table class="fila">
                    <tr>
                        <td style="width: 65%;"><div class="etq">{{ $e['servicio'] }}</div><div class="valor">{{ $c->servicio }}&nbsp;</div></td>
                        <td><div class="etq">{{ $e['modelo'] }}</div><div class="valor">{{ $c->modelo_color }}&nbsp;</div></td>
                    </tr>
                </table>
                <table class="fila">
                    <tr>
                        <td style="width: 33%;"><div class="etq">{{ $e['serie'] }}</div><div class="valor">{{ $c->serie }}&nbsp;</div></td>
                        <td style="width: 33%;"><div class="etq">{{ $e['monto'] }}</div><div class="valor">{{ $ver['precios'] && (float) $c->monto > 0 ? dinero($c->monto) : '' }}@if ($ver['precios'] && (float) $c->anticipo > 0) <span class="chico">· anticipo {{ dinero($c->anticipo) }} · resta {{ dinero($c->resta) }}</span>@endif&nbsp;</div></td>
                        <td><div class="etq">{{ $e['recibio'] }}</div><div class="valor">{{ $c->recibio }}{{ $c->entrego ? ' / '.$c->entrego : '' }}&nbsp;</div></td>
                    </tr>
                </table>
                @break

            @case('entrega_con')
                <div class="caja" style="height: {{ $chica ? '55px' : '80px' }};">
                    <div class="etq">{{ $e['entrega_con'] }}</div>
                    <div class="texto">{!! nl2br(e($c->entrega_con)) !!}</div>
                </div>
                @break

            @case('observaciones')
                <div class="caja" style="height: {{ $chica ? '70px' : '115px' }};">
                    <div class="etq">{{ $e['observaciones'] }}</div>
                    <div class="texto">{!! nl2br(e($c->observaciones)) !!}</div>
                </div>
                @break

            @case('extras')
                @if ($ver['extras'] && count($extras))
                    @foreach (array_chunk($extras, 3) as $fila)
                        <table class="fila">
                            <tr>
                                @foreach ($fila as [$etiqueta, $valor])
                                    <td style="width: 33%;"><div class="etq">{{ $etiqueta }}</div><div class="valor">{{ $valor }}&nbsp;</div></td>
                                @endforeach
                                @for ($i = count($fila); $i < 3; $i++)<td style="width: 33%;"></td>@endfor
                            </tr>
                        </table>
                    @endforeach
                @endif
                @break

            @case('entrega')
                <table class="fila">
                    <tr>
                        <td style="width: 65%;"><div class="etq">{{ $e['cliente'] }}</div><div class="valor">{{ $c->cliente }}&nbsp;</div></td>
                        <td><div class="etq">{{ $e['fecha_entrega'] }}</div><div class="valor">{{ $fechaEntrega }}&nbsp;</div></td>
                    </tr>
                </table>
                <table class="fila">
                    <tr>
                        <td style="width: 13%;"><div class="etq" style="padding-bottom: 3px;">{{ $e['entregado'] }}&nbsp;</div></td>
                        <td><div class="valor">{{ $c->entregado_at ? $c->entregado_at->format('d/m/Y H:i').($c->entrego ? ' · '.$c->entrego : '') : '' }}&nbsp;</div></td>
                    </tr>
                </table>
                @break

            @case('clausulas')
                @if ($doc['clausulas'] !== '')
                    <div class="fila">
                        <div class="etq">{{ $e['clausulas'] }}</div>
                        <ul class="clausulas">
                            @foreach (array_filter(array_map('trim', explode("\n", $doc['clausulas']))) as $t)<li>{{ $t }}</li>@endforeach
                        </ul>
                    </div>
                @endif
                @break

            @case('firmas')
                @if ($ver['firmas'])
                    <table>
                        <tr>
                            <td style="width: 50%;">
                                @if ($firma)
                                    <div style="text-align: center; margin-top: 8px;"><img src="{{ $firma }}" style="max-height: 44px; max-width: 200px;"></div>
                                    <div class="firma" style="margin-top: 0;"><span class="etq">{{ $e['firma_cliente'] }} (de enterado)</span><br><span class="chico">{{ $c->firma_nombre }} · {{ $c->firmado_at->format('d/m/Y H:i') }}</span></div>
                                @else
                                    <div class="firma"><span class="etq">{{ $e['firma_cliente'] }}</span></div>
                                @endif
                            </td>
                            <td><div class="firma"><span class="etq">{{ $e['firma_recibe'] }}</span>@if ($firma)<br><span class="chico">&nbsp;</span>@endif&nbsp;</div></td>
                        </tr>
                    </table>
                @endif
                @break

            @case('texto')
                @if ($doc['texto'] !== '')
                    <div class="fila contacto">{!! nl2br(e($doc['texto'])) !!}</div>
                @endif
                @break
        @endswitch
    @endforeach

    {{-- ===================== TALÓN PARA EL CLIENTE ===================== --}}
    @if ($ver['talon'])
    <div class="talon-hoja"></div>
    <div class="corte"><span class="tijera">✂</span></div>

    <table>
        <tr>
            <td style="width: 60%; vertical-align: top;">
                @if ($logo)
                    <img src="{{ $logo }}" style="max-height: {{ round(30 * $s['logo']) }}px; max-width: {{ round(110 * $s['logo']) }}px;"><br>
                @endif
                @if ($ver['simbolos'])<div class="simbolos"><span class="mas">+</span><span class="guion"></span><span class="diag">/</span><span class="punto"></span></div>@endif
                <div class="nombre" style="font-size: {{ $f(20) }};">{{ mb_strtoupper($c->taller->nombre) }}</div>
                <div class="sub" style="font-size: {{ $f(8) }};">{{ $doc['titulo'] }}</div>
            </td>
            <td><div class="etq">{{ $e['folio'] }}</div><div class="valor" style="color: {{ $doc['color'] }}; font-weight: bold;">{{ $folio }}&nbsp;</div></td>
        </tr>
    </table>
    <table class="fila">
        <tr>
            <td style="width: 38%;"><div class="etq">{{ $e['cliente'] }}</div><div class="valor">{{ $c->cliente }}&nbsp;</div></td>
            <td style="width: 31%;"><div class="etq">{{ $e['serie'] }}</div><div class="valor">{{ $c->serie }}&nbsp;</div></td>
            <td><div class="etq">{{ $e['fecha'] }}</div><div class="valor">{{ $c->created_at->format('d/m/Y') }}&nbsp;</div></td>
        </tr>
    </table>
    <table class="fila">
        <tr>
            <td style="width: 33%;"><div class="etq">{{ $e['monto'] }}</div><div class="valor">{{ $ver['precios'] && (float) $c->monto > 0 ? dinero($c->monto) : '' }}@if ($ver['precios'] && (float) $c->anticipo > 0) <span class="chico">· resta {{ dinero($c->resta) }}</span>@endif&nbsp;</div></td>
            <td style="width: 36%;"><div class="etq">{{ $e['fecha_entrega'] }}</div><div class="valor">{{ $fechaEntrega }}&nbsp;</div></td>
            <td><div class="etq">{{ $e['garantia'] }}</div><div class="valor">{{ $c->garantia }}&nbsp;</div></td>
        </tr>
    </table>
    <table class="fila">
        <tr>
            <td style="width: 13%;"><div class="etq" style="padding-bottom: 3px;">{{ $e['entregado'] }}&nbsp;</div></td>
            <td style="width: 40%;"><div class="valor">{{ $c->entregado_at?->format('d/m/Y H:i') }}&nbsp;</div></td>
            <td style="width: 9%;"><div class="etq" style="padding-bottom: 3px;">Firma:&nbsp;</div></td>
            <td><div class="valor">&nbsp;&nbsp;</div></td>
        </tr>
    </table>
    @endif

    <div class="contacto" style="margin-top: 10px;">
        @if ($ver['direccion'])
            @if ($c->sucursal?->direccion)<div>Dirección: {{ $c->sucursal->direccion }}</div>@endif
            @if ($c->sucursal?->telefono || $c->taller->whatsapp)<div>WhatsApp: {{ $c->sucursal?->telefono ?: $c->taller->whatsapp }}</div>@endif
        @endif
        @if ($pie !== '')<div>{!! nl2br(e($pie)) !!}</div>@endif
    </div>
</body>
</html>
