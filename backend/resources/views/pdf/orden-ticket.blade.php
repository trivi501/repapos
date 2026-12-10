@php($ver = $doc['mostrar'])
@php($angosto = $doc['papel'] === 'ticket58')
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Orden {{ $orden->folio }}</title>
    <style>
        /* nota de la orden en rollo de ticket (80 o 58 mm) */
        @page { margin: {{ $angosto ? '2.5mm' : '4mm' }}; }
        body { font-family: "DejaVu Sans Mono", monospace; font-size: {{ $angosto ? '7.5px' : '9px' }}; color: #000; }
        .centro { text-align: center; }
        .linea { border-top: 1px dashed #000; margin: 5px 0; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: top; padding: 1px 0; }
        .der { text-align: right; white-space: nowrap; }
        .grande { font-size: {{ $angosto ? '10px' : '12px' }}; font-weight: bold; }
        .folio { font-size: {{ $angosto ? '13px' : '16px' }}; font-weight: bold; color: {{ $doc['color'] }}; }
        .etq { font-weight: bold; }
        .chico { font-size: {{ $angosto ? '6px' : '7px' }}; }
        .firma { border-top: 1px solid #000; text-align: center; margin-top: 26px; padding-top: 2px; font-size: 7px; }
    </style>
</head>
<body>
    <div class="centro">
        @if ($logo)<img src="{{ $logo }}" style="max-height: 50px; max-width: {{ $angosto ? '110px' : '150px' }};"><br>@endif
        <div class="grande">{{ $orden->taller->nombre }}</div>
        @if ($doc['encabezado'] !== '')<div>{!! nl2br(e($doc['encabezado'])) !!}</div>@endif
        @if ($orden->sucursal->direccion)<div>{{ $orden->sucursal->direccion }}</div>@endif
        @if ($orden->sucursal->telefono || $orden->taller->whatsapp)<div>Tel. {{ $orden->sucursal->telefono ?: $orden->taller->whatsapp }}</div>@endif
        <div class="linea"></div>
        <div class="etq">{{ mb_strtoupper($doc['titulo']) }}</div>
        <div class="folio">N° {{ str_pad($orden->folio, 4, '0', STR_PAD_LEFT) }}</div>
        <div>{{ $orden->created_at->format('d/m/Y H:i') }}</div>
        @if ($orden->fecha_entrega_estimada)<div>Promesa: {{ $orden->fecha_entrega_estimada->format('d/m/Y') }}</div>@endif
    </div>
    <div class="linea"></div>
    <div><span class="etq">Cliente:</span> {{ $orden->cliente->nombre_completo }}</div>
    <div><span class="etq">Tel:</span> {{ $orden->cliente->telefono }}</div>
    @if ($aviso !== '')<div class="chico">{{ $aviso }}</div>@endif
    <div class="linea"></div>
    @foreach ($grupo as $g)
        <div><span class="etq">{{ $grupo->count() > 1 ? 'N° '.str_pad($g->folio, 4, '0', STR_PAD_LEFT).' ' : '' }}Equipo:</span> {{ $g->equipo?->nombre }} {{ $g->equipo?->color }}</div>
        @if ($g->equipo?->imei)<div class="chico">IMEI {{ $g->equipo->imei }}</div>@endif
        <div><span class="etq">Falla:</span> {{ $g->falla_reportada }}</div>
        @if ($grupo->count() > 1 && $ver['precios'])<div class="der">{{ dinero($g->total) }}</div>@endif
    @endforeach
    @if ($ver['observaciones'] && $orden->observaciones)<div><span class="etq">Observación:</span> {{ $orden->observaciones }}</div>@endif
    @if ($ver['extras'])
        @foreach ($extras as [$etiqueta, $valor])
            <div><span class="etq">{{ $etiqueta }}:</span> {{ $valor }}</div>
        @endforeach
    @endif
    @if ($ver['revision'])
        @php($marcados = collect($revision)->filter(fn ($t, $c) => isset($orden->revision[$c]))->map(fn ($t, $c) => $t.' '.($orden->revision[$c] === 'si' ? 'Sí' : 'No')))
        @if ($marcados->isNotEmpty())<div class="chico"><span class="etq">Revisión:</span> {{ $marcados->implode(' · ') }}</div>@endif
    @endif
    @if ($ver['password'])<div class="chico">Password: {{ $orden->bloqueo_valor || $orden->bloqueo_pin ? 'registrado (no se imprime)' : 'no proporcionado' }}</div>@endif

    @if ($ver['precios'])
        @php($pagado = $grupo->sum(fn ($g) => (float) $g->pagado))
        <div class="linea"></div>
        <table>
            <tr class="grande"><td>TOTAL</td><td class="der">{{ dinero($grupo->sum('total')) }}</td></tr>
            @if ($pagado > 0)<tr><td>Pagado</td><td class="der">{{ dinero($pagado) }}</td></tr>@endif
            <tr><td class="etq">RESTA</td><td class="der etq">{{ dinero(max(0, $grupo->sum('saldo'))) }}</td></tr>
        </table>
    @endif

    @if ($ver['clausulas'])
        <div class="linea"></div>
        <div class="chico">
            @foreach (array_filter(array_map('trim', explode("\n", $terminos))) as $t)<div>• {{ $t }}</div>@endforeach
        </div>
    @endif

    @if ($ver['firmas'])
        @if ($firma)
            <div class="centro" style="margin-top: 6px;"><img src="{{ $firma }}" style="max-height: 34px; max-width: 140px;"></div>
            <div class="firma" style="margin-top: 0;">ACEPTO TÉRMINOS<br>{{ $orden->firma_nombre }} · {{ $orden->firmado_at->format('d/m/Y H:i') }}</div>
        @else
            <div class="firma">ACEPTO TÉRMINOS Y CONDICIONES</div>
        @endif
    @endif

    @if ($ver['qr'])
        <div class="centro" style="margin-top: 6px;">
            <img src="{{ $qr }}" style="width: {{ $angosto ? '70px' : '85px' }}; height: {{ $angosto ? '70px' : '85px' }};"><br>
            <span class="chico">Escanea para ver el estatus de tu reparación</span>
        </div>
    @endif
    @if ($doc['pie'] !== '')
        <div class="linea"></div>
        <div class="centro">{!! nl2br(e($doc['pie'])) !!}</div>
    @endif
</body>
</html>
