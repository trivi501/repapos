@php($ver = $doc['mostrar'])
@php($col = $doc['color'])
@php($f = fn ($px) => round($px * $s['k'], 2).'px')
@php($m = fn ($mm) => round($mm * $s['margen'], 1).'mm')
@php($fechaEntrega = $c->entregado_at?->format('d/m/Y') ?? $c->fecha_entrega?->format('d/m/Y'))
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Recepción {{ $folio }}</title>
    <style>
        /* Diseño moderno de la nota de consolas: franja de color, campos en tarjetas y talón recortable. */
        @page { margin: {{ $chica ? $m(6).' '.$m(8) : $m(9).' '.$m(11) }}; }
        body { font-family: {!! $s['letra'] !!}; font-size: {{ $f($chica ? 8 : 9.5) }}; color: #1f2937; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: top; padding: 0; }
        .franja { background: {{ $col }}; color: #fff; border-radius: 9px; }
        .franja td { padding: {{ $chica ? '7px 10px' : '11px 14px' }}; vertical-align: middle; }
        .nombre { font-size: {{ $f($chica ? 15 : 21) }}; font-weight: bold; letter-spacing: 1.5px; }
        .sub { font-size: {{ $f($chica ? 7 : 8.5) }}; letter-spacing: 3px; text-transform: uppercase; opacity: 0.92; }
        .encabezado { font-size: {{ $f($chica ? 6.5 : 7.5) }}; opacity: 0.9; margin-top: 2px; }
        .folio-caja { background: #fff; color: {{ $col }}; border-radius: 7px; text-align: center; padding: {{ $chica ? '4px 6px' : '6px 10px' }}; }
        .folio-caja .t { font-size: {{ $f(6.5) }}; letter-spacing: 1.5px; text-transform: uppercase; font-weight: bold; }
        .folio-caja .n { font-size: {{ $f($chica ? 17 : 23) }}; font-weight: bold; line-height: 1.1; }
        .folio-caja .d { font-size: {{ $f(7) }}; color: #4b5563; }
        .logo-caja { background: #fff; border-radius: 7px; padding: 4px; text-align: center; }
        .rejilla { border-collapse: separate; border-spacing: 0 {{ $chica ? '4px' : '6px' }}; width: 100%; }
        .rejilla td.campo + td.campo { border-left-width: 1px; }
        .hueco { width: {{ $chica ? '4px' : '6px' }}; }
        .campo { border: 1px solid {{ $s['medio'] }}; border-radius: 7px; padding: {{ $chica ? '3px 7px' : '5px 9px' }}; }
        .etq { font-size: {{ $f($chica ? 6 : 7) }}; letter-spacing: 1.3px; color: {{ $col }}; text-transform: uppercase; font-weight: bold; }
        .valor { font-size: {{ $f($chica ? 9 : 11) }}; color: #111827; min-height: {{ $chica ? '11px' : '14px' }}; padding-top: 1px; }
        .chico { font-size: {{ $f($chica ? 6.5 : 7.5) }}; color: #4b5563; }
        .caja { border: 1px solid {{ $s['medio'] }}; border-radius: 9px; margin-top: {{ $chica ? '4px' : '6px' }}; }
        .caja-titulo { background: {{ $s['suave'] }}; border-radius: 9px 9px 0 0; border-bottom: 1px solid {{ $s['medio'] }}; padding: {{ $chica ? '3px 9px' : '4px 11px' }}; }
        .caja .texto { font-size: {{ $f($chica ? 9 : 10.5) }}; color: #111827; padding: {{ $chica ? '4px 9px' : '6px 11px' }}; line-height: 1.35; }
        .clausulas { font-size: {{ $f($chica ? 6.5 : 7.5) }}; color: #374151; line-height: 1.35; margin: 0; padding: {{ $chica ? '4px 9px 4px 20px' : '6px 11px 6px 24px' }}; }
        .firma { border-top: 1px solid #374151; text-align: center; padding-top: 3px; margin-top: {{ $chica ? '26px' : '36px' }}; }
        .firma .etq { color: #374151; }
        .talon { border: 1.5px dashed {{ $s['medio'] }}; border-radius: 10px; padding: {{ $chica ? '7px 9px' : '9px 12px' }}; position: relative; }
        .talon-hoja { }
        .talon-bloque { page-break-inside: avoid; }
        .tijera { border-top: 1.5px dashed #9ca3af; margin: {{ $chica ? '10px' : '14px' }} 0 8px; position: relative; }
        .tijera span { position: absolute; top: -8px; left: 0; background: #fff; color: #9ca3af; font-size: 11px; padding-right: 4px; }
        .adorno { position: absolute; border-radius: 50%; }
        .contacto { margin-top: 8px; border-top: 2px solid {{ $col }}; padding-top: 5px; font-size: {{ $f($chica ? 7 : 8.5) }}; color: #374151; text-align: center; line-height: 1.45; }
        .simbolos span { display: inline-block; vertical-align: middle; }
        .mas { color: #fde047; font-size: 18px; font-weight: bold; line-height: 14px; }
        .guion { width: 13px; height: 5px; border-radius: 3px; background: #7dd3fc; margin: 0 3px; }
        .diag { color: #fcd34d; font-size: 15px; font-weight: bold; line-height: 14px; }
        .punto { width: 8px; height: 8px; border-radius: 4px; background: #fff; margin-left: 3px; }
        @include('pdf.partes.variante')
    </style>
</head>
<body>
    @if ($ver['adornos'])
        <div class="adorno" style="top: 150mm; right: -17mm; width: 16mm; height: 16mm; background: {{ $s['suave'] }};"></div>
        <div class="adorno" style="top: 95mm; left: -18mm; width: 15mm; height: 15mm; background: {{ $s['suave'] }};"></div>
    @endif

    {{-- ===================== NOTA DEL TALLER ===================== --}}
    @if ($logo && $doc['logo_pos'] === 'centro')
        <div style="text-align: center; margin-bottom: 5px;"><img src="{{ $logo }}" style="max-height: {{ round(46 * $s['logo']) }}px; max-width: {{ round(160 * $s['logo']) }}px;"></div>
    @endif
    <table class="franja">
        <tr>
            @if ($logo && $doc['logo_pos'] === 'izquierda')
                <td style="width: {{ round(66 * $s['logo']) }}px;"><div class="logo-caja"><img src="{{ $logo }}" style="max-height: {{ round(46 * $s['logo']) }}px; max-width: {{ round(58 * $s['logo']) }}px;"></div></td>
            @endif
            <td>
                @if ($ver['simbolos'])<div class="simbolos"><span class="mas">+</span><span class="guion"></span><span class="diag">/</span><span class="punto"></span></div>@endif
                <div class="nombre">{{ mb_strtoupper($c->taller->nombre) }}</div>
                <div class="sub">{{ $doc['titulo'] }}</div>
                @if ($doc['encabezado'] !== '')<div class="encabezado">{!! nl2br(e($doc['encabezado'])) !!}</div>@endif
            </td>
            @if ($logo && $doc['logo_pos'] === 'derecha')
                <td style="width: {{ round(66 * $s['logo']) }}px;"><div class="logo-caja"><img src="{{ $logo }}" style="max-height: {{ round(46 * $s['logo']) }}px; max-width: {{ round(58 * $s['logo']) }}px;"></div></td>
            @endif
            <td style="width: {{ round(($chica ? 95 : 125) * $s['k']) }}px;">
                <div class="folio-caja">
                    <div class="t">{{ $e['folio'] }}</div>
                    <div class="n">{{ $folio }}</div>
                    <div class="d">{{ $e['fecha'] }}: {{ $c->created_at->format('d/m/Y') }}</div>
                </div>
            </td>
        </tr>
    </table>

    @foreach ($doc['bloques'] as $bloque)
        @switch($bloque)
            @case('datos')
                <table class="rejilla" style="margin-top: 2px;">
                    <tr>
                        <td class="campo" colspan="3" style="width: 66%;"><div class="etq">{{ $e['cliente'] }}</div><div class="valor">{{ $c->cliente }}@if ($c->telefono) <span class="chico">· {{ $c->telefono }}</span>@endif</div></td>
                        <td class="hueco"></td>
                        <td class="campo"><div class="etq">{{ $e['recibio'] }}</div><div class="valor">{{ $c->recibio }}{{ $c->entrego ? ' / '.$c->entrego : '' }}</div></td>
                    </tr>
                    <tr>
                        <td class="campo" colspan="3"><div class="etq">{{ $e['servicio'] }}</div><div class="valor">{{ $c->servicio }}</div></td>
                        <td class="hueco"></td>
                        <td class="campo"><div class="etq">{{ $e['modelo'] }}</div><div class="valor">{{ $c->modelo_color }}</div></td>
                    </tr>
                    <tr>
                        <td class="campo" style="width: 33%;"><div class="etq">{{ $e['serie'] }}</div><div class="valor">{{ $c->serie }}</div></td>
                        <td class="hueco"></td>
                        <td class="campo" colspan="3" style="background: {{ $ver['precios'] && (float) $c->monto > 0 ? $s['suave'] : '#fff' }};">
                            <div class="etq">{{ $e['monto'] }}</div>
                            <div class="valor">
                                @if ($ver['precios'] && (float) $c->monto > 0)
                                    <b>{{ dinero($c->monto) }}</b>
                                    @if ((float) $c->anticipo > 0)<span class="chico"> · anticipo {{ dinero($c->anticipo) }} · resta <b style="color: {{ $col }};">{{ dinero($c->resta) }}</b></span>@endif
                                @endif
                            </div>
                        </td>
                    </tr>
                </table>
                @break

            @case('entrega_con')
                <div class="caja">
                    <div class="caja-titulo"><span class="etq">{{ $e['entrega_con'] }}</span></div>
                    <div class="texto" style="min-height: {{ $chica ? '34px' : '52px' }};">{!! nl2br(e($c->entrega_con)) !!}</div>
                </div>
                @break

            @case('observaciones')
                <div class="caja">
                    <div class="caja-titulo"><span class="etq">{{ $e['observaciones'] }}</span></div>
                    <div class="texto" style="min-height: {{ $chica ? '44px' : '78px' }};">{!! nl2br(e($c->observaciones)) !!}</div>
                </div>
                @break

            @case('extras')
                @if ($ver['extras'] && count($extras))
                    <table class="rejilla">
                        @foreach (array_chunk($extras, 3) as $fila)
                            <tr>
                                @foreach ($fila as $i => [$etiqueta, $valor])
                                    @if ($i > 0)<td class="hueco"></td>@endif
                                    <td class="campo" style="width: 33%;"><div class="etq">{{ $etiqueta }}</div><div class="valor">{{ $valor }}</div></td>
                                @endforeach
                                @for ($i = count($fila); $i < 3; $i++)<td class="hueco"></td><td style="width: 33%;"></td>@endfor
                            </tr>
                        @endforeach
                    </table>
                @endif
                @break

            @case('entrega')
                <table class="rejilla">
                    <tr>
                        <td class="campo" style="width: 33%;"><div class="etq">{{ $e['fecha_entrega'] }}</div><div class="valor">{{ $fechaEntrega }}</div></td>
                        <td class="hueco"></td>
                        <td class="campo" style="width: 33%;"><div class="etq">{{ $e['garantia'] }}</div><div class="valor">{{ $c->garantia }}</div></td>
                        <td class="hueco"></td>
                        <td class="campo"><div class="etq">{{ $e['entregado'] }}</div><div class="valor">{{ $c->entregado_at ? $c->entregado_at->format('d/m/Y H:i').($c->entrego ? ' · '.$c->entrego : '') : '' }}</div></td>
                    </tr>
                </table>
                @break

            @case('clausulas')
                @if ($doc['clausulas'] !== '')
                    <div class="caja">
                        <div class="caja-titulo"><span class="etq">{{ $e['clausulas'] }}</span></div>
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
                            <td style="width: 46%;">
                                @if ($firma)
                                    <div style="text-align: center; margin-top: 6px;"><img src="{{ $firma }}" style="max-height: 44px; max-width: 200px;"></div>
                                    <div class="firma" style="margin-top: 0;"><span class="etq">{{ $e['firma_cliente'] }} (de enterado)</span><br><span class="chico">{{ $c->firma_nombre }} · {{ $c->firmado_at->format('d/m/Y H:i') }}</span></div>
                                @else
                                    <div class="firma"><span class="etq">{{ $e['firma_cliente'] }}</span></div>
                                @endif
                            </td>
                            <td style="width: 8%;"></td>
                            <td><div class="firma"><span class="etq">{{ $e['firma_recibe'] }}</span>@if ($firma)<br><span class="chico">&nbsp;</span>@endif</div></td>
                        </tr>
                    </table>
                @endif
                @break

            @case('texto')
                @if ($doc['texto'] !== '')
                    <div class="caja" style="border-left: 4px solid {{ $col }};"><div class="texto">{!! nl2br(e($doc['texto'])) !!}</div></div>
                @endif
                @break
        @endswitch
    @endforeach

    {{-- ===================== TALÓN PARA EL CLIENTE ===================== --}}
    @if ($ver['talon'])
        <div class="talon-bloque">
        <div class="tijera"><span>✂</span></div>
        <div class="talon">
            <table>
                <tr>
                    <td style="vertical-align: middle;">
                        @if ($logo)<img src="{{ $logo }}" style="max-height: {{ round(26 * $s['logo']) }}px; max-width: {{ round(90 * $s['logo']) }}px; vertical-align: middle;"> @endif
                        <span style="font-size: {{ $f($chica ? 11 : 14) }}; font-weight: bold; color: {{ $col }};">{{ mb_strtoupper($c->taller->nombre) }}</span>
                        <div class="chico" style="letter-spacing: 2px; text-transform: uppercase;">{{ $doc['titulo'] }} · talón del cliente</div>
                    </td>
                    <td style="width: 90px; text-align: right; vertical-align: middle;">
                        <div class="etq">{{ $e['folio'] }}</div>
                        <div style="font-size: {{ $f($chica ? 15 : 19) }}; font-weight: bold; color: {{ $col }};">{{ $folio }}</div>
                    </td>
                </tr>
            </table>
            <table class="rejilla" style="margin-top: 2px;">
                <tr>
                    <td class="campo" style="width: 38%;"><div class="etq">{{ $e['cliente'] }}</div><div class="valor">{{ $c->cliente }}</div></td>
                    <td class="hueco"></td>
                    <td class="campo" style="width: 31%;"><div class="etq">{{ $e['serie'] }}</div><div class="valor">{{ $c->serie }}</div></td>
                    <td class="hueco"></td>
                    <td class="campo"><div class="etq">{{ $e['fecha'] }}</div><div class="valor">{{ $c->created_at->format('d/m/Y') }}</div></td>
                </tr>
                <tr>
                    <td class="campo"><div class="etq">{{ $e['monto'] }}</div><div class="valor">{{ $ver['precios'] && (float) $c->monto > 0 ? dinero($c->monto) : '' }}@if ($ver['precios'] && (float) $c->anticipo > 0) <span class="chico">· resta {{ dinero($c->resta) }}</span>@endif</div></td>
                    <td class="hueco"></td>
                    <td class="campo"><div class="etq">{{ $e['fecha_entrega'] }}</div><div class="valor">{{ $fechaEntrega }}</div></td>
                    <td class="hueco"></td>
                    <td class="campo"><div class="etq">{{ $e['garantia'] }}</div><div class="valor">{{ $c->garantia }}</div></td>
                </tr>
            </table>
            <table style="margin-top: 4px;">
                <tr>
                    <td style="width: 48%;"><div class="firma" style="margin-top: 20px;"><span class="etq">{{ $e['entregado'] }}</span></div></td>
                    <td style="width: 4%;"></td>
                    <td><div class="firma" style="margin-top: 20px;"><span class="etq">Firma</span></div></td>
                </tr>
            </table>
        </div>
        </div>
    @endif

    @if (($ver['direccion'] && ($c->sucursal?->direccion || $c->sucursal?->telefono || $c->taller->whatsapp)) || $pie !== '')
        <div class="contacto">
            @if ($ver['direccion'])
                @if ($c->sucursal?->direccion)<div>Dirección: {{ $c->sucursal->direccion }}</div>@endif
                @if ($c->sucursal?->telefono || $c->taller->whatsapp)<div>WhatsApp: {{ $c->sucursal?->telefono ?: $c->taller->whatsapp }}</div>@endif
            @endif
            @if ($pie !== '')<div>{!! nl2br(e($pie)) !!}</div>@endif
        </div>
    @endif
</body>
</html>
