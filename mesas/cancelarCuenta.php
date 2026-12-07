<?php
// Cancelar una cuenta completa. Solo el admin, con motivo obligatorio.
// Sus órdenes no cuentan como venta (quedan sin fecha de pago) y la mesa se libera.
// Por defecto NO se devuelve inventario (la comida ya se preparó); es opcional.
session_start();
header('Content-Type: application/json');
include '../conexion.php';
include '../cuentas_funciones.php';

if (!isset($_SESSION['idUsuario']) || $_SESSION['rol'] !== 'admin') {
    echo json_encode(['success' => false, 'mensaje' => 'Solo el administrador puede cancelar cuentas.']);
    exit();
}

$idCuenta = intval($_POST['idCuenta'] ?? 0);
$motivo   = trim($_POST['motivo'] ?? '');
$devolver = ($_POST['devolver'] ?? '') === '1';

if ($motivo === '') {
    echo json_encode(['success' => false, 'mensaje' => 'Escribe el motivo de la cancelación.']);
    exit();
}
if (mb_strlen($motivo) > 255) {
    echo json_encode(['success' => false, 'mensaje' => 'El motivo no debe pasar de 255 caracteres.']);
    exit();
}

$idMesa = $idCuenta > 0 ? mesaDeCuenta($conn, $idCuenta) : 0;
if ($idMesa === 0) {
    echo json_encode(['success' => false, 'mensaje' => 'La cuenta no existe.']);
    exit();
}

mysqli_begin_transaction($conn);

try {
    // Mesa -> cuenta, igual que al agregar órdenes y al cobrar
    bloquearCuentaAbierta($conn, $idCuenta, $idMesa);

    $devueltos = [];
    if ($devolver) {
        // Ingredientes de platillos y toppings de todas las órdenes de la cuenta.
        // Se calcula con las recetas ACTUALES: si una receta cambió después de pedir,
        // lo devuelto puede no coincidir exactamente con lo que se descontó.
        $sql = "SELECT r.idIngrediente, SUM(r.cantidad * dp.cantidad) AS cant
                FROM detalle_pedido dp
                JOIN pedidos p ON p.idPedido = dp.idPedido
                JOIN recetas r ON r.idPlatillo = dp.idPlatillo
                WHERE p.idCuenta = ?
                GROUP BY r.idIngrediente
                UNION ALL
                SELECT ti.idIngrediente, SUM(ti.cantidad * dp.cantidad) AS cant
                FROM detalle_pedido_toppings dpt
                JOIN detalle_pedido dp ON dp.idDetalle = dpt.idDetalle
                JOIN pedidos p ON p.idPedido = dp.idPedido
                JOIN topping_ingredientes ti ON ti.idTopping = dpt.idTopping
                WHERE p.idCuenta = ?
                GROUP BY ti.idIngrediente";
        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, 'ii', $idCuenta, $idCuenta);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);

        $porIngrediente = [];
        while ($f = mysqli_fetch_assoc($res)) {
            $porIngrediente[$f['idIngrediente']] = ($porIngrediente[$f['idIngrediente']] ?? 0) + (float) $f['cant'];
        }

        $stmtU = mysqli_prepare($conn, "UPDATE inventario SET cantidad = cantidad + ? WHERE idInventario = ?");
        $stmtN = mysqli_prepare($conn, "SELECT nombre, unidad FROM inventario WHERE idInventario = ?");
        foreach ($porIngrediente as $idIng => $cant) {
            mysqli_stmt_bind_param($stmtU, 'di', $cant, $idIng);
            if (!mysqli_stmt_execute($stmtU)) {
                throw new Exception('Error al devolver inventario.');
            }
            mysqli_stmt_bind_param($stmtN, 'i', $idIng);
            mysqli_stmt_execute($stmtN);
            $ing = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtN));
            if ($ing) {
                $devueltos[] = $ing['nombre'] . ' (+' . round($cant, 3) . ' ' . $ing['unidad'] . ')';
            }
        }
    }

    // Cancelar: al dejar de estar 'abierta' la mesa se libera
    $idAdmin = $_SESSION['idUsuario'];
    $stmtC = mysqli_prepare($conn, "UPDATE cuentas SET estado = 'cancelada', idUsuarioCierre = ?, fechaCierre = NOW(),
                                    motivo_cancelacion = ? WHERE idCuenta = ?");
    mysqli_stmt_bind_param($stmtC, 'isi', $idAdmin, $motivo, $idCuenta);
    if (!mysqli_stmt_execute($stmtC)) {
        throw new Exception('Error al cancelar la cuenta.');
    }

    mysqli_commit($conn);
    echo json_encode(['success' => true, 'devueltos' => $devueltos]);

} catch (Exception $e) {
    mysqli_rollback($conn);
    echo json_encode(['success' => false, 'mensaje' => $e->getMessage()]);
}
?>
