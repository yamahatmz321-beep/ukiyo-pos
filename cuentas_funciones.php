<?php
// Funciones compartidas de cuentas de mesa (obtenerCuenta.php y, en la fase 2, el cobro).

/**
 * Regresa la cuenta con sus órdenes ya enviadas y el total, o null si no existe.
 * Cada orden es un pedido con sus platillos y toppings; se usan los precios guardados
 * al momento de enviarla (detalle_pedido.precio_unitario), no los del menú actual.
 */
function detalleCuenta($conn, $idCuenta) {
    $stmt = mysqli_prepare($conn, "SELECT c.idCuenta, c.idMesa, c.estado, c.fechaApertura, m.numero
                                   FROM cuentas c JOIN mesas m ON m.idMesa = c.idMesa
                                   WHERE c.idCuenta = ?");
    mysqli_stmt_bind_param($stmt, 'i', $idCuenta);
    mysqli_stmt_execute($stmt);
    $cuenta = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    if (!$cuenta) {
        return null;
    }

    // Órdenes de la cuenta, de la más antigua a la más nueva
    $stmt = mysqli_prepare($conn, "SELECT idPedido, fechaRegistro, estado FROM pedidos WHERE idCuenta = ? ORDER BY idPedido");
    mysqli_stmt_bind_param($stmt, 'i', $idCuenta);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);

    $ordenes = [];
    $total = 0;
    while ($p = mysqli_fetch_assoc($res)) {
        $orden = [
            'idPedido' => (int) $p['idPedido'],
            'hora'     => date('H:i', strtotime($p['fechaRegistro'])),
            'estado'   => $p['estado'],
            'items'    => [],
            'subtotal' => 0
        ];

        // Platillos de la orden
        $stmtD = mysqli_prepare($conn, "SELECT dp.idDetalle, pl.nombre, dp.cantidad, dp.precio_unitario
                                        FROM detalle_pedido dp JOIN platillos pl ON pl.idPlatillo = dp.idPlatillo
                                        WHERE dp.idPedido = ? ORDER BY dp.idDetalle");
        mysqli_stmt_bind_param($stmtD, 'i', $orden['idPedido']);
        mysqli_stmt_execute($stmtD);
        $resD = mysqli_stmt_get_result($stmtD);

        while ($d = mysqli_fetch_assoc($resD)) {
            // Toppings de ese platillo
            $stmtT = mysqli_prepare($conn, "SELECT nombre_topping, precio_unitario FROM detalle_pedido_toppings WHERE idDetalle = ?");
            mysqli_stmt_bind_param($stmtT, 'i', $d['idDetalle']);
            mysqli_stmt_execute($stmtT);
            $resT = mysqli_stmt_get_result($stmtT);

            $toppings = [];
            $extra = 0;
            while ($t = mysqli_fetch_assoc($resT)) {
                $toppings[] = $t['nombre_topping'];
                $extra += (float) $t['precio_unitario'];
            }

            $subtotal = ((float) $d['precio_unitario'] + $extra) * (int) $d['cantidad'];
            $orden['items'][] = [
                'nombre'   => $d['nombre'],
                'cantidad' => (int) $d['cantidad'],
                'toppings' => $toppings,
                'subtotal' => round($subtotal, 2)
            ];
            $orden['subtotal'] += $subtotal;
        }

        $orden['subtotal'] = round($orden['subtotal'], 2);
        $total += $orden['subtotal'];
        $ordenes[] = $orden;
    }

    $cuenta['idCuenta'] = (int) $cuenta['idCuenta'];
    $cuenta['idMesa']   = (int) $cuenta['idMesa'];
    $cuenta['numero']   = (int) $cuenta['numero'];
    $cuenta['ordenes']  = $ordenes;
    $cuenta['total']    = round($total, 2);
    return $cuenta;
}

// Pesos a centavos enteros, para repartir sin errores de redondeo
function aCentavos($monto) {
    return (int) round((float) $monto * 100);
}

/**
 * Valida el pago de una cuenta con las mismas reglas que el cobro de llevar/domicilio.
 * Regresa ['error' => texto] o ['lineas' => [[metodo, monto]...], 'recibido' => ..., 'cambio' => ...].
 * recibido/cambio son del efectivo (en combinado, la suma de las líneas en efectivo).
 */
function prepararPago($metodo, $total, $recibido, $pagos) {
    if (!in_array($metodo, ['efectivo', 'transferencia', 'tarjeta', 'combinado'], true)) {
        return ['error' => 'Método de pago no válido.'];
    }

    if ($metodo === 'efectivo') {
        if ($recibido === null || $recibido < $total - 0.01) {
            return ['error' => 'El monto recibido debe cubrir el total de la cuenta.'];
        }
        return ['lineas' => [['metodo' => 'efectivo', 'monto' => $total]],
                'recibido' => $recibido, 'cambio' => round($recibido - $total, 2)];
    }

    if ($metodo === 'combinado') {
        if (empty($pagos) || !is_array($pagos)) {
            return ['error' => 'Agrega al menos un método de pago para el pago combinado.'];
        }
        $lineas = [];
        $suma = 0;
        $recibidoEf = null;
        $cambioEf = null;
        foreach ($pagos as $p) {
            $metodoLinea = $p['metodo'] ?? '';
            $monto = round(floatval($p['monto'] ?? 0), 2);
            if (!in_array($metodoLinea, ['efectivo', 'transferencia', 'tarjeta'], true)) {
                return ['error' => 'Uno de los métodos del pago combinado no es válido.'];
            }
            if ($monto < 0) {
                return ['error' => 'Los montos del pago combinado no pueden ser negativos.'];
            }
            if ($monto == 0) {
                continue; // fila vacía del formulario
            }
            if ($metodoLinea === 'efectivo') {
                // Si no capturaron lo recibido (vacío o 0) se toma como pago exacto
                $rec = floatval($p['monto_recibido'] ?? 0);
                if ($rec <= 0) {
                    $rec = $monto;
                }
                if ($rec < $monto - 0.01) {
                    return ['error' => 'El efectivo recibido debe cubrir el monto en efectivo.'];
                }
                $recibidoEf = ($recibidoEf ?? 0) + $rec;
                $cambioEf = ($cambioEf ?? 0) + round($rec - $monto, 2);
            }
            $suma += $monto;
            $lineas[] = ['metodo' => $metodoLinea, 'monto' => $monto];
        }
        if (empty($lineas) || abs(round($suma, 2) - $total) > 0.01) {
            return ['error' => 'La suma de los pagos ($' . number_format($suma, 2) . ') no coincide con el total ($' . number_format($total, 2) . ').'];
        }
        // Ajustar el centavo de diferencia (si lo hay) en la última línea para que sume exacto
        $lineas[count($lineas) - 1]['monto'] = round($lineas[count($lineas) - 1]['monto'] + ($total - round($suma, 2)), 2);
        return ['lineas' => $lineas, 'recibido' => $recibidoEf, 'cambio' => $cambioEf];
    }

    // Transferencia o tarjeta: monto exacto
    return ['lineas' => [['metodo' => $metodo, 'monto' => $total]], 'recibido' => null, 'cambio' => null];
}

/**
 * Reparte las líneas de pago entre las órdenes de la cuenta, en orden.
 * Así ventas y reportes (que trabajan por pedido) suman exacto por método.
 * Regresa [idPedido => ['efectivo' => monto, 'tarjeta' => monto, ...]].
 */
function repartirPago($ordenes, $lineas) {
    $reparto = [];
    $i = 0;
    $restanteLinea = count($lineas) ? aCentavos($lineas[0]['monto']) : 0;

    foreach ($ordenes as $o) {
        $falta = aCentavos($o['subtotal']);
        $reparto[$o['idPedido']] = [];

        while ($falta > 0 && $i < count($lineas)) {
            $toma = min($falta, $restanteLinea);
            if ($toma > 0) {
                $metodo = $lineas[$i]['metodo'];
                $reparto[$o['idPedido']][$metodo] = ($reparto[$o['idPedido']][$metodo] ?? 0) + $toma;
            }
            $falta -= $toma;
            $restanteLinea -= $toma;
            if ($restanteLinea <= 0) {
                $i++;
                $restanteLinea = $i < count($lineas) ? aCentavos($lineas[$i]['monto']) : 0;
            }
        }
    }

    // De centavos a pesos
    foreach ($reparto as $idPedido => $metodos) {
        foreach ($metodos as $metodo => $centavos) {
            $reparto[$idPedido][$metodo] = $centavos / 100;
        }
    }
    return $reparto;
}

/**
 * Bloquea la mesa y la cuenta (en ese orden, igual que registrarPedido.php para evitar
 * bloqueos cruzados) y regresa la cuenta si sigue abierta. Debe llamarse dentro de una transacción.
 * Lanza Exception con el mensaje para el usuario si no se puede.
 */
function bloquearCuentaAbierta($conn, $idCuenta, $idMesa) {
    $stmt = mysqli_prepare($conn, "SELECT numero FROM mesas WHERE idMesa = ? FOR UPDATE");
    mysqli_stmt_bind_param($stmt, 'i', $idMesa);
    mysqli_stmt_execute($stmt);
    if (!mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))) {
        throw new Exception('La mesa no existe.');
    }

    $stmt = mysqli_prepare($conn, "SELECT idCuenta, idMesa, estado FROM cuentas WHERE idCuenta = ? FOR UPDATE");
    mysqli_stmt_bind_param($stmt, 'i', $idCuenta);
    mysqli_stmt_execute($stmt);
    $cuenta = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if (!$cuenta || (int) $cuenta['idMesa'] !== $idMesa) {
        throw new Exception('La cuenta no existe.');
    }
    if ($cuenta['estado'] !== 'abierta') {
        throw new Exception('Esta cuenta ya está ' . $cuenta['estado'] . '. Vuelve al mapa de mesas.');
    }
    return $cuenta;
}

// Mesa de una cuenta. Se consulta ANTES de abrir la transacción: si se leyera dentro,
// la "foto" de la transacción se tomaría antes de bloquear y podrían no verse
// órdenes agregadas un instante antes del cobro.
function mesaDeCuenta($conn, $idCuenta) {
    $stmt = mysqli_prepare($conn, "SELECT idMesa FROM cuentas WHERE idCuenta = ?");
    mysqli_stmt_bind_param($stmt, 'i', $idCuenta);
    mysqli_stmt_execute($stmt);
    $fila = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    return $fila ? (int) $fila['idMesa'] : 0;
}
?>
