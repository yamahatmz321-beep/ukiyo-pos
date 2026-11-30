<?php
session_start();
header('Content-Type: application/json');
include 'conexion.php';

// Verificar sesión activa
if (!isset($_SESSION['idUsuario'])) {
    echo json_encode(['success' => false, 'mensaje' => 'Sin sesión activa']);
    exit();
}

// Leer JSON del body
$datos = json_decode(file_get_contents('php://input'), true);

if (!$datos) {
    echo json_encode(['success' => false, 'mensaje' => 'Datos inválidos']);
    exit();
}

$tipo        = $datos['tipo'] ?? '';
$nombre      = $datos['nombre_cliente'] ?? '';
$direccion   = $datos['direccion'] ?? '';
$telefono    = $datos['telefono'] ?? '';
$metodo_pago = $datos['metodo_pago'] ?? 'efectivo';
$carrito     = $datos['carrito'] ?? [];
$id_usuario  = $_SESSION['idUsuario']; // tomado de la sesión, no del POST
$id_mesa     = !empty($datos['id_mesa']) ? intval($datos['id_mesa']) : null;

$monto_recibido   = isset($datos['monto_recibido']) && $datos['monto_recibido'] !== '' ? floatval($datos['monto_recibido']) : null;
$cambio           = isset($datos['cambio']) ? floatval($datos['cambio']) : null;
$pagosCombinado   = $datos['pagos'] ?? [];
$metodosValidos   = ['efectivo', 'transferencia', 'tarjeta', 'combinado'];

if (empty($tipo) || empty($carrito)) {
    echo json_encode(['success' => false, 'mensaje' => 'Faltan datos del pedido']);
    exit();
}

if (!in_array($metodo_pago, $metodosValidos)) {
    echo json_encode(['success' => false, 'mensaje' => 'Método de pago no válido']);
    exit();
}

// Calcular el total real del pedido (platillos + toppings) para validar el pago
// Los precios se toman de la base; si no coinciden con el ticket, no se cobra
$totalCalculado = 0;
foreach ($carrito as $i => $item) {
    $cantidadItem = intval($item['cantidad'] ?? 0);
    if ($cantidadItem < 1) {
        echo json_encode(['success' => false, 'mensaje' => 'La cantidad de cada platillo debe ser al menos 1.']);
        exit();
    }

    $idBuscado = intval($item['id'] ?? 0);
    $stmtP = mysqli_prepare($conn, "SELECT nombre, precio FROM platillos WHERE idPlatillo = ?");
    mysqli_stmt_bind_param($stmtP, 'i', $idBuscado);
    mysqli_stmt_execute($stmtP);
    $plat = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtP));
    if (!$plat) {
        echo json_encode(['success' => false, 'mensaje' => 'Platillo no encontrado: ' . ($item['nombre'] ?? '')]);
        exit();
    }
    if (abs(floatval($item['precio'] ?? 0) - $plat['precio']) > 0.001) {
        echo json_encode(['success' => false, 'mensaje' => 'El precio de ' . $plat['nombre'] . ' cambió. Recarga la página y vuelve a capturar el pedido.']);
        exit();
    }
    $carrito[$i]['precio'] = floatval($plat['precio']);

    $extra = 0;
    if (!empty($item['toppings'])) {
        foreach ($item['toppings'] as $j => $top) {
            $idBuscado = intval($top['id'] ?? 0);
            $stmtP = mysqli_prepare($conn, "SELECT nombre, precio FROM toppings WHERE idTopping = ?");
            mysqli_stmt_bind_param($stmtP, 'i', $idBuscado);
            mysqli_stmt_execute($stmtP);
            $topping = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtP));
            if (!$topping) {
                echo json_encode(['success' => false, 'mensaje' => 'Topping no encontrado: ' . ($top['nombre'] ?? '')]);
                exit();
            }
            if (abs(floatval($top['precio'] ?? 0) - $topping['precio']) > 0.001) {
                echo json_encode(['success' => false, 'mensaje' => 'El precio de ' . $topping['nombre'] . ' cambió. Recarga la página y vuelve a capturar el pedido.']);
                exit();
            }
            $carrito[$i]['toppings'][$j]['nombre'] = $topping['nombre'];
            $carrito[$i]['toppings'][$j]['precio'] = floatval($topping['precio']);
            $extra += floatval($topping['precio']);
        }
    }
    $totalCalculado += (floatval($plat['precio']) + $extra) * $cantidadItem;
}
$totalCalculado = round($totalCalculado, 2);

if ($metodo_pago === 'efectivo') {
    if ($monto_recibido === null || $monto_recibido < $totalCalculado - 0.01) {
        echo json_encode(['success' => false, 'mensaje' => 'El monto recibido debe cubrir el total del pedido.']);
        exit();
    }
    $cambio = round($monto_recibido - $totalCalculado, 2);
} elseif ($metodo_pago === 'combinado') {
    if (empty($pagosCombinado)) {
        echo json_encode(['success' => false, 'mensaje' => 'Agrega al menos un método de pago para el pago combinado.']);
        exit();
    }
    $sumaPagos = 0;
    foreach ($pagosCombinado as $p) {
        if (!in_array($p['metodo'] ?? '', ['efectivo', 'transferencia', 'tarjeta'])) {
            echo json_encode(['success' => false, 'mensaje' => 'Uno de los métodos del pago combinado no es válido.']);
            exit();
        }
        $sumaPagos += floatval($p['monto'] ?? 0);
    }
    $sumaPagos = round($sumaPagos, 2);
    if (abs($sumaPagos - $totalCalculado) > 0.01) {
        echo json_encode(['success' => false, 'mensaje' => 'La suma de los pagos ($' . number_format($sumaPagos, 2) . ') no coincide con el total ($' . number_format($totalCalculado, 2) . ').']);
        exit();
    }
}

mysqli_begin_transaction($conn);

try {
    // Validar inventario: sumar lo que necesita todo el carrito por ingrediente
    $necesario = [];
    foreach ($carrito as $item) {
        $idPlatilloItem = intval($item['id']);
        $stmtR = mysqli_prepare($conn, "SELECT idIngrediente, cantidad FROM recetas WHERE idPlatillo = ?");
        mysqli_stmt_bind_param($stmtR, 'i', $idPlatilloItem);
        mysqli_stmt_execute($stmtR);
        $resR = mysqli_stmt_get_result($stmtR);
        while ($rec = mysqli_fetch_assoc($resR)) {
            $idIng = $rec['idIngrediente'];
            $necesario[$idIng] = ($necesario[$idIng] ?? 0) + $rec['cantidad'] * intval($item['cantidad']);
        }

        // Ingredientes de los toppings elegidos (van por cada platillo)
        if (!empty($item['toppings'])) {
            foreach ($item['toppings'] as $top) {
                $idToppingItem = intval($top['id']);
                $stmtR = mysqli_prepare($conn, "SELECT idIngrediente, cantidad FROM topping_ingredientes WHERE idTopping = ?");
                mysqli_stmt_bind_param($stmtR, 'i', $idToppingItem);
                mysqli_stmt_execute($stmtR);
                $resR = mysqli_stmt_get_result($stmtR);
                while ($rec = mysqli_fetch_assoc($resR)) {
                    $idIng = $rec['idIngrediente'];
                    $necesario[$idIng] = ($necesario[$idIng] ?? 0) + $rec['cantidad'] * intval($item['cantidad']);
                }
            }
        }
    }

    // Comparar contra el stock (FOR UPDATE bloquea la fila hasta terminar la venta)
    $faltantes = [];
    foreach ($necesario as $idIng => $cantNecesaria) {
        $stmtI = mysqli_prepare($conn, "SELECT nombre, cantidad, unidad FROM inventario WHERE idInventario = ? FOR UPDATE");
        mysqli_stmt_bind_param($stmtI, 'i', $idIng);
        mysqli_stmt_execute($stmtI);
        $ing = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtI));

        if ($ing && $ing['cantidad'] < $cantNecesaria) {
            $faltantes[] = $ing['nombre'] . ' (se necesitan ' . floatval($cantNecesaria) . ' ' . $ing['unidad'] . ', hay ' . floatval($ing['cantidad']) . ')';
        }
    }

    if (!empty($faltantes)) {
        throw new Exception('No hay suficientes ingredientes: ' . implode('; ', $faltantes));
    }

    // Insertar pedido; idMesa solo si es pedido local
    if ($id_mesa !== null) {
        $sql = "INSERT INTO pedidos (tipo, nombre_cliente, direccion, telefono, metodo_pago, idUsuario, idMesa) VALUES (?, ?, ?, ?, ?, ?, ?)";
        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, 'sssssii', $tipo, $nombre, $direccion, $telefono, $metodo_pago, $id_usuario, $id_mesa);
    } else {
        $sql = "INSERT INTO pedidos (tipo, nombre_cliente, direccion, telefono, metodo_pago, idUsuario) VALUES (?, ?, ?, ?, ?, ?)";
        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, 'sssssi', $tipo, $nombre, $direccion, $telefono, $metodo_pago, $id_usuario);
    }

    if (!mysqli_stmt_execute($stmt)) {
        throw new Exception('Error al insertar pedido');
    }

    $idPedido = mysqli_insert_id($conn);

    foreach ($carrito as $item) {
        $idPlatillo      = intval($item['id']);
        $cantidad        = intval($item['cantidad']);
        $precio_unitario = floatval($item['precio']);

        $sqlDet = "INSERT INTO detalle_pedido (idPedido, idPlatillo, cantidad, precio_unitario) VALUES (?, ?, ?, ?)";
        $stmtD  = mysqli_prepare($conn, $sqlDet);
        mysqli_stmt_bind_param($stmtD, 'iiid', $idPedido, $idPlatillo, $cantidad, $precio_unitario);

        if (!mysqli_stmt_execute($stmtD)) {
            throw new Exception('Error al insertar detalle del pedido');
        }

        $idDetalle = mysqli_insert_id($conn);

        // Insertar toppings si el platillo los tiene
        if (!empty($item['toppings'])) {
            foreach ($item['toppings'] as $topping) {
                $idTopping     = intval($topping['id']);
                $nombreTopping = $topping['nombre'];
                $precioTopping = floatval($topping['precio']);

                $sqlTop = "INSERT INTO detalle_pedido_toppings (idDetalle, idTopping, nombre_topping, precio_unitario) VALUES (?, ?, ?, ?)";
                $stmtT  = mysqli_prepare($conn, $sqlTop);
                mysqli_stmt_bind_param($stmtT, 'iisd', $idDetalle, $idTopping, $nombreTopping, $precioTopping);

                if (!mysqli_stmt_execute($stmtT)) {
                    throw new Exception('Error al insertar topping');
                }
            }
        }
    }

    // Descontar del inventario los ingredientes de platillos y toppings
    foreach ($necesario as $idIng => $descuento) {
        $stmtU = mysqli_prepare($conn, "UPDATE inventario SET cantidad = cantidad - ? WHERE idInventario = ?");
        mysqli_stmt_bind_param($stmtU, 'di', $descuento, $idIng);

        if (!mysqli_stmt_execute($stmtU)) {
            throw new Exception('Error al descontar inventario');
        }
    }

    // Registrar el detalle de pagos (uno o varios si es combinado)
    $sqlPago = "INSERT INTO pedido_pagos (idPedido, metodo_pago, monto, monto_recibido, cambio) VALUES (?, ?, ?, ?, ?)";

    if ($metodo_pago === 'combinado') {
        foreach ($pagosCombinado as $p) {
            $metodoLinea   = $p['metodo'];
            $montoLinea    = round(floatval($p['monto'] ?? 0), 2);
            $recibidoLinea = isset($p['monto_recibido']) && $p['monto_recibido'] !== '' ? floatval($p['monto_recibido']) : null;
            $cambioLinea   = isset($p['cambio']) && $p['cambio'] !== '' ? floatval($p['cambio']) : null;

            $stmtPago = mysqli_prepare($conn, $sqlPago);
            mysqli_stmt_bind_param($stmtPago, 'isddd', $idPedido, $metodoLinea, $montoLinea, $recibidoLinea, $cambioLinea);

            if (!mysqli_stmt_execute($stmtPago)) {
                throw new Exception('Error al guardar el detalle de pago');
            }
        }
    } else {
        $recibidoFinal = $metodo_pago === 'efectivo' ? $monto_recibido : null;
        $cambioFinal   = $metodo_pago === 'efectivo' ? $cambio : null;

        $stmtPago = mysqli_prepare($conn, $sqlPago);
        mysqli_stmt_bind_param($stmtPago, 'isddd', $idPedido, $metodo_pago, $totalCalculado, $recibidoFinal, $cambioFinal);

        if (!mysqli_stmt_execute($stmtPago)) {
            throw new Exception('Error al guardar el detalle de pago');
        }
    }

    mysqli_commit($conn);

    // Ingredientes usados que quedaron en stock bajo
    $stockBajo = [];
    if (!empty($necesario)) {
        $idsIng = implode(',', array_map('intval', array_keys($necesario)));
        $resBajo = mysqli_query($conn, "SELECT nombre FROM inventario WHERE idInventario IN ($idsIng) AND cantidad <= stock_minimo ORDER BY nombre");
        while ($b = mysqli_fetch_assoc($resBajo)) {
            $stockBajo[] = $b['nombre'];
        }
    }

    echo json_encode(['success' => true, 'idPedido' => $idPedido, 'stock_bajo' => $stockBajo]);

} catch (Exception $e) {
    mysqli_rollback($conn);
    echo json_encode(['success' => false, 'mensaje' => $e->getMessage()]);
}
?>
