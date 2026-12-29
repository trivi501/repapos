@php($ver = $doc['mostrar'])
@php($angosto = $doc['papel'] === 'ticket58')
@php($c = $doc['color'])
@php($f = fn ($px) => round($px * $s['k'], 2).'px')
@php($m = fn ($mm) => round($mm * $s['margen'], 1).'mm')
@php($alinear = ['izquierda' => 'left', 'centro' => 'center', 'derecha' => 'right'][$doc['logo_pos']])
@php($tipoEquipo = \App\Support\Personalizacion::TIPOS_EQUIPO[$orden->equipo?->tipo ?? ''] ?? null)
@php($niveles = ['bueno' => 'Bueno', 'regular' => 'Regular', 'danado' => 'Dañado', 'roto' => 'Roto', 'falta' => 'Falta'])
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Orden {{ $orden->folio }}</title>
    <style>
        /* Diseño moderno en rollo de ticket (80 o 58 mm): títulos en franja, cajas redondeadas y totales resaltados. */
        @page { margin: {{ $angosto ? $m(2.5) : $m(4) }}; }
        body { font-family: {!! $s['letra'] !!}; font-size: {{ $f($angosto ? 7.5 : 9) }}; color: #000; }
        .centro { text-align: center; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: top; padding: 1px 0; }
        .der { text-align: right; white-space: nowrap; }
        .taller { font-size: {{ $f($angosto ? 11 : 13.5) }}; font-weight: bold; }
        .franja { background: {{ $c }}; color: #fff; border-radius: 5px; text-align: center; padding: 4px 3px; margin: 5px 0 4px; }
        .franja .titulo { font-size: {{ $f($angosto ? 6.5 : 7.5) }}; letter-spacing: 1.5px; text-transform: uppercase; }
        .franja .folio { font-size: {{ $f($angosto ? 14 : 18) }}; font-weight: bold; line-height: 1.1; }
        .seccion { font-size: {{ $f($angosto ? 6.5 : 7.5) }}; font-weight: bold; letter-spacing: 1px; text-transform: uppercase; color: {{ $c }}; border-bottom: 1.5px solid {{ $c }}; margin: 6px 0 3px; padding-bottom: 1px; }
        .caja { border: 1px solid #000; border-radius: 5px; padding: 3px 5px; margin-top: 3px; }
        .etq { font-weight: bold; }
        .chico { font-size: {{ $f($angosto ? 6.2 : 7.2) }}; }
        .total td { font-size: {{ $f($angosto ? 10 : 12) }}; font-weight: bold; }
        .resta { background: {{ $c }}; color: #fff; border-radius: 5px; }
        .resta td { padding: 3px 5px; font-weight: bold; font-size: {{ $f($angosto ? 10 : 12) }}; }
        .firma { border-top: 1px solid #000; text-align: center; margin-top: 26px; padding-top: 2px; font-size: {{ $f(7) }}; }
        .pie { border-top: 1.5px solid {{ $c }}; margin-top: 7px; padding-top: 4px; text-align: center; }
        @include('pdf.partes.variante', ['pieza' => 'ticket'])
    </style>
</head>
<body>
    {{-- logo a un lado del nombre (izquierda o derecha) o arriba al centro --}}
    @php($logoLado = $logo && $doc['logo_pos'] !== 'centro')
    @php($imgLogo = $logo ? '<img src="'.$logo.'" style="max-height: '.round(45 * $s['logo']).'px; max-width: '.min($angosto ? 85 : 115, round(($angosto ? 55 : 75) * $s['logo'])).'px;">' : '')
    @if ($logo && ! $logoLado)<div class="centro"><img src="{{ $logo }}" style="max-height: {{ round(50 * $s['logo']) }}px; max-width: {{ round(($angosto ? 110 : 150) * min(1, $s['logo'])) }}px;"></div>@endif
    @if ($logoLado)<table><tr>@if ($doc['logo_pos'] === 'izquierda')<td style="width: 1%; padding-right: 5px; vertical-align: middle;">{!! $imgLogo !!}</td>@endif<td style="vertical-align: middle;">@endif
    <div class="centro">
        <div class="taller">{{ $orden->taller->nombre }}</div>
        @if ($doc['encabezado'] !== '')<div class="chico">{!! nl2br(e($doc['encabezado'])) !!}</div>@endif
        @if ($ver['direccion'])
            @if ($orden->sucursal?->nombre)<div class="chico">Sucursal {{ $orden->sucursal->nombre }}</div>@endif
            @if ($orden->sucursal->direccion)<div class="chico">{{ $orden->sucursal->direccion }}</div>@endif
            @if ($orden->sucursal->telefono || $orden->taller->whatsapp)<div class="chico">Tel. {{ $orden->sucursal->telefono ?: $orden->taller->whatsapp }}</div>@endif
        @endif
    </div>
    @if ($logoLado)</td>@if ($doc['logo_pos'] === 'derecha')<td style="width: 1%; padding-left: 5px; vertical-align: middle;">{!! $imgLogo !!}</td>@endif</tr></table>@endif
    <div class="franja">
        <div class="titulo">{{ $doc['titulo'] }}</div>
        <div class="folio">N° {{ str_pad($orden->folio, 4, '0', STR_PAD_LEFT) }}</div>
    </div>
    <table class="chico">
        <tr><td>{{ $e['recepcion'] }}</td><td class="der">{{ $orden->created_at->format('d/m/Y H:i') }}</td></tr>
        @if ($orden->fecha_entrega_estimada)<tr><td>{{ $e['promesa'] }}</td><td class="der"><b>{{ $orden->fecha_entrega_estimada->format('d/m/Y') }}</b></td></tr>@endif
    </table>

    @foreach ($doc['bloques'] as $bloque)
        @switch($bloque)
            @case('cliente')
                <div class="seccion">{{ $e['nombre'] }}</div>
                <div class="etq">{{ $orden->cliente->nombre_completo }}</div>
                <div>{{ $e['telefono'] }}: {{ $orden->cliente->telefono }}</div>
                @if ($aviso !== '')<div class="chico">⚠ {{ $aviso }}</div>@endif
                @break

            @case('falla')
                <div class="seccion">{{ $e['equipo'] }}{{ $tipoEquipo ? ' · '.$tipoEquipo : '' }}</div>
                @foreach ($grupo as $g)
                    <div class="caja">
                        <div><span class="etq">{{ $grupo->count() > 1 ? 'N° '.str_pad($g->folio, 4, '0', STR_PAD_LEFT).' · ' : '' }}{{ $g->equipo?->nombre }}</span> {{ $g->equipo?->color }}</div>
                        @if ($g->equipo?->imei)<div class="chico">IMEI / serie {{ $g->equipo->imei }}</div>@endif
                        <div><span class="etq">{{ $e['falla'] }}:</span> {{ $g->falla_reportada }}</div>
                        @if ($grupo->count() > 1 && $ver['precios'])<div class="der">{{ dinero($g->total) }}</div>@endif
                    </div>
                @endforeach
                @if ($ver['observaciones'] && $orden->observaciones)<div style="margin-top: 3px;"><span class="etq">{{ $e['observacion'] }}:</span> {{ $orden->observaciones }}</div>@endif
                @if ($ver['extras'])
                    @foreach ($extras as [$etiqueta, $valor])
                        <div><span class="etq">{{ $etiqueta }}:</span> {{ $valor }}</div>
                    @endforeach
                @endif
                @if ($ver['password'])<div class="chico">Contraseña: {{ $orden->bloqueo_valor || $orden->bloqueo_pin ? 'registrada (no se imprime)' : 'no proporcionada' }}</div>@endif
                @break

            @case('revision')
                @if ($ver['revision'])
                    @php($marcados = collect($revision)->filter(fn ($t, $k) => isset($orden->revision[$k])))
                    @if ($marcados->isNotEmpty())
                        <div class="seccion">{{ $e['revision'] }}</div>
                        <table class="chico">
                            @foreach ($marcados->chunk(2, true) as $par)
                                <tr>
                                    @foreach ($par as $k => $t)
                                        <td style="width: 50%;">{{ $orden->revision[$k] === 'si' ? '✓' : '✗' }} {{ $t }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </table>
                    @endif
                @endif
                @break

            @case('fisico')
                @if ($ver['fisico'])
                    @php($marcadas = collect($fisico)->filter(fn ($t, $k) => isset($niveles[$orden->estado_fisico[$k] ?? ''])))
                    @if ($marcadas->isNotEmpty())
                        <div class="seccion">{{ $e['fisico'] }}</div>
                        <table class="chico">
                            @foreach ($marcadas as $k => $t)
                                <tr><td>{{ $t }}</td><td class="der"><b>{{ $niveles[$orden->estado_fisico[$k]] }}</b></td></tr>
                            @endforeach
                        </table>
                    @endif
                @endif
                @break

            @case('condiciones')
                @if ($ver['precios'])
                    @php($pagado = $grupo->sum(fn ($g) => (float) $g->pagado))
                    <div class="seccion">{{ $e['total'] }}</div>
                    <table>
                        <tr class="total"><td>{{ $e['total'] }}</td><td class="der">{{ dinero($grupo->sum('total')) }}</td></tr>
                        @if ($pagado > 0)<tr><td>{{ $e['pagado'] }}</td><td class="der">{{ dinero($pagado) }}</td></tr>@endif
                    </table>
                    <table class="resta" style="margin-top: 2px;"><tr><td>{{ mb_strtoupper($e['resta']) }}</td><td class="der">{{ dinero(max(0, $grupo->sum('saldo'))) }}</td></tr></table>
                @endif
                @if ($ver['clausulas'])
                    <div class="seccion">{{ $e['clausulas'] }}</div>
                    <div class="chico">
                        @foreach (array_filter(array_map('trim', explode("\n", $terminos))) as $t)<div>• {{ $t }}</div>@endforeach
                    </div>
                @endif
                @if ($ver['firmas'])
                    @if ($firma)
                        <div class="centro" style="margin-top: 6px;"><img src="{{ $firma }}" style="max-height: 34px; max-width: 140px;"></div>
                        <div class="firma" style="margin-top: 0;">{{ mb_strtoupper($e['firma_acepto']) }}<br>{{ $orden->firma_nombre }} · {{ $orden->firmado_at->format('d/m/Y H:i') }}</div>
                    @else
                        <div class="firma">{{ mb_strtoupper($e['firma_acepto']) }}</div>
                    @endif
                @endif
                @break

            @case('qr')
                @if ($ver['qr'])
                    <div class="caja centro" style="margin-top: 7px;">
                        <img src="{{ $qr }}" style="width: {{ $angosto ? '70px' : '85px' }}; height: {{ $angosto ? '70px' : '85px' }};"><br>
                        <span class="chico">{{ $e['qr'] }}</span>
                    </div>
                @endif
                @break

            @case('texto')
                @if ($doc['texto'] !== '')
                    <div class="caja" style="margin-top: 6px;">{!! nl2br(e($doc['texto'])) !!}</div>
                @endif
                @break
        @endswitch
    @endforeach

    @if ($doc['pie'] !== '')
        <div class="pie">{!! nl2br(e($doc['pie'])) !!}</div>
    @endif
</body>
</html>
