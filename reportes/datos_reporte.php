<?php
// Datos compartidos por el reporte en pantalla y la hoja carta
session_start();
include '../conexion.php';

if (!isset($_SESSION['idUsuario']) || $_SESSION['rol'] !== 'admin') {
    header('Location: ../login.php');
    exit();
}

$hoy = date('Y-m-d');

// Rango de fechas (por defecto hoy)
$fecha_inicio = $_GET['fecha_inicio'] ?? $hoy;
$fecha_fin    = $_GET['fecha_fin'] ?? $hoy;
$errorFecha   = '';

// Opciones rápidas: nombre, fecha inicial y título del reporte
$periodosRapidos = [
    'hoy'    => ['Hoy', $hoy, 'Reporte de ventas del día'],
    'semana' => ['Esta semana', date('Y-m-d', strtotime('monday this week')), 'Reporte semanal de ventas'],
    'mes'    => ['Este mes', date('Y-m-01'), 'Reporte mensual de ventas']
];
$periodoRapido = $_GET['periodo'] ?? '';
$tituloReporte = 'Reporte de ventas';

if (isset($periodosRapidos[$periodoRapido])) {
    $fecha_inicio  = $periodosRapidos[$periodoRapido][1];
    $fecha_fin     = $hoy;
    $tituloReporte = $periodosRapidos[$periodoRapido][2];
} else {
    $periodoRapido = '';
}

// Parámetros para conservar el periodo en los enlaces
$queryPeriodo = http_build_query($periodoRapido ? ['periodo' => $periodoRapido] : ['fecha_inicio' => $fecha_inicio, 'fecha_fin' => $fecha_fin]);

// Valida formato Y-m-d
function fechaCorrecta($f) {
    $d = DateTime::createFromFormat('Y-m-d', $f);
    return $d && $d->format('Y-m-d') === $f;
}

if (!fechaCorrecta($fecha_inicio) || !fechaCorrecta($fecha_fin)) {
    $errorFecha = 'La fecha seleccionada no es válida';
} elseif ($fecha_inicio > $hoy || $fecha_fin > $hoy) {
    $errorFecha = 'No puedes seleccionar una fecha posterior a hoy';
} elseif ($fecha_inicio > $fecha_fin) {
    $errorFecha = 'La fecha inicial no puede ser mayor a la final';
}

if ($errorFecha) {
    $fecha_inicio = $fecha_fin = $hoy;
}

$tipoLabels   = ['local' => 'Local', 'llevar' => 'Para llevar', 'domicilio' => 'Domicilio'];
$pagoLabels   = ['efectivo' => 'Efectivo', 'transferencia' => 'Transferencia', 'tarjeta' => 'Tarjeta', 'combinado' => 'Combinado'];

// Pedidos del rango
// Solo lo cobrado, por fecha de pago (las órdenes de mesa pendientes tienen fecha_pago NULL)
$sql = "SELECT p.idPedido, p.fechaRegistro, p.fecha_pago, p.tipo, p.nombre_cliente, p.direccion, p.telefono, p.metodo_pago, p.estado,
               m.numero AS numero_mesa, u.nombre AS empleado
        FROM pedidos p
        LEFT JOIN mesas m ON p.idMesa = m.idMesa
        LEFT JOIN usuarios u ON p.idUsuario = u.idUsuario
        WHERE p.fecha_pago IS NOT NULL AND DATE(p.fecha_pago) BETWEEN ? AND ?
        ORDER BY p.fecha_pago DESC";
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, 'ss', $fecha_inicio, $fecha_fin);
mysqli_stmt_execute($stmt);
$resultado = mysqli_stmt_get_result($stmt);

$ventas = [];
while ($row = mysqli_fetch_assoc($resultado)) {
    $folio = 'UK-' . str_pad($row['idPedido'], 4, '0', STR_PAD_LEFT);
    $cliente = ($row['tipo'] === 'local' && $row['numero_mesa']) ? 'Mesa ' . $row['numero_mesa'] : ($row['nombre_cliente'] ?: 'Local');
    $ventas[$row['idPedido']] = $row + ['folio' => $folio, 'cliente' => $cliente, 'total' => 0, 'items' => [], 'pagos' => []];
}

// Acumuladores del reporte
$totalGeneral = 0;
$porMetodo = ['efectivo' => 0, 'transferencia' => 0, 'tarjeta' => 0, 'sin_desglose' => 0];
$pedidosPorMetodo = ['efectivo' => 0, 'transferencia' => 0, 'tarjeta' => 0, 'combinado' => 0];
$porTipo = [];
foreach ($tipoLabels as $k => $v) {
    $porTipo[$k] = ['pedidos' => 0, 'total' => 0];
}
$porDia = [];
$platillosVendidos = [];

if (!empty($ventas)) {
    $idsTexto = implode(',', array_map('intval', array_keys($ventas)));

    // Platillos de cada pedido
    $resItems = mysqli_query($conn, "
        SELECT dp.idDetalle, dp.idPedido, dp.idPlatillo, dp.cantidad, dp.precio_unitario, pl.nombre
        FROM detalle_pedido dp
        JOIN platillos pl ON dp.idPlatillo = pl.idPlatillo
        WHERE dp.idPedido IN ($idsTexto)
        ORDER BY dp.idDetalle
    ");
    $items = [];
    $idsDetalle = [];
    while ($it = mysqli_fetch_assoc($resItems)) {
        $items[] = $it;
        $idsDetalle[] = (int) $it['idDetalle'];
    }

    // Toppings de cada platillo vendido
    $toppings = [];
    if (!empty($idsDetalle)) {
        $resTop = mysqli_query($conn, "SELECT idDetalle, nombre_topping, precio_unitario FROM detalle_pedido_toppings WHERE idDetalle IN (" . implode(',', $idsDetalle) . ")");
        while ($t = mysqli_fetch_assoc($resTop)) {
            $toppings[$t['idDetalle']][] = $t;
        }
    }

    // Calcular subtotales y platillos vendidos
    foreach ($items as $it) {
        $tops = $toppings[$it['idDetalle']] ?? [];
        $extra = array_sum(array_column($tops, 'precio_unitario'));
        $subtotal = ($it['precio_unitario'] + $extra) * $it['cantidad'];

        $ventas[$it['idPedido']]['items'][] = [
            'nombre'          => $it['nombre'],
            'cantidad'        => (int) $it['cantidad'],
            'precio_unitario' => $it['precio_unitario'],
            'toppings'        => array_column($tops, 'nombre_topping'),
            'toppings_detalle' => $tops,
            'subtotal'        => $subtotal
        ];
        $ventas[$it['idPedido']]['total'] += $subtotal;

        $idPl = $it['idPlatillo'];
        if (!isset($platillosVendidos[$idPl])) {
            $platillosVendidos[$idPl] = ['nombre' => $it['nombre'], 'cantidad' => 0, 'importe' => 0];
        }
        $platillosVendidos[$idPl]['cantidad'] += $it['cantidad'];
        $platillosVendidos[$idPl]['importe'] += $subtotal;
    }

    // Pagos registrados (separa los combinados)
    $resPagos = mysqli_query($conn, "SELECT idPedido, metodo_pago, monto, monto_recibido, cambio FROM pedido_pagos WHERE idPedido IN ($idsTexto)");
    while ($pg = mysqli_fetch_assoc($resPagos)) {
        $ventas[$pg['idPedido']]['pagos'][] = $pg;
    }

    // Totales por método, tipo y día
    foreach ($ventas as $v) {
        $total = $v['total'];
        $totalGeneral += $total;

        if (isset($pedidosPorMetodo[$v['metodo_pago']])) {
            $pedidosPorMetodo[$v['metodo_pago']]++;
        }
        if (isset($porTipo[$v['tipo']])) {
            $porTipo[$v['tipo']]['pedidos']++;
            $porTipo[$v['tipo']]['total'] += $total;
        }

        $dia = date('Y-m-d', strtotime($v['fecha_pago']));
        if (!isset($porDia[$dia])) {
            $porDia[$dia] = ['pedidos' => 0, 'efectivo' => 0, 'transferencia' => 0, 'tarjeta' => 0, 'sin_desglose' => 0, 'total' => 0];
        }
        $porDia[$dia]['pedidos']++;
        $porDia[$dia]['total'] += $total;

        // Montos por método: se usan los pagos guardados; si no hay, el método del pedido
        $montos = [];
        if (!empty($v['pagos'])) {
            foreach ($v['pagos'] as $pg) {
                $montos[$pg['metodo_pago']] = ($montos[$pg['metodo_pago']] ?? 0) + $pg['monto'];
            }
        } elseif (isset($porMetodo[$v['metodo_pago']])) {
            $montos[$v['metodo_pago']] = $total;
        } else {
            $montos['sin_desglose'] = $total;
        }

        foreach ($montos as $met => $monto) {
            $porMetodo[$met] += $monto;
            $porDia[$dia][$met] += $monto;
        }
    }

    krsort($porDia);
    uasort($platillosVendidos, function ($a, $b) {
        return $b['cantidad'] <=> $a['cantidad'];
    });
}

$platillosTop = array_slice($platillosVendidos, 0, 10, true);

$cantidadVentas = count($ventas);
$ticketPromedio = $cantidadVentas > 0 ? $totalGeneral / $cantidadVentas : 0;

// Texto del periodo
$periodo = $fecha_inicio === $fecha_fin
    ? date('d/m/Y', strtotime($fecha_inicio))
    : date('d/m/Y', strtotime($fecha_inicio)) . ' al ' . date('d/m/Y', strtotime($fecha_fin));

// Porcentaje seguro
function porcentaje($parte, $total) {
    return $total > 0 ? round($parte * 100 / $total, 1) : 0;
}
?>
