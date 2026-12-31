<?php

// Datos del producto que se vende a otros talleres. Se cambian en el .env sin tocar código.
return [
    'producto' => env('VENTA_PRODUCTO', 'RepaPOS'),
    'dias_prueba' => (int) env('VENTA_DIAS_PRUEBA', 15),
    // porcentaje de cada pago del taller recomendado que gana quien lo recomendó (se cambia en el panel)
    'comision_referidos' => (float) env('VENTA_COMISION_REFERIDOS', 20),
    'precio_mensual' => (float) env('VENTA_PRECIO_MENSUAL', 99),
    'precio_anual' => (float) env('VENTA_PRECIO_ANUAL', 999),
    // Para quien paga desde fuera de México; en 0 no se muestra
    'precio_mensual_usd' => (float) env('VENTA_PRECIO_MENSUAL_USD', 6),
    'precio_anual_usd' => (float) env('VENTA_PRECIO_ANUAL_USD', 60),
    'moneda' => env('VENTA_MONEDA', 'MXN'),
    // WhatsApp al que te escriben los talleres para contratar (10 dígitos o con lada)
    // contacto de ventas y soporte (con lada de país para wa.me); VENTA_WHATSAPP lo cambia
    'whatsapp' => env('VENTA_WHATSAPP') ?: '524922642225',
    // Cómo te pagan (se muestra en la pantalla de suscripción). Usa \n para saltos de línea.
    'datos_pago' => str_replace('\n', "\n", env('VENTA_DATOS_PAGO', "Transferencia o depósito.\nEscríbenos por WhatsApp para darte los datos.")),
];
