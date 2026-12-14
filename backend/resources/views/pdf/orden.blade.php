@php($chica = $doc['papel'] === 'media_carta')
@php($ver = $doc['mostrar'])
@php($c = $doc['color'])
{{-- tamaños escalados por el taller (letra chica/normal/grande) y márgenes --}}
@php($f = fn ($px) => round($px * $s['k'], 2).'px')
@php($m = fn ($mm) => round($mm * $s['margen'], 1).'mm')
@php($lg = fn ($px) => round($px * $s['logo']).'px')
@php($tipoEquipo = \App\Support\Personalizacion::TIPOS_EQUIPO[$orden->equipo?->tipo ?? ''] ?? null)
{{-- en media carta el QR va junto a las firmas para que todo quepa en una hoja --}}
@php($qrJunto = $chica && $ver['qr'] && $ver['clausulas'])
@php($niveles = ['bueno' => ['Bueno', '#16a34a'], 'regular' => ['Regular', '#ca8a04'], 'danado' => ['Dañado', '#ea580c'], 'roto' => ['Roto', '#dc2626'], 'falta' => ['Falta', '#6b7280']])
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Orden {{ $orden->folio }}</title>
    <style>
        /* Diseño moderno (dompdf): franja de color, tarjetas con esquinas redondeadas y fondos suaves del color del taller. */
        @page { margin: {{ $chica ? $m(7) : $m(11) }}; }
        body { font-family: {!! $s['letra'] !!}; font-size: {{ $f($chica ? 7.5 : 9.5) }}; color: #1f2937; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: top; padding: 0; }
        .franja { background: {{ $c }}; color: #fff; border-radius: 8px; }
        .franja td { padding: {{ $chica ? '7px 9px' : '11px 14px' }}; vertical-align: middle; }
        .taller { font-size: {{ $f($chica ? 14 : 19) }}; font-weight: bold; letter-spacing: 0.5px; }
        .franja .info { font-size: {{ $f($chica ? 6.5 : 8) }}; opacity: 0.92; line-height: 1.35; }
        .folio-caja { background: #fff; color: #111; border-radius: 6px; text-align: center; padding: {{ $chica ? '4px 6px' : '6px 10px' }}; }
        .folio-caja .titulo { font-size: {{ $f($chica ? 6 : 7) }}; letter-spacing: 1.5px; text-transform: uppercase; color: {{ $c }}; font-weight: bold; }
        .folio-caja .numero { font-size: {{ $f($chica ? 17 : 24) }}; font-weight: bold; color: {{ $c }}; line-height: 1.1; }
        .folio-caja .fechas { font-size: {{ $f($chica ? 6 : 7.5) }}; color: #4b5563; }
        .logo-caja { background: #fff; border-radius: 6px; padding: 4px; text-align: center; }
        .tarjeta { border: 1px solid {{ $s['medio'] }}; border-radius: 7px; margin-top: {{ $chica ? '4px' : '6px' }}; }
        .tarjeta-titulo { background: {{ $s['suave'] }}; color: {{ $c }}; font-size: {{ $f($chica ? 6.5 : 7.5) }}; font-weight: bold; letter-spacing: 1.2px; text-transform: uppercase; padding: {{ $chica ? '2px 8px' : '3px 10px' }}; border-radius: 7px 7px 0 0; border-bottom: 1px solid {{ $s['medio'] }}; }
        .tarjeta-cuerpo { padding: {{ $chica ? '4px 8px' : '5px 10px' }}; }
        .etq { font-size: {{ $f($chica ? 6 : 7) }}; color: #6b7280; text-transform: uppercase; letter-spacing: 0.8px; }
        .dato { font-size: {{ $f($chica ? 9.5 : 12) }}; font-weight: bold; color: #111827; }
        .dato-chico { font-size: {{ $f($chica ? 7 : 8.5) }}; color: #374151; }
        .insignia { display: inline-block; background: {{ $s['suave'] }}; color: {{ $c }}; border-radius: 9px; padding: 1px 7px; font-size: {{ $f($chica ? 6 : 7) }}; font-weight: bold; text-transform: uppercase; }
        .chip { border: 1px solid #e5e7eb; border-radius: 5px; padding: {{ $chica ? '1px 3px' : '2px 4px' }}; font-size: {{ $f($chica ? 6.5 : 8) }}; }
        .si { color: #15803d; font-weight: bold; }
        .no { color: #b91c1c; font-weight: bold; }
        .vacio { color: #9ca3af; }
        .pastilla { display: inline-block; border-radius: 8px; padding: 1px 7px; color: #fff; font-size: {{ $f($chica ? 6 : 7) }}; font-weight: bold; }
        .clausulas { font-size: {{ $f($chica ? 5.6 : 6.6) }}; line-height: 1.3; color: #374151; padding-left: 11px; margin: 0; }
        .clausulas li { margin-bottom: 1.5px; }
        .totales td { padding: {{ $chica ? '3px 7px' : '4px 9px' }}; }
        .resta td { background: {{ $c }}; color: #fff; font-weight: bold; font-size: {{ $f($chica ? 9 : 11.5) }}; }
        .firma { border-top: 1px solid #374151; text-align: center; font-size: {{ $f($chica ? 6 : 7) }}; color: #374151; padding-top: 2px; margin-top: {{ $chica ? '20px' : '26px' }}; letter-spacing: 0.5px; }
        .pie { margin-top: 8px; border-top: 2px solid {{ $c }}; padding-top: 5px; text-align: center; font-size: {{ $f($chica ? 6.5 : 8) }}; color: #4b5563; }
        @include('pdf.partes.variante')
    </style>
</head>
<body>
    @php($imgLogo = $logo ? '<div class="logo-caja"><img src="'.$logo.'" style="max-width: '.$lg($chica ? 44 : 62).'; max-height: '.$lg($chica ? 44 : 62).';"></div>' : '')
    @if ($logo && $doc['logo_pos'] === 'centro')
        <div style="text-align: center; margin-bottom: 5px;"><img src="{{ $logo }}" style="max-width: {{ $lg($chica ? 60 : 90) }}; max-height: {{ $lg($chica ? 44 : 62) }};"></div>
    @endif

    {{-- ===== Franja con el nombre del taller y el folio ===== --}}
    <table class="franja">
        <tr>
            @if ($logo && $doc['logo_pos'] === 'izquierda')
                <td style="width: {{ $lg($chica ? 54 : 74) }};">{!! $imgLogo !!}</td>
            @endif
            <td>
                <div class="taller">{{ $orden->taller->nombre }}</div>
                <div class="info">
                    @if ($doc['encabezado'] !== '')<div>{!! nl2br(e($doc['encabezado'])) !!}</div>@endif
                    @if ($ver['direccion'])
                        @if ($orden->sucursal->direccion)<div>{{ $orden->sucursal->direccion }}</div>@endif
                        <div>@if ($orden->sucursal->telefono || $orden->taller->whatsapp)Tel. {{ $orden->sucursal->telefono ?: $orden->taller->whatsapp }} · @endif Sucursal {{ $orden->sucursal->nombre }}</div>
                    @endif
                </div>
            </td>
            @if ($logo && $doc['logo_pos'] === 'derecha')
                <td style="width: {{ $lg($chica ? 54 : 74) }};">{!! $imgLogo !!}</td>
            @endif
            <td style="width: {{ round(($chica ? 112 : 150) * $s['k']) }}px;">
                <div class="folio-caja">
                    <div class="titulo">{{ $doc['titulo'] }}</div>
                    <div class="numero">N° {{ str_pad($orden->folio, 4, '0', STR_PAD_LEFT) }}</div>
                    <div class="fechas">{{ $e['recepcion'] }}: {{ $orden->created_at->format('d/m/Y H:i') }}</div>
                    @if ($orden->fecha_entrega_estimada)<div class="fechas">{{ $e['promesa'] }}: <b>{{ $orden->fecha_entrega_estimada->format('d/m/Y') }}</b></div>@endif
                    @if ($orden->fecha_entrega_real)<div class="fechas">Entrega: {{ $orden->fecha_entrega_real->format('d/m/Y H:i') }}</div>@endif
                </div>
            </td>
        </tr>
    </table>

    @foreach ($doc['bloques'] as $bloque)
        @switch($bloque)
            @case('cliente')
                <div class="tarjeta">
                    <div class="tarjeta-cuerpo">
                        <table>
                            <tr>
                                <td style="width: 50%; padding-right: 8px; border-right: 1px solid #e5e7eb;">
                                    <div class="etq">{{ $e['nombre'] }}</div>
                                    <div class="dato">{{ $orden->cliente->nombre_completo }}</div>
                                    <div class="etq" style="margin-top: 4px;">{{ $e['telefono'] }}</div>
                                    <div class="dato-chico">{{ $orden->cliente->telefono }}{{ $orden->cliente->telefono2 ? ' / ' . $orden->cliente->telefono2 : '' }}</div>
                                </td>
                                <td style="padding-left: 10px;">
                                    <div class="etq">{{ $e['equipo'] }} @if ($tipoEquipo)&nbsp;<span class="insignia">{{ $tipoEquipo }}</span>@endif</div>
                                    <div class="dato">{{ $orden->equipo?->nombre }}</div>
                                    <div class="dato-chico">
                                        {{ $orden->equipo?->color }}
                                        @if ($orden->equipo?->imei){{ $orden->equipo?->color ? ' · ' : '' }}IMEI / serie {{ $orden->equipo->imei }}@endif
                                        @if ($orden->equipo?->accesorios)<br>Accesorios: {{ $orden->equipo->accesorios }}@endif
                                    </div>
                                </td>
                            </tr>
                        </table>
                        @if ($aviso !== '')<div style="margin-top: 4px; font-size: {{ $f($chica ? 5.8 : 6.8) }}; color: {{ $c }};">⚠ {{ $aviso }}</div>@endif
                    </div>
                </div>
                @break

            @case('revision')
                @if ($ver['revision'] && count($revision))
                    @php($columnas = $chica ? 4 : 5)
                    <div class="tarjeta">
                        <div class="tarjeta-titulo">{{ $e['revision'] }}</div>
                        <div class="tarjeta-cuerpo">
                            <table style="border-collapse: separate; border-spacing: 2px;">
                                @foreach (array_chunk($revision, $columnas, true) as $fila)
                                    <tr>
                                        @foreach ($fila as $clave => $texto)
                                            @php($v = $orden->revision[$clave] ?? null)
                                            <td class="chip" style="width: {{ 100 / $columnas }}%;">
                                                @if ($v === 'si')<span class="si">✓ Sí</span>@elseif ($v === 'no')<span class="no">✗ No</span>@else<span class="vacio">☐ Sí ☐ No</span>@endif
                                                &nbsp;{{ $texto }}
                                            </td>
                                        @endforeach
                                        @for ($i = count($fila); $i < $columnas; $i++)<td></td>@endfor
                                    </tr>
                                @endforeach
                            </table>
                        </div>
                    </div>
                @endif
                @break

            @case('fisico')
                @if ($ver['fisico'] && count($fisico))
                    @php($cols = $chica ? 2 : 3)
                    @php($partes = array_chunk($fisico, (int) ceil(count($fisico) / $cols), true))
                    <div class="tarjeta">
                        <div class="tarjeta-titulo">{{ $e['fisico'] }}</div>
                        <div class="tarjeta-cuerpo">
                            <table>
                                <tr>
                                    @foreach ($partes as $i => $grupoPartes)
                                        <td style="width: {{ 100 / $cols }}%; padding: 0 {{ $i === count($partes) - 1 ? '0' : '8px' }} 0 {{ $i === 0 ? '0' : '8px' }};">
                                            <table>
                                                @foreach ($grupoPartes as $clave => $texto)
                                                    @php($nivel = $niveles[$orden->estado_fisico[$clave] ?? ''] ?? null)
                                                    <tr>
                                                        <td style="padding: 1px 0; border-bottom: 1px dotted #e5e7eb;">{{ $texto }}</td>
                                                        <td style="padding: 1px 0; text-align: right; border-bottom: 1px dotted #e5e7eb;">
                                                            @if ($nivel)<span class="pastilla" style="background: {{ $nivel[1] }};">{{ $nivel[0] }}</span>@else<span class="vacio">—</span>@endif
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </table>
                                        </td>
                                    @endforeach
                                </tr>
                            </table>
                        </div>
                    </div>
                @endif
                @break

            @case('falla')
                <div class="tarjeta">
                    <div class="tarjeta-titulo">{{ $e['falla'] }}</div>
                    <div class="tarjeta-cuerpo">
                        <div class="dato" style="font-weight: normal;">{{ $orden->falla_reportada }}</div>
                        @if ($ver['observaciones'] && $orden->observaciones)
                            <div class="etq" style="margin-top: 5px;">{{ $e['observacion'] }}</div>
                            <div>{{ $orden->observaciones }}</div>
                        @endif
                        @if ($ver['extras'] && count($extras))
                            <table style="margin-top: 5px;">
                                @foreach (array_chunk($extras, 2) as $par)
                                    <tr>
                                        @foreach ($par as [$etiqueta, $valor])
                                            <td style="width: 50%; padding: 1.5px 0;"><span class="etq">{{ $etiqueta }}:</span> <b>{{ $valor }}</b></td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </table>
                        @endif
                        @if ($grupo->count() > 1)
                            <div class="etq" style="margin-top: 6px;">Equipos en esta orden ({{ $grupo->count() }})</div>
                            <table>
                                @foreach ($grupo as $g)
                                    <tr>
                                        <td style="width: 52px; padding: 2px 0; border-bottom: 1px dotted #e5e7eb;"><b style="color: {{ $c }};">N° {{ str_pad($g->folio, 4, '0', STR_PAD_LEFT) }}</b></td>
                                        <td style="padding: 2px 0; border-bottom: 1px dotted #e5e7eb;">{{ $g->equipo?->nombre }} {{ $g->equipo?->color }}@if ($g->equipo?->imei) · {{ $g->equipo->imei }}@endif — {{ $g->falla_reportada }}</td>
                                        @if ($ver['precios'])<td style="width: 70px; text-align: right; padding: 2px 0; border-bottom: 1px dotted #e5e7eb;">{{ dinero($g->total) }}</td>@endif
                                    </tr>
                                @endforeach
                            </table>
                        @endif
                        <div style="margin-top: 5px; font-size: {{ $f($chica ? 6.5 : 7.5) }}; color: #4b5563;">
                            @if ($ver['password'])Contraseña: {{ $orden->bloqueo_valor || $orden->bloqueo_pin ? 'registrada en el sistema (no se imprime)' : 'no proporcionada' }} &nbsp;·&nbsp; @endif
                            {{ $e['estatus'] }}: <span class="insignia">{{ $orden->estado_texto }}</span>
                        </div>
                    </div>
                </div>
                @break

            @case('condiciones')
                @if ($ver['clausulas'] || $ver['precios'] || $ver['firmas'])
                    <table style="margin-top: {{ $chica ? '5px' : '8px' }};">
                        <tr>
                            @if ($ver['clausulas'])
                                <td style="padding-right: 8px;">
                                    <div class="tarjeta" style="margin-top: 0;">
                                        <div class="tarjeta-titulo">{{ $e['clausulas'] }} <span style="font-weight: normal; letter-spacing: 0;">· {{ $e['clausulas_nota'] }}</span></div>
                                        <div class="tarjeta-cuerpo">
                                            <ul class="clausulas">
                                                @foreach (array_filter(array_map('trim', explode("\n", $terminos))) as $t)<li>{{ $t }}</li>@endforeach
                                            </ul>
                                        </div>
                                    </div>
                                </td>
                            @endif
                            <td style="{{ $ver['clausulas'] ? 'width: ' . round(($chica ? 128 : 175) * $s['k']) . 'px;' : '' }}">
                                @if ($ver['precios'])
                                    @php($pagado = $grupo->sum(fn ($g) => (float) $g->pagado))
                                    <div class="tarjeta" style="margin-top: 0;">
                                        <table class="totales">
                                            <tr><td>{{ $e['total'] }}{{ $grupo->count() > 1 ? ' (' . $grupo->count() . ')' : '' }}</td><td style="text-align: right; font-weight: bold;">{{ dinero($grupo->sum('total')) }}</td></tr>
                                            @if ($pagado > 0)<tr><td style="border-top: 1px solid #f3f4f6;">{{ $e['pagado'] }}</td><td style="text-align: right; border-top: 1px solid #f3f4f6;">{{ dinero($pagado) }}</td></tr>@endif
                                            <tr class="resta"><td>{{ $e['resta'] }}</td><td style="text-align: right;">{{ dinero(max(0, $grupo->sum('saldo'))) }}</td></tr>
                                        </table>
                                    </div>
                                @endif
                                @if ($ver['firmas'])
                                    @if ($firma)
                                        <div style="text-align: center; margin-top: 4px;"><img src="{{ $firma }}" style="max-height: 38px; max-width: 160px;"></div>
                                        <div class="firma" style="margin-top: 0;">{{ mb_strtoupper($e['firma_acepto']) }}<br><span style="font-size: {{ $f(6) }};">{{ $orden->firma_nombre }} · {{ $orden->firmado_at->format('d/m/Y H:i') }}</span></div>
                                    @else
                                        <div class="firma">{{ mb_strtoupper($e['firma_acepto']) }}</div>
                                    @endif
                                    <div class="firma">{{ mb_strtoupper($e['firma_entrega']) }}</div>
                                @endif
                                @if ($qrJunto)
                                    <div style="text-align: center; margin-top: 8px;"><img src="{{ $qr }}" style="width: 58px; height: 58px;"><div style="font-size: {{ $f(5.8) }}; color: {{ $c }};">{{ $e['qr'] }}</div></div>
                                @endif
                            </td>
                        </tr>
                    </table>
                @endif
                @break

            @case('qr')
                @if ($ver['qr'] && ! $qrJunto)
                    <div class="tarjeta" style="background: {{ $s['suave'] }};">
                        <table>
                            <tr>
                                <td style="width: {{ $chica ? '60px' : '74px' }}; padding: 4px;"><img src="{{ $qr }}" style="width: {{ $chica ? '52px' : '64px' }}; height: {{ $chica ? '52px' : '64px' }}; background: #fff;"></td>
                                <td style="vertical-align: middle; padding: 5px 8px 5px 2px;">
                                    <div style="font-weight: bold; color: {{ $c }}; font-size: {{ $f($chica ? 9 : 11) }};">{{ $e['qr'] }}</div>
                                    <div style="font-size: {{ $f($chica ? 6.5 : 7.5) }}; color: #4b5563;">{{ $enlace }}</div>
                                </td>
                            </tr>
                        </table>
                    </div>
                @endif
                @break

            @case('texto')
                @if ($doc['texto'] !== '')
                    <div class="tarjeta" style="border-left: 4px solid {{ $c }};"><div class="tarjeta-cuerpo">{!! nl2br(e($doc['texto'])) !!}</div></div>
                @endif
                @break
        @endswitch
    @endforeach

    @if ($doc['pie'] !== '')
        <div class="pie">{!! nl2br(e($doc['pie'])) !!}</div>
    @endif
</body>
</html>
