@php($chica = $doc['papel'] === 'media_carta')
@php($ver = $doc['mostrar'])
{{-- tamaños escalados por el taller (letra chica/normal/grande) y márgenes --}}
@php($f = fn ($px) => round($px * $s['k'], 2).'px')
@php($m = fn ($mm) => round($mm * $s['margen'], 1).'mm')
@php($lg = fn ($px) => round($px * $s['logo']).'px')
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Orden {{ $orden->folio }}</title>
    <style>
        /* dompdf: estilos sencillos, sin Tailwind. Color, títulos, letra, orden de las partes y lo que se muestra los elige cada taller. */
        @page { margin: {{ $chica ? $m(7) : $m(12) }}; }
        body { font-family: {!! $s['letra'] !!}; font-size: {{ $f($chica ? 7.5 : 10) }}; color: #111; }
        table { width: 100%; border-collapse: collapse; }
        td { border: 1px solid #111; padding: {{ $chica ? '2px 4px' : '4px 5px' }}; vertical-align: top; }
        .sin-borde td, td.sin-borde { border: 0; }
        .etq { font-size: {{ $f($chica ? 6 : 7) }}; font-weight: bold; text-transform: uppercase; color: #333; }
        .grande { font-size: {{ $f($chica ? 10 : 13) }}; }
        .folio { font-size: {{ $f($chica ? 16 : 22) }}; font-weight: bold; color: {{ $doc['color'] }}; }
        .titulo { color: {{ $doc['color'] }}; }
        .rev td { text-align: center; width: 20%; }
        .clausulas { font-size: {{ $f($chica ? 5.5 : 6.5) }}; line-height: 1.25; }
        .clausulas li { margin-bottom: 1px; }
        .firma { border-top: 1px solid #111; text-align: center; font-size: {{ $f(7) }}; padding-top: 2px; margin-top: {{ $chica ? '20px' : '28px' }}; }
        .mt { margin-top: {{ $chica ? '4px' : '6px' }}; }
        .pie { margin-top: 6px; text-align: center; font-size: {{ $f($chica ? 7 : 8.5) }}; color: #333; }
        .texto-libre { font-size: {{ $f($chica ? 7.5 : 9.5) }}; }
    </style>
</head>
<body>
    @php($imgLogo = $logo ? '<img src="'.$logo.'" style="max-width: '.$lg($chica ? 46 : 64).'; max-height: '.$lg($chica ? 46 : 64).';">' : '')
    @if ($logo && $doc['logo_pos'] === 'centro')
        <div style="text-align: center; margin-bottom: 4px;">{!! $imgLogo !!}</div>
    @endif
    <table>
        <tr>
            @if ($logo && $doc['logo_pos'] === 'izquierda')
                <td style="width: {{ $lg($chica ? 50 : 70) }}; text-align: center; vertical-align: middle; border-right: 0;">{!! $imgLogo !!}</td>
            @endif
            <td style="{{ $logo && $doc['logo_pos'] === 'izquierda' ? 'border-left: 0;' : '' }}{{ $logo && $doc['logo_pos'] === 'derecha' ? 'border-right: 0;' : '' }}">
                <div class="titulo" style="font-size: {{ $f($chica ? 13 : 17) }}; font-weight: bold;">{{ $orden->taller->nombre }}</div>
                @if ($doc['encabezado'] !== '')<div>{!! nl2br(e($doc['encabezado'])) !!}</div>@endif
                @if ($ver['direccion'])
                    @if ($orden->sucursal->direccion)<div>{{ $orden->sucursal->direccion }}</div>@endif
                    @if ($orden->sucursal->telefono || $orden->taller->whatsapp)<div>Tel. {{ $orden->sucursal->telefono ?: $orden->taller->whatsapp }}</div>@endif
                    <div style="color: #555;">Sucursal {{ $orden->sucursal->nombre }}</div>
                @endif
            </td>
            @if ($logo && $doc['logo_pos'] === 'derecha')
                <td style="width: {{ $lg($chica ? 50 : 70) }}; text-align: center; vertical-align: middle; border-left: 0;">{!! $imgLogo !!}</td>
            @endif
            <td style="width: {{ round(($chica ? 110 : 150) * $s['k']) }}px; text-align: right;">
                <div class="etq">{{ $doc['titulo'] }}</div>
                <div class="folio">N° {{ str_pad($orden->folio, 4, '0', STR_PAD_LEFT) }}</div>
                <div>{{ $e['recepcion'] }}: {{ $orden->created_at->format('d/m/Y H:i') }}</div>
                @if ($orden->fecha_entrega_estimada)<div>{{ $e['promesa'] }}: {{ $orden->fecha_entrega_estimada->format('d/m/Y') }}</div>@endif
                @if ($orden->fecha_entrega_real)<div>Entrega: {{ $orden->fecha_entrega_real->format('d/m/Y H:i') }}</div>@endif
            </td>
        </tr>
    </table>

    @foreach ($doc['bloques'] as $bloque)
        @switch($bloque)
            @case('cliente')
                <table class="mt">
                    <tr><td colspan="2"><span class="etq">{{ $e['nombre'] }}</span> @if ($aviso !== '')<span style="font-size: {{ $f(7) }};">({{ $aviso }})</span>@endif<div class="grande">{{ $orden->cliente->nombre_completo }}</div></td></tr>
                    <tr>
                        <td style="width: 50%;"><span class="etq">{{ $e['telefono'] }}</span><div class="grande">{{ $orden->cliente->telefono }}{{ $orden->cliente->telefono2 ? ' / ' . $orden->cliente->telefono2 : '' }}</div></td>
                        <td><span class="etq">{{ $e['equipo'] }}</span><div class="grande">{{ $orden->equipo?->nombre }} {{ $orden->equipo?->color }}</div>@if ($orden->equipo?->imei)<div style="font-size: {{ $f(8) }};">IMEI {{ $orden->equipo?->imei }}</div>@endif</td>
                    </tr>
                </table>
                @break

            @case('revision')
                @if ($ver['revision'] && count($revision))
                    <table class="mt rev">
                        @foreach (array_chunk($revision, 5, true) as $fila)
                            <tr>
                                @foreach ($fila as $clave => $texto)
                                    @php($v = $orden->revision[$clave] ?? null)
                                    <td><div class="etq">{{ $texto }}</div>SÍ [{{ $v === 'si' ? 'X' : ' ' }}] &nbsp; NO [{{ $v === 'no' ? 'X' : ' ' }}]</td>
                                @endforeach
                                @for ($i = count($fila); $i < 5; $i++)<td class="sin-borde"></td>@endfor
                            </tr>
                        @endforeach
                    </table>
                @endif
                @break

            @case('falla')
                <table class="mt">
                    <tr><td><span class="etq">{{ $e['falla'] }}</span><div class="grande">{{ $orden->falla_reportada }}</div></td></tr>
                    @if ($ver['observaciones'])
                        <tr><td><span class="etq">{{ $e['observacion'] }}</span><div>{{ $orden->observaciones ?: ' ' }}</div></td></tr>
                    @endif
                    @if ($ver['extras'] && count($extras))
                        <tr><td>
                            <table class="sin-borde">
                                @foreach (array_chunk($extras, 2) as $par)
                                    <tr>
                                        @foreach ($par as [$etiqueta, $valor])
                                            <td style="width: 50%; padding: 1px 0;"><span class="etq">{{ $etiqueta }}:</span> {{ $valor }}</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </table>
                        </td></tr>
                    @endif
                    @if ($grupo->count() > 1)
                        <tr><td>
                            <span class="etq">Equipos en esta orden ({{ $grupo->count() }})</span>
                            <table class="sin-borde">
                                @foreach ($grupo as $g)
                                    <tr>
                                        <td style="width: 55px;"><b>N° {{ str_pad($g->folio, 4, '0', STR_PAD_LEFT) }}</b></td>
                                        <td>{{ $g->equipo?->nombre }} {{ $g->equipo?->color }}@if ($g->equipo?->imei) · IMEI {{ $g->equipo->imei }}@endif — {{ $g->falla_reportada }}</td>
                                        @if ($ver['precios'])<td style="width: 70px; text-align: right;">{{ dinero($g->total) }}</td>@endif
                                    </tr>
                                @endforeach
                            </table>
                        </td></tr>
                    @endif
                    <tr><td style="font-size: {{ $f(8) }};">@if ($ver['password'])Password: {{ $orden->bloqueo_valor || $orden->bloqueo_pin ? 'registrado en el sistema (por seguridad no se imprime)' : 'no proporcionado' }} · @endif {{ $e['estatus'] }}: <b>{{ $orden->estado_texto }}</b></td></tr>
                </table>
                @break

            @case('condiciones')
                @if ($ver['clausulas'] || $ver['precios'] || $ver['firmas'])
                    <table class="mt sin-borde">
                        <tr>
                            @if ($ver['clausulas'])
                                <td style="border: 1px solid #111; padding: 5px;">
                                    <div class="titulo" style="font-weight: bold;">{{ mb_strtoupper($e['clausulas']) }} <span style="font-size: {{ $f(7) }};">{{ mb_strtoupper($e['clausulas_nota']) }}</span></div>
                                    <ul class="clausulas" style="padding-left: 12px; margin: 3px 0 0;">
                                        @foreach (array_filter(array_map('trim', explode("\n", $terminos))) as $t)<li>{{ $t }}</li>@endforeach
                                    </ul>
                                </td>
                            @endif
                            <td style="{{ $ver['clausulas'] ? 'width: ' . ($chica ? '130px' : '170px') . '; padding-left: 8px;' : '' }}">
                                @if ($ver['precios'])
                                    <table>
                                        @php($pagado = $grupo->sum(fn ($g) => (float) $g->pagado))
                                        <tr><td><b>{{ mb_strtoupper($e['total']) }}{{ $grupo->count() > 1 ? ' (' . $grupo->count() . ' equipos)' : '' }}</b></td><td style="text-align: right;">{{ dinero($grupo->sum('total')) }}</td></tr>
                                        @if ($pagado > 0)<tr><td><b>{{ mb_strtoupper($e['pagado']) }}</b></td><td style="text-align: right;">{{ dinero($pagado) }}</td></tr>@endif
                                        <tr><td><b>{{ mb_strtoupper($e['resta']) }}</b></td><td style="text-align: right; font-weight: bold;">{{ dinero(max(0, $grupo->sum('saldo'))) }}</td></tr>
                                    </table>
                                @endif
                                @if ($ver['firmas'])
                                    @if ($firma)
                                        <div style="text-align: center; margin-top: 4px;"><img src="{{ $firma }}" style="max-height: 38px; max-width: 160px;"></div>
                                        <div class="firma" style="margin-top: 0;">{{ mb_strtoupper($e['firma_acepto']) }}<br><span style="font-size: {{ $f(6) }};">{{ $orden->firma_nombre }} · firmado {{ $orden->firmado_at->format('d/m/Y H:i') }}</span></div>
                                    @else
                                        <div class="firma">{{ mb_strtoupper($e['firma_acepto']) }}</div>
                                    @endif
                                    <div class="firma">{{ mb_strtoupper($e['firma_entrega']) }}</div>
                                @endif
                            </td>
                        </tr>
                    </table>
                @endif
                @break

            @case('qr')
                @if ($ver['qr'])
                    <table class="mt sin-borde">
                        <tr>
                            <td style="width: {{ $chica ? '70px' : '90px' }};"><img src="{{ $qr }}" style="width: {{ $chica ? '64px' : '85px' }}; height: {{ $chica ? '64px' : '85px' }};"></td>
                            <td style="vertical-align: middle;">
                                <div style="font-weight: bold; font-size: {{ $f($chica ? 9 : 11) }};">{{ $e['qr'] }}</div>
                                <div style="font-size: {{ $f(8) }}; color: #555;">{{ $enlace }}</div>
                            </td>
                        </tr>
                    </table>
                @endif
                @break

            @case('texto')
                @if ($doc['texto'] !== '')
                    <div class="mt texto-libre">{!! nl2br(e($doc['texto'])) !!}</div>
                @endif
                @break
        @endswitch
    @endforeach

    @if ($doc['pie'] !== '')
        <div class="pie">{!! nl2br(e($doc['pie'])) !!}</div>
    @endif
</body>
</html>
