@php($ver = $doc['mostrar'])
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Recepción {{ $folio }}</title>
    <style>
        /* dompdf: misma hoja que la nota en papel (campos con línea, recuadros redondeados y talón para el cliente) */
        @page { margin: {{ $chica ? '6mm 8mm' : '9mm 11mm' }}; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: {{ $chica ? '8px' : '10px' }}; color: #333; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: bottom; padding: 0 7px; }
        td:first-child { padding-left: 0; }
        td:last-child { padding-right: 0; }
        .etq { font-size: 7.5px; letter-spacing: 2.2px; color: #444; text-transform: uppercase; }
        .valor { border-bottom: 1px solid #333; min-height: 15px; padding: 3px 1px 2px; font-size: {{ $chica ? '9px' : '11px' }}; color: #111; }
        .chico { font-size: 7.5px; color: #555; }
        .fila { margin-top: {{ $chica ? '7px' : '11px' }}; }
        .caja { border: 1px solid #333; border-radius: 22px; padding: 9px 18px; margin-top: 13px; }
        .caja .texto { font-size: 10.5px; color: #111; margin-top: 4px; line-height: 1.35; }
        .marca { text-align: center; }
        .nombre { font-size: {{ $chica ? '18px' : '25px' }}; font-weight: bold; letter-spacing: 2px; color: #3a3a3a; }
        .sub { font-size: 9px; letter-spacing: 5px; color: #444; text-transform: uppercase; }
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
        .contacto { font-size: 9px; color: #222; line-height: 1.45; }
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
    <div class="marca">
        @if ($logo)
            <img src="{{ $logo }}" style="max-height: 46px; max-width: 160px;"><br>
        @endif
        @if ($doc['mostrar']['simbolos'])<div class="simbolos"><span class="mas">+</span><span class="guion"></span><span class="diag">/</span><span class="punto"></span></div>@endif
        <div class="nombre">{{ mb_strtoupper($c->taller->nombre) }}</div>
        <div class="sub">{{ $doc['titulo'] }}</div>
        @if ($doc['encabezado'] !== '')<div class="chico" style="margin-top: 3px;">{!! nl2br(e($doc['encabezado'])) !!}</div>@endif
    </div>

    <table class="fila">
        <tr>
            <td style="width: 46%;"><div class="etq">Cliente</div><div class="valor">{{ $c->cliente }}@if ($c->telefono) <span class="chico">· {{ $c->telefono }}</span>@endif&nbsp;</div></td>
            <td style="width: 27%;"><div class="etq">Fecha</div><div class="valor">{{ $c->created_at->format('d/m/Y') }}&nbsp;</div></td>
            <td><div class="etq">Folio</div><div class="valor" style="color: {{ $doc['color'] }}; font-weight: bold;">{{ $folio }}&nbsp;</div></td>
        </tr>
    </table>
    <table class="fila">
        <tr>
            <td style="width: 65%;"><div class="etq">Servicio solicitado</div><div class="valor">{{ $c->servicio }}&nbsp;</div></td>
            <td><div class="etq">Modelo y color</div><div class="valor">{{ $c->modelo_color }}&nbsp;</div></td>
        </tr>
    </table>
    <table class="fila">
        <tr>
            <td style="width: 33%;"><div class="etq">No. de serie</div><div class="valor">{{ $c->serie }}&nbsp;</div></td>
            <td style="width: 33%;"><div class="etq">Monto</div><div class="valor">{{ $ver['precios'] && (float) $c->monto > 0 ? dinero($c->monto) : '' }}@if ($ver['precios'] && (float) $c->anticipo > 0) <span class="chico">· anticipo {{ dinero($c->anticipo) }} · resta {{ dinero($c->resta) }}</span>@endif&nbsp;</div></td>
            <td><div class="etq">Recibió/Entregó</div><div class="valor">{{ $c->recibio }}{{ $c->entrego ? ' / '.$c->entrego : '' }}&nbsp;</div></td>
        </tr>
    </table>

    <div class="caja" style="height: {{ $chica ? '55px' : '80px' }};">
        <div class="etq">Se entrega con</div>
        <div class="texto">{!! nl2br(e($c->entrega_con)) !!}</div>
    </div>
    <div class="caja" style="height: {{ $chica ? '70px' : '115px' }};">
        <div class="etq">Observaciones</div>
        <div class="texto">{!! nl2br(e($c->observaciones)) !!}</div>
    </div>

    {{-- campos propios del taller --}}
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

    <table class="fila">
        <tr>
            <td style="width: 65%;"><div class="etq">Cliente</div><div class="valor">{{ $c->cliente }}&nbsp;</div></td>
            <td><div class="etq">Fecha de entrega</div><div class="valor">{{ $c->entregado_at?->format('d/m/Y') ?? $c->fecha_entrega?->format('d/m/Y') }}&nbsp;</div></td>
        </tr>
    </table>
    <table class="fila">
        <tr>
            <td style="width: 13%;"><div class="etq" style="padding-bottom: 3px;">Entregado:&nbsp;</div></td>
            <td><div class="valor">{{ $c->entregado_at ? $c->entregado_at->format('d/m/Y H:i').($c->entrego ? ' · '.$c->entrego : '') : '' }}&nbsp;</div></td>
        </tr>
    </table>
    @if ($ver['firmas'])
    <table>
        <tr>
            <td style="width: 50%;">
                @if ($firma)
                    <div style="text-align: center; margin-top: 8px;"><img src="{{ $firma }}" style="max-height: 44px; max-width: 200px;"></div>
                    <div class="firma" style="margin-top: 0;"><span class="etq">Firma del cliente (de enterado)</span><br><span class="chico">{{ $c->firma_nombre }} · {{ $c->firmado_at->format('d/m/Y H:i') }}</span></div>
                @else
                    <div class="firma"><span class="etq">Firma del cliente</span></div>
                @endif
            </td>
            <td><div class="firma"><span class="etq">Firma de quien recibe</span>@if ($firma)<br><span class="chico">&nbsp;</span>@endif&nbsp;</div></td>
        </tr>
    </table>
    @endif

    {{-- ===================== TALÓN PARA EL CLIENTE ===================== --}}
    @if ($ver['talon'])
    <div class="talon-hoja"></div>
    <div class="corte"><span class="tijera">✂</span></div>

    <table>
        <tr>
            <td style="width: 60%; vertical-align: top;">
                @if ($logo)
                    <img src="{{ $logo }}" style="max-height: 30px; max-width: 110px;"><br>
                @endif
                @if ($doc['mostrar']['simbolos'])<div class="simbolos"><span class="mas">+</span><span class="guion"></span><span class="diag">/</span><span class="punto"></span></div>@endif
                <div class="nombre" style="font-size: 20px;">{{ mb_strtoupper($c->taller->nombre) }}</div>
                <div class="sub" style="font-size: 8px;">{{ $doc['titulo'] }}</div>
            </td>
            <td><div class="etq">Folio</div><div class="valor" style="color: {{ $doc['color'] }}; font-weight: bold;">{{ $folio }}&nbsp;</div></td>
        </tr>
    </table>
    <table class="fila">
        <tr>
            <td style="width: 38%;"><div class="etq">Cliente</div><div class="valor">{{ $c->cliente }}&nbsp;</div></td>
            <td style="width: 31%;"><div class="etq">No. de serie</div><div class="valor">{{ $c->serie }}&nbsp;</div></td>
            <td><div class="etq">Fecha</div><div class="valor">{{ $c->created_at->format('d/m/Y') }}&nbsp;</div></td>
        </tr>
    </table>
    <table class="fila">
        <tr>
            <td style="width: 33%;"><div class="etq">Monto</div><div class="valor">{{ $ver['precios'] && (float) $c->monto > 0 ? dinero($c->monto) : '' }}@if ($ver['precios'] && (float) $c->anticipo > 0) <span class="chico">· resta {{ dinero($c->resta) }}</span>@endif&nbsp;</div></td>
            <td style="width: 36%;"><div class="etq">Fecha de entrega</div><div class="valor">{{ $c->entregado_at?->format('d/m/Y') ?? $c->fecha_entrega?->format('d/m/Y') }}&nbsp;</div></td>
            <td><div class="etq">Tiempo garantía</div><div class="valor">{{ $c->garantia }}&nbsp;</div></td>
        </tr>
    </table>
    <table class="fila">
        <tr>
            <td style="width: 13%;"><div class="etq" style="padding-bottom: 3px;">Entregado:&nbsp;</div></td>
            <td style="width: 40%;"><div class="valor">{{ $c->entregado_at?->format('d/m/Y H:i') }}&nbsp;</div></td>
            <td style="width: 9%;"><div class="etq" style="padding-bottom: 3px;">Firma:&nbsp;</div></td>
            <td><div class="valor">&nbsp;&nbsp;</div></td>
        </tr>
    </table>
    @endif

    <div class="contacto" style="margin-top: 10px;">
        @if ($c->sucursal?->direccion)<div>Dirección: {{ $c->sucursal->direccion }}</div>@endif
        @if ($c->sucursal?->telefono || $c->taller->whatsapp)<div>WhatsApp: {{ $c->sucursal?->telefono ?: $c->taller->whatsapp }}</div>@endif
        @if ($pie !== '')<div>{!! nl2br(e($pie)) !!}</div>@endif
    </div>
</body>
</html>
