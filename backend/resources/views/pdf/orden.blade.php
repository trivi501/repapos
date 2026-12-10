@php($chica = $doc['papel'] === 'media_carta')
@php($ver = $doc['mostrar'])
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Orden {{ $orden->folio }}</title>
    <style>
        /* dompdf: estilos sencillos, sin Tailwind. El color, el título y lo que se muestra los elige cada taller. */
        @page { margin: {{ $chica ? '7mm' : '12mm' }}; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: {{ $chica ? '7.5px' : '10px' }}; color: #111; }
        table { width: 100%; border-collapse: collapse; }
        td { border: 1px solid #111; padding: {{ $chica ? '2px 4px' : '4px 5px' }}; vertical-align: top; }
        .sin-borde td, td.sin-borde { border: 0; }
        .etq { font-size: {{ $chica ? '6px' : '7px' }}; font-weight: bold; text-transform: uppercase; color: #333; }
        .grande { font-size: {{ $chica ? '10px' : '13px' }}; }
        .folio { font-size: {{ $chica ? '16px' : '22px' }}; font-weight: bold; color: {{ $doc['color'] }}; }
        .titulo { color: {{ $doc['color'] }}; }
        .rev td { text-align: center; width: 20%; }
        .clausulas { font-size: {{ $chica ? '5.5px' : '6.5px' }}; line-height: 1.25; }
        .clausulas li { margin-bottom: 1px; }
        .firma { border-top: 1px solid #111; text-align: center; font-size: 7px; padding-top: 2px; margin-top: {{ $chica ? '20px' : '28px' }}; }
        .mt { margin-top: {{ $chica ? '4px' : '6px' }}; }
        .pie { margin-top: 6px; text-align: center; font-size: {{ $chica ? '7px' : '8.5px' }}; color: #333; }
    </style>
</head>
<body>
    <table>
        <tr>
            @if ($logo)
                <td style="width: {{ $chica ? '50px' : '70px' }}; text-align: center; vertical-align: middle; border-right: 0;"><img src="{{ $logo }}" style="max-width: {{ $chica ? '46px' : '64px' }}; max-height: {{ $chica ? '46px' : '64px' }};"></td>
            @endif
            <td style="{{ $logo ? 'border-left: 0;' : '' }}">
                <div class="titulo" style="font-size: {{ $chica ? '13px' : '17px' }}; font-weight: bold;">{{ $orden->taller->nombre }}</div>
                @if ($doc['encabezado'] !== '')<div>{!! nl2br(e($doc['encabezado'])) !!}</div>@endif
                @if ($orden->sucursal->direccion)<div>{{ $orden->sucursal->direccion }}</div>@endif
                @if ($orden->sucursal->telefono || $orden->taller->whatsapp)<div>Tel. {{ $orden->sucursal->telefono ?: $orden->taller->whatsapp }}</div>@endif
                <div style="color: #555;">Sucursal {{ $orden->sucursal->nombre }}</div>
            </td>
            <td style="width: {{ $chica ? '110px' : '150px' }}; text-align: right;">
                <div class="etq">{{ $doc['titulo'] }}</div>
                <div class="folio">N° {{ str_pad($orden->folio, 4, '0', STR_PAD_LEFT) }}</div>
                <div>Recepción: {{ $orden->created_at->format('d/m/Y H:i') }}</div>
                @if ($orden->fecha_entrega_estimada)<div>Promesa: {{ $orden->fecha_entrega_estimada->format('d/m/Y') }}</div>@endif
                @if ($orden->fecha_entrega_real)<div>Entrega: {{ $orden->fecha_entrega_real->format('d/m/Y H:i') }}</div>@endif
            </td>
        </tr>
    </table>

    <table class="mt">
        <tr><td colspan="2"><span class="etq">Nombre</span> @if ($aviso !== '')<span style="font-size: 7px;">({{ $aviso }})</span>@endif<div class="grande">{{ $orden->cliente->nombre_completo }}</div></td></tr>
        <tr>
            <td style="width: 50%;"><span class="etq">Teléfono</span><div class="grande">{{ $orden->cliente->telefono }}{{ $orden->cliente->telefono2 ? ' / ' . $orden->cliente->telefono2 : '' }}</div></td>
            <td><span class="etq">Equipo</span><div class="grande">{{ $orden->equipo?->nombre }} {{ $orden->equipo?->color }}</div>@if ($orden->equipo?->imei)<div style="font-size: 8px;">IMEI {{ $orden->equipo?->imei }}</div>@endif</td>
        </tr>
    </table>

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

    <table class="mt">
        <tr><td><span class="etq">Falla</span><div class="grande">{{ $orden->falla_reportada }}</div></td></tr>
        @if ($ver['observaciones'])
            <tr><td><span class="etq">Observación</span><div>{{ $orden->observaciones ?: ' ' }}</div></td></tr>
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
        <tr><td style="font-size: 8px;">@if ($ver['password'])Password:{{ $orden->bloqueo_valor || $orden->bloqueo_pin ? 'registrado en el sistema (por seguridad no se imprime)' : 'no proporcionado' }} · @endif Estatus: <b>{{ $orden->estado_texto }}</b></td></tr>
    </table>

    @if ($ver['clausulas'] || $ver['precios'] || $ver['firmas'])
        <table class="mt sin-borde">
            <tr>
                @if ($ver['clausulas'])
                    <td style="border: 1px solid #111; padding: 5px;">
                        <div class="titulo" style="font-weight: bold;">CLÁUSULAS <span style="font-size: 7px;">¡IMPORTANTE LEER!</span></div>
                        <ul class="clausulas" style="padding-left: 12px; margin: 3px 0 0;">
                            @foreach (array_filter(array_map('trim', explode("\n", $terminos))) as $t)<li>{{ $t }}</li>@endforeach
                        </ul>
                    </td>
                @endif
                <td style="{{ $ver['clausulas'] ? 'width: ' . ($chica ? '130px' : '170px') . '; padding-left: 8px;' : '' }}">
                    @if ($ver['precios'])
                        <table>
                            @php($pagado = $grupo->sum(fn ($g) => (float) $g->pagado))
                            <tr><td><b>TOTAL{{ $grupo->count() > 1 ? ' (' . $grupo->count() . ' equipos)' : '' }}</b></td><td style="text-align: right;">{{ dinero($grupo->sum('total')) }}</td></tr>
                            @if ($pagado > 0)<tr><td><b>PAGADO</b></td><td style="text-align: right;">{{ dinero($pagado) }}</td></tr>@endif
                            <tr><td><b>RESTA</b></td><td style="text-align: right; font-weight: bold;">{{ dinero(max(0, $grupo->sum('saldo'))) }}</td></tr>
                        </table>
                    @endif
                    @if ($ver['firmas'])
                        @if ($firma)
                            <div style="text-align: center; margin-top: 4px;"><img src="{{ $firma }}" style="max-height: 38px; max-width: 160px;"></div>
                            <div class="firma" style="margin-top: 0;">ACEPTO TÉRMINOS Y CONDICIONES<br><span style="font-size: 6px;">{{ $orden->firma_nombre }} · firmado {{ $orden->firmado_at->format('d/m/Y H:i') }}</span></div>
                        @else
                            <div class="firma">ACEPTO TÉRMINOS Y CONDICIONES</div>
                        @endif
                        <div class="firma">FIRMA DE ENTREGA</div>
                    @endif
                </td>
            </tr>
        </table>
    @endif

    @if ($ver['qr'])
        <table class="mt sin-borde">
            <tr>
                <td style="width: {{ $chica ? '70px' : '90px' }};"><img src="{{ $qr }}" style="width: {{ $chica ? '64px' : '85px' }}; height: {{ $chica ? '64px' : '85px' }};"></td>
                <td style="vertical-align: middle;">
                    <div style="font-weight: bold; font-size: {{ $chica ? '9px' : '11px' }};">Escanea el código para ver el estatus de tu reparación</div>
                    <div style="font-size: 8px; color: #555;">{{ $enlace }}</div>
                </td>
            </tr>
        </table>
    @endif

    @if ($doc['pie'] !== '')
        <div class="pie">{!! nl2br(e($doc['pie'])) !!}</div>
    @endif
</body>
</html>
