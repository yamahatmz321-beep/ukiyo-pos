<?php
// Reporte de ventas en CSV (se abre directo en Excel)
include 'datos_reporte.php';

// Con fechas inválidas regresa al módulo, que muestra el aviso
if ($errorFecha) {
    header('Location: index.php?' . http_build_query($_GET));
    exit();
}

$nombreArchivo = 'ventas_' . ($periodoRapido ?: $fecha_inicio . '_a_' . $fecha_fin) . '_' . $hoy . '.csv';
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $nombreArchivo . '"');

$salida = fopen('php://output', 'w');
fwrite($salida, "\xEF\xBB\xBF"); // BOM para que Excel respete los acentos

// Evita que Excel interprete un texto como fórmula
function fila($salida, $datos) {
    foreach ($datos as $i => $d) {
        if (is_string($d) && $d !== '' && strpos('=+-@', $d[0]) !== false) {
            $datos[$i] = "'" . $d;
        }
    }
    fputcsv($salida, $datos);
}

fila($salida, [$tituloReporte . ' - Ukiyo']);
fila($salida, ['Periodo', $periodo]);
fila($salida, ['Generado', date('d/m/Y H:i'), 'Por', $_SESSION['nombre']]);
fila($salida, []);

fila($salida, ['RESUMEN']);
fila($salida, ['Total vendido', round($totalGeneral, 2)]);
fila($salida, ['Pedidos', $cantidadVentas]);
fila($salida, ['Ticket promedio', round($ticketPromedio, 2)]);
fila($salida, []);

fila($salida, ['POR MÉTODO DE PAGO']);
fila($salida, ['Método', 'Monto', '%']);
foreach (['efectivo', 'transferencia', 'tarjeta'] as $met) {
    fila($salida, [$pagoLabels[$met], round($porMetodo[$met], 2), porcentaje($porMetodo[$met], $totalGeneral)]);
}
if ($porMetodo['sin_desglose'] > 0) {
    fila($salida, ['Combinado sin desglose', round($porMetodo['sin_desglose'], 2), porcentaje($porMetodo['sin_desglose'], $totalGeneral)]);
}
fila($salida, []);

fila($salida, ['POR TIPO DE PEDIDO']);
fila($salida, ['Tipo', 'Pedidos', 'Monto', '%']);
foreach ($porTipo as $t => $d) {
    fila($salida, [$tipoLabels[$t], $d['pedidos'], round($d['total'], 2), porcentaje($d['total'], $totalGeneral)]);
}
fila($salida, []);

if ($fecha_inicio !== $fecha_fin) {
    fila($salida, ['VENTAS POR DÍA']);
    fila($salida, ['Día', 'Pedidos', 'Efectivo', 'Transferencia', 'Tarjeta', 'Total']);
    foreach ($porDia as $dia => $d) {
        fila($salida, [date('d/m/Y', strtotime($dia)), $d['pedidos'], round($d['efectivo'], 2), round($d['transferencia'], 2), round($d['tarjeta'], 2), round($d['total'], 2)]);
    }
    fila($salida, []);
}

fila($salida, ['PLATILLOS VENDIDOS']);
fila($salida, ['Platillo', 'Cantidad', 'Importe']);
foreach ($platillosVendidos as $d) {
    fila($salida, [$d['nombre'], $d['cantidad'], round($d['importe'], 2)]);
}
fila($salida, []);

// Una fila por platillo; el total de la venta solo en su primera fila para poder sumar la columna
fila($salida, ['DETALLE DE VENTAS']);
fila($salida, ['Folio', 'Fecha', 'Hora', 'Tipo', 'Cliente / Mesa', 'Teléfono', 'Dirección', 'Atendió', 'Estado', 'Pago', 'Platillo', 'Toppings', 'Cantidad', 'P. unitario', 'Toppings c/u', 'Subtotal', 'Total venta']);
foreach ($ventas as $v) {
    // Texto del pago: "Efectivo 100.00 (recibido 200.00, cambio 100.00) + Tarjeta 140.00"
    $pagos = [];
    foreach ($v['pagos'] as $pg) {
        $texto = $pagoLabels[$pg['metodo_pago']] . ' ' . number_format($pg['monto'], 2, '.', '');
        if ($pg['metodo_pago'] === 'efectivo' && $pg['monto_recibido'] !== null) {
            $texto .= ' (recibido ' . number_format($pg['monto_recibido'], 2, '.', '') . ', cambio ' . number_format($pg['cambio'], 2, '.', '') . ')';
        }
        $pagos[] = $texto;
    }
    $pagoTexto = $pagos ? implode(' + ', $pagos) : ($pagoLabels[$v['metodo_pago']] ?? $v['metodo_pago']);

    foreach ($v['items'] as $n => $it) {
        $tops = [];
        foreach ($it['toppings_detalle'] as $t) {
            $tops[] = $t['nombre_topping'] . ' (' . number_format($t['precio_unitario'], 2, '.', '') . ')';
        }
        fila($salida, [
            $v['folio'],
            date('d/m/Y', strtotime($v['fechaRegistro'])),
            date('H:i', strtotime($v['fechaRegistro'])),
            $tipoLabels[$v['tipo']] ?? $v['tipo'],
            $v['cliente'],
            $v['telefono'] ?? '',
            $v['tipo'] === 'domicilio' ? ($v['direccion'] ?? '') : '',
            $v['empleado'] ?? '',
            ucfirst(str_replace('_', ' ', $v['estado'] ?? '')),
            $pagoTexto,
            $it['nombre'],
            implode(', ', $tops),
            $it['cantidad'],
            round($it['precio_unitario'], 2),
            round(array_sum(array_column($it['toppings_detalle'], 'precio_unitario')), 2),
            round($it['subtotal'], 2),
            $n === 0 ? round($v['total'], 2) : ''
        ]);
    }
}

fclose($salida);
exit();
