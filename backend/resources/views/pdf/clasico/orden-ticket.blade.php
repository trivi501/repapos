@php($ver = $doc['mostrar'])
@php($angosto = $doc['papel'] === 'ticket58')
@php($f = fn ($px) => round($px * $s['k'], 2).'px')
@php($m = fn ($mm) => round($mm * $s['margen'], 1).'mm')
@php($alinear = ['izquierda' => 'left', 'centro' => 'center', 'derecha' => 'right'][$doc['logo_pos']])
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Orden {{ $orden->folio }}</title>
    <style>
        /* nota de la orden en rollo de ticket (80 o 58 mm) */
        @page { margin: {{ $angosto ? $m(2.5) : $m(4) }}; }
        body { font-family: {!! $s['letra'] !!}; font-size: {{ $f($angosto ? 7.5 : 9) }}; color: #000; }
        .centro { text-align: center; }
        .linea { border-top: 1px dashed #000; margin: 5px 0; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: top; padding: 1px 0; }
        .der { text-align: right; white-space: nowrap; }
        .grande { font-size: {{ $f($angosto ? 10 : 12) }}; font-weight: bold; }
        .folio { font-size: {{ $f($angosto ? 13 : 16) }}; font-weight: bold; color: {{ $doc['color'] }}; }
        .etq { font-weight: bold; }
        .chico { font-size: {{ $f($angosto ? 6 : 7) }}; }
        .firma { border-top: 1px solid #000; text-align: center; margin-top: 26px; padding-top: 2px; font-size: {{ $f(7) }}; }
    </style>
</head>
<body>
    @if ($logo)<div style="text-align: {{ $alinear }};"><img src="{{ $logo }}" style="max-height: {{ round(50 * $s['logo']) }}px; max-width: {{ round(($angosto ? 110 : 150) * min(1, $s['logo'])) }}px;"></div>@endif
    <div class="centro">
        <div class="grande">{{ $orden->taller->nombre }}</div>
        @if ($doc['encabezado'] !== '')<div>{!! nl2br(e($doc['encabezado'])) !!}</div>@endif
        @if ($ver['direccion'])
            @if ($orden->sucursal?->nombre)<div>Sucursal {{ $orden->sucursal->nombre }}</div>@endif
            @if ($orden->sucursal->direccion)<div>{{ $orden->sucursal->direccion }}</div>@endif
            @if ($orden->sucursal->telefono || $orden->taller->whatsapp)<div>Tel. {{ $orden->sucursal->telefono ?: $orden->taller->whatsapp }}</div>@endif
        @endif
        <div class="linea"></div>
        <div class="etq">{{ mb_strtoupper($doc['titulo']) }}</div>
        <div class="folio">N° {{ str_pad($orden->folio, 4, '0', STR_PAD_LEFT) }}</div>
        <div>{{ $orden->created_at->format('d/m/Y H:i') }}</div>
        @if ($orden->fecha_entrega_estimada)<div>{{ $e['promesa'] }}: {{ $orden->fecha_entrega_estimada->format('d/m/Y') }}</div>@endif
    </div>

    @foreach ($doc['bloques'] as $bloque)
        @switch($bloque)
            @case('cliente')
                <div class="linea"></div>
                <div><span class="etq">{{ $e['nombre'] }}:</span> {{ $orden->cliente->nombre_completo }}</div>
                <div><span class="etq">{{ $e['telefono'] }}:</span> {{ $orden->cliente->telefono }}</div>
                @if ($aviso !== '')<div class="chico">{{ $aviso }}</div>@endif
                @break

            @case('falla')
                <div class="linea"></div>
                @foreach ($grupo as $g)
                    <div><span class="etq">{{ $grupo->count() > 1 ? 'N° '.str_pad($g->folio, 4, '0', STR_PAD_LEFT).' ' : '' }}{{ $e['equipo'] }}:</span> {{ $g->equipo?->nombre }} {{ $g->equipo?->color }}</div>
                    @if ($g->equipo?->imei)<div class="chico">IMEI {{ $g->equipo->imei }}</div>@endif
                    <div><span class="etq">{{ $e['falla'] }}:</span> {{ $g->falla_reportada }}</div>
                    @if ($grupo->count() > 1 && $ver['precios'])<div class="der">{{ dinero($g->total) }}</div>@endif
                @endforeach
                @if ($ver['observaciones'] && $orden->observaciones)<div><span class="etq">{{ $e['observacion'] }}:</span> {{ $orden->observaciones }}</div>@endif
                @if ($ver['extras'])
                    @foreach ($extras as [$etiqueta, $valor])
                        <div><span class="etq">{{ $etiqueta }}:</span> {{ $valor }}</div>
                    @endforeach
                @endif
                @if ($ver['password'])<div class="chico">Password: {{ $orden->bloqueo_valor || $orden->bloqueo_pin ? 'registrado (no se imprime)' : 'no proporcionado' }}</div>@endif
                @break

            @case('revision')
                @if ($ver['revision'])
                    @php($marcados = collect($revision)->filter(fn ($t, $c) => isset($orden->revision[$c]))->map(fn ($t, $c) => $t.' '.($orden->revision[$c] === 'si' ? 'Sí' : 'No')))
                    @if ($marcados->isNotEmpty())<div class="chico" style="margin-top: 3px;"><span class="etq">Revisión:</span> {{ $marcados->implode(' · ') }}</div>@endif
                @endif
                @break

            @case('condiciones')
                @if ($ver['precios'])
                    @php($pagado = $grupo->sum(fn ($g) => (float) $g->pagado))
                    <div class="linea"></div>
                    <table>
                        <tr class="grande"><td>{{ mb_strtoupper($e['total']) }}</td><td class="der">{{ dinero($grupo->sum('total')) }}</td></tr>
                        @if ($pagado > 0)<tr><td>{{ $e['pagado'] }}</td><td class="der">{{ dinero($pagado) }}</td></tr>@endif
                        <tr><td class="etq">{{ mb_strtoupper($e['resta']) }}</td><td class="der etq">{{ dinero(max(0, $grupo->sum('saldo'))) }}</td></tr>
                    </table>
                @endif
                @if ($ver['clausulas'])
                    <div class="linea"></div>
                    <div class="chico">
                        <div class="etq">{{ mb_strtoupper($e['clausulas']) }}</div>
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
                    <div class="centro" style="margin-top: 6px;">
                        <img src="{{ $qr }}" style="width: {{ $angosto ? '70px' : '85px' }}; height: {{ $angosto ? '70px' : '85px' }};"><br>
                        <span class="chico">{{ $e['qr'] }}</span>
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

    @if ($doc['pie'] !== '')
        <div class="linea"></div>
        <div class="centro">{!! nl2br(e($doc['pie'])) !!}</div>
    @endif
</body>
</html>
