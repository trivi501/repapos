{{--
    Variantes del diseño moderno, solo con estilos (se incluye al final del <style> de cada PDF moderno):
    - tinta: blanco y negro, sin fondos de color; para impresoras láser o de tinta en blanco y negro.
    - etiqueta: encabezado blanco con línea de color y el folio en una etiqueta perforada; secciones con líneas finas.
    "doble" usa el moderno tal cual; Documentos acomoda las dos copias.
--}}
@php($color = $doc['color'])
@if ($doc['diseno'] === 'tinta')
        .franja { background: #fff !important; color: #000 !important; border: 1.4px solid #000; }
        .franja .info, .franja .sub, .franja .titulo, .franja .folio { color: #000 !important; opacity: 1 !important; }
        .folio-caja { background: #fff !important; border: 1px solid #000; }
        .folio-caja .titulo, .folio-caja .numero, .folio-caja .fechas, .folio-caja .t, .folio-caja .n, .folio-caja .d { color: #000 !important; }
        .logo-caja { background: #fff !important; }
        .tarjeta, .caja { border-color: #555 !important; background: #fff !important; }
        .tarjeta-titulo, .caja-titulo, .seccion { background: #fff !important; color: #000 !important; border-color: #555 !important; }
        .insignia { background: #fff !important; color: #000 !important; border: 1px solid #000; }
        .pastilla { background: #fff !important; color: #000 !important; border: 1px solid #000; }
        .resta td { background: #fff !important; color: #000 !important; border-top: 1.6px solid #000; }
        .total td { background: #fff !important; color: #000 !important; }
        .si, .no { color: #000 !important; }
        .pie { border-color: #000 !important; }
        img { filter: grayscale(100%); }
@elseif ($doc['diseno'] === 'etiqueta' && ($pieza ?? 'hoja') === 'ticket')
        .franja { border-radius: 2px 12px 12px 2px !important; border-left: 4px dotted #fff; }
        .caja { border-radius: 0 !important; border-left: 0 !important; border-right: 0 !important; }
        .seccion { color: {{ $color }} !important; }
        .resta td { background: #fff !important; color: {{ $color }} !important; border-top: 2px solid {{ $color }}; }
@elseif ($doc['diseno'] === 'etiqueta')
        .franja { background: #fff !important; color: #1a1d3b !important; border-radius: 0 !important; border-bottom: 2.4px solid {{ $color }}; }
        .franja .info, .franja .sub { color: #4b5563 !important; opacity: 1 !important; }
        .taller, .franja .nombre { color: {{ $color }} !important; }
        .folio-caja { background: {{ $color }} !important; border-radius: 3px 12px 12px 3px !important; padding-left: 14px !important; }
        .folio-caja .titulo, .folio-caja .numero, .folio-caja .fechas, .folio-caja .t, .folio-caja .n, .folio-caja .d, .folio-caja b { color: #fff !important; }
        .logo-caja { border: 1px solid #e5e7eb; }
        .tarjeta, .caja { border: 0 !important; border-top: 1px solid #d5d8e0 !important; border-radius: 0 !important; background: #fff !important; }
        .tarjeta-titulo, .caja-titulo { background: #fff !important; color: {{ $color }} !important; border: 0 !important; border-radius: 0 !important; padding-left: 0 !important; padding-bottom: 0 !important; letter-spacing: 0.3px !important; }
        .tarjeta-cuerpo { padding-left: 0 !important; padding-right: 0 !important; }
        .insignia { background: {{ $color }} !important; color: #fff !important; border-radius: 2px 7px 7px 2px !important; }
        .resta td { background: #fff !important; color: {{ $color }} !important; border-top: 2px solid {{ $color }}; }
        .pie { border-top-width: 1px !important; }
@endif
