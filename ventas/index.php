<?php
session_start();
include '../conexion.php';

if (!isset($_SESSION['idUsuario']) || $_SESSION['rol'] !== 'admin') {
    header('Location: ../login.php');
    exit();
}

$hoy = date('Y-m-d');

// Fecha a consultar (por defecto hoy)
$fecha = $_GET['fecha'] ?? $hoy;
$seBusco = isset($_GET['fecha']);
$fechaInvalida = false;

// Validar formato y que no sea futura
$fechaObj = DateTime::createFromFormat('Y-m-d', $fecha);
if (!$fechaObj || $fechaObj->format('Y-m-d') !== $fecha || $fecha > $hoy) {
    $fechaInvalida = true;
    $fecha = $hoy;
}

$tipoLabels = ['local' => 'Local', 'llevar' => 'Para llevar', 'domicilio' => 'Domicilio'];
$pagoLabels = ['efectivo' => 'Efectivo', 'transferencia' => 'Transferencia', 'tarjeta' => 'Tarjeta', 'combinado' => 'Combinado'];

// Filtros opcionales (solo se aceptan valores conocidos)
$tipo = $_GET['tipo'] ?? '';
$metodo_pago = $_GET['metodo_pago'] ?? '';
if (!isset($tipoLabels[$tipo])) $tipo = '';
if (!isset($pagoLabels[$metodo_pago])) $metodo_pago = '';
$hayFiltros = $tipo !== '' || $metodo_pago !== '';

// Pedidos del día con los filtros elegidos
// Solo lo cobrado, por fecha de pago (las órdenes de mesa pendientes tienen fecha_pago NULL)
$condiciones = ['p.fecha_pago IS NOT NULL', 'DATE(p.fecha_pago) = ?'];
$params = [$fecha];
$tiposParam = 's';

if ($tipo !== '') {
    $condiciones[] = 'p.tipo = ?';
    $params[] = $tipo;
    $tiposParam .= 's';
}
if ($metodo_pago !== '') {
    $condiciones[] = 'p.metodo_pago = ?';
    $params[] = $metodo_pago;
    $tiposParam .= 's';
}

$sql = "SELECT p.idPedido, p.fechaRegistro, p.fecha_pago, p.tipo, p.nombre_cliente, p.metodo_pago, m.numero AS numero_mesa
        FROM pedidos p
        LEFT JOIN mesas m ON p.idMesa = m.idMesa
        WHERE " . implode(' AND ', $condiciones) . "
        ORDER BY p.fecha_pago DESC";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, $tiposParam, ...$params);
mysqli_stmt_execute($stmt);
$resultado = mysqli_stmt_get_result($stmt);

$ventas = [];
while ($p = mysqli_fetch_assoc($resultado)) {
    $ventas[] = $p;
}

$totalGeneral = 0;
$totalEfectivo = 0;
$totalTransferencia = 0;

if (!empty($ventas)) {
    $idsPedidos = array_map('intval', array_column($ventas, 'idPedido'));
    $idsTexto = implode(',', $idsPedidos);

    $resultItems = mysqli_query($conn, "
        SELECT dp.idDetalle, dp.idPedido, pl.nombre, dp.cantidad, dp.precio_unitario
        FROM detalle_pedido dp
        JOIN platillos pl ON dp.idPlatillo = pl.idPlatillo
        WHERE dp.idPedido IN ($idsTexto)
    ");

    $itemsPorPedido = [];
    $idsDetalle = [];
    while ($it = mysqli_fetch_assoc($resultItems)) {
        $itemsPorPedido[$it['idPedido']][] = $it;
        $idsDetalle[] = $it['idDetalle'];
    }

    $toppingsPorDetalle = [];
    if (!empty($idsDetalle)) {
        $idsDetTexto = implode(',', array_map('intval', $idsDetalle));
        $resultTops = mysqli_query($conn, "SELECT idDetalle, nombre_topping, precio_unitario FROM detalle_pedido_toppings WHERE idDetalle IN ($idsDetTexto)");
        while ($t = mysqli_fetch_assoc($resultTops)) {
            $toppingsPorDetalle[$t['idDetalle']][] = $t;
        }
    }

    foreach ($ventas as &$v) {
        $idP = $v['idPedido'];
        $itemsVenta = $itemsPorPedido[$idP] ?? [];
        $totalVenta = 0;
        $itemsDetalle = [];

        foreach ($itemsVenta as $item) {
            $toppingsItem = $toppingsPorDetalle[$item['idDetalle']] ?? [];
            $extraToppings = array_sum(array_column($toppingsItem, 'precio_unitario'));
            $precioUnitConToppings = $item['precio_unitario'] + $extraToppings;
            $subtotal = $precioUnitConToppings * $item['cantidad'];
            $totalVenta += $subtotal;

            $itemsDetalle[] = [
                'nombre' => $item['nombre'],
                'cantidad' => (int) $item['cantidad'],
                'precio_unitario' => (float) $item['precio_unitario'],
                'toppings' => array_map(function ($t) {
                    return ['nombre' => $t['nombre_topping'], 'precio' => (float) $t['precio_unitario']];
                }, $toppingsItem),
                'subtotal' => $subtotal
            ];
        }

        $v['total'] = $totalVenta;
        $v['items'] = $itemsDetalle;
        $totalGeneral += $totalVenta;
    }
    unset($v);

    // Pagos registrados por método (sirve para separar los combinados)
    $pagosPorPedido = [];
    $resultPagos = mysqli_query($conn, "SELECT idPedido, metodo_pago, monto FROM pedido_pagos WHERE idPedido IN ($idsTexto)");
    while ($pg = mysqli_fetch_assoc($resultPagos)) {
        $pagosPorPedido[$pg['idPedido']][] = $pg;
    }

    foreach ($ventas as $v) {
        $pagos = $pagosPorPedido[$v['idPedido']] ?? [];
        if (!empty($pagos)) {
            foreach ($pagos as $pg) {
                if ($pg['metodo_pago'] === 'efectivo') $totalEfectivo += $pg['monto'];
                if ($pg['metodo_pago'] === 'transferencia') $totalTransferencia += $pg['monto'];
            }
        } else {
            // Pedidos sin detalle de pago: se usa el método del pedido
            if ($v['metodo_pago'] === 'efectivo') $totalEfectivo += $v['total'];
            if ($v['metodo_pago'] === 'transferencia') $totalTransferencia += $v['total'];
        }
    }
}

$cantidadVentas = count($ventas);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ukiyo | Ventas</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
    <link rel="stylesheet" href="../estilos.css">
</head>
<body>

<nav class="navbar-ukiyo">
    <a class="navbar-brand-ukiyo" href="../index.php">
        <div class="brand-icon"><img src="../assets/logo.png" alt="Ukiyo" style="width:36px; height:36px; object-fit:contain;"></div>
        <div class="brand-text">
            <span class="brand-name">UKIYO</span>
            <span class="brand-sub">Restaurante Japonés</span>
        </div>
    </a>
    <div class="nav-right">
        <div class="usuario-badge">
            <div class="avatar"><?php echo strtoupper(substr($_SESSION['nombre'], 0, 1)); ?></div>
            <span class="d-none d-md-inline"><?php echo $_SESSION['nombre']; ?></span>
        </div>
        <a href="../cerrarSesion.php" class="btn-salir"><i class="bi bi-box-arrow-right"></i> Salir</a>
    </div>
</nav>

<div class="inner-content">
    <div class="section-header">
        <a href="../index.php" class="btn-back"><i class="bi bi-arrow-left"></i> Inicio</a>
        <span class="section-title">Ventas</span>
    </div>
    <div class="divider-rojo"></div>

    <!-- Filtro por fecha -->
    <div class="card-ukiyo">
        <div class="card-header-ukiyo"><i class="bi bi-funnel"></i> Filtros</div>
        <div class="card-body-ukiyo">
            <form method="GET" id="formFecha" class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label">Fecha</label>
                    <input type="date" name="fecha" id="inputFecha" class="form-control" max="<?php echo $hoy; ?>" value="<?php echo htmlspecialchars($fecha); ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Tipo de pedido</label>
                    <select name="tipo" class="form-select filtro-auto">
                        <option value="">Todos</option>
                        <?php foreach ($tipoLabels as $val => $lbl): ?>
                        <option value="<?php echo $val; ?>" <?php echo $tipo === $val ? 'selected' : ''; ?>><?php echo $lbl; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Método de pago</label>
                    <select name="metodo_pago" class="form-select filtro-auto">
                        <option value="">Todos</option>
                        <?php foreach ($pagoLabels as $val => $lbl): ?>
                        <option value="<?php echo $val; ?>" <?php echo $metodo_pago === $val ? 'selected' : ''; ?>><?php echo $lbl; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn-ukiyo"><i class="bi bi-search"></i> Buscar</button>
                    <?php if ($hayFiltros): ?>
                    <a href="?fecha=<?php echo htmlspecialchars($fecha); ?>" class="btn-outline-ukiyo" title="Quitar filtros"><i class="bi bi-x-lg"></i></a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <!-- Resumen del día -->
    <div class="reporte-resumen">
        <div class="reporte-card">
            <div class="reporte-icon"><i class="bi bi-cash-stack"></i></div>
            <div>
                <div class="reporte-val">$<?php echo number_format($totalGeneral, 2); ?></div>
                <div class="reporte-lbl">Total vendido</div>
            </div>
        </div>
        <div class="reporte-card">
            <div class="reporte-icon"><i class="bi bi-receipt"></i></div>
            <div>
                <div class="reporte-val"><?php echo $cantidadVentas; ?></div>
                <div class="reporte-lbl">Número de pedidos</div>
            </div>
        </div>
        <div class="reporte-card">
            <div class="reporte-icon"><i class="bi bi-wallet2"></i></div>
            <div>
                <div class="reporte-val">$<?php echo number_format($totalEfectivo, 2); ?></div>
                <div class="reporte-lbl">Total en efectivo</div>
            </div>
        </div>
        <div class="reporte-card">
            <div class="reporte-icon"><i class="bi bi-bank"></i></div>
            <div>
                <div class="reporte-val">$<?php echo number_format($totalTransferencia, 2); ?></div>
                <div class="reporte-lbl">Total en transferencia</div>
            </div>
        </div>
    </div>

    <!-- Ventas del día -->
    <div class="card-ukiyo">
        <div class="card-header-ukiyo"><i class="bi bi-list-ul"></i> Ventas del <?php echo date('d/m/Y', strtotime($fecha)); ?></div>
        <div class="card-body-ukiyo">
            <div class="table-responsive">
                <table class="table table-hover mb-0" id="tablaVentas">
                    <thead>
                        <tr>
                            <th>Folio</th>
                            <th>Fecha y hora</th>
                            <th>Cliente / Mesa</th>
                            <th>Tipo</th>
                            <th>Método de pago</th>
                            <th>Total</th>
                            <th>Detalle</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($ventas)): ?>
                        <tr><td colspan="7" class="text-center text-muted">No hay ventas registradas este día.</td></tr>
                        <?php else: ?>
                        <?php foreach ($ventas as $v): ?>
                        <?php
                            $folio = 'UK-' . str_pad($v['idPedido'], 4, '0', STR_PAD_LEFT);
                            $identificador = ($v['tipo'] === 'local' && $v['numero_mesa']) ? 'Mesa ' . $v['numero_mesa'] : ($v['nombre_cliente'] ?: 'Local');
                            $pago = $pagoLabels[$v['metodo_pago']] ?? $v['metodo_pago'];
                            $ventaJson = htmlspecialchars(json_encode([
                                'folio' => $folio,
                                'fecha' => date('d/m/Y H:i', strtotime($v['fecha_pago'])),
                                'identificador' => $identificador,
                                'tipo' => $tipoLabels[$v['tipo']] ?? $v['tipo'],
                                'pago' => $pago,
                                'total' => $v['total'],
                                'items' => $v['items']
                            ]), ENT_QUOTES, 'UTF-8');
                        ?>
                        <tr>
                            <td class="fw-bold"><?php echo $folio; ?></td>
                            <td><?php echo date('d/m/Y H:i', strtotime($v['fecha_pago'])); ?></td>
                            <td><?php echo htmlspecialchars($identificador); ?></td>
                            <td><?php echo $tipoLabels[$v['tipo']] ?? $v['tipo']; ?></td>
                            <td><?php echo $pago; ?></td>
                            <td class="fw-bold">$<?php echo number_format($v['total'], 2); ?></td>
                            <td>
                                <button class="btn-accion btn-editar" title="Ver detalle" onclick='verDetalleVenta(<?php echo $ventaJson; ?>)'>
                                    <i class="bi bi-eye"></i>
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Modal detalle de venta -->
<div class="modal fade" id="modalDetalleVenta" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content" style="border-radius:10px; overflow:hidden;">
            <div class="card-header-ukiyo">
                <i class="bi bi-receipt"></i> <span id="dvFolio">Venta</span>
                <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3 mb-3">
                    <div class="col-md-3"><div class="form-label mb-1">Fecha</div><div id="dvFecha" class="fw-bold"></div></div>
                    <div class="col-md-3"><div class="form-label mb-1">Cliente / Mesa</div><div id="dvIdentificador" class="fw-bold"></div></div>
                    <div class="col-md-3"><div class="form-label mb-1">Tipo</div><div id="dvTipo" class="fw-bold"></div></div>
                    <div class="col-md-3"><div class="form-label mb-1">Pago</div><div id="dvPago" class="fw-bold"></div></div>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Platillo</th>
                                <th>Cant.</th>
                                <th>Precio unit.</th>
                                <th>Subtotal</th>
                            </tr>
                        </thead>
                        <tbody id="dvItemsBody"></tbody>
                    </table>
                </div>
                <div class="d-flex justify-content-end mt-3">
                    <div style="font-size:16px;">Total: <span id="dvTotal" class="fw-bold" style="color:var(--rojo);"></span></div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
const HOY = '<?php echo $hoy; ?>';

$(document).ready(function() {
    // DataTables solo si hay ventas (evita error con la fila vacía)
    <?php if (!empty($ventas)): ?>
    $('#tablaVentas').DataTable({
        language: { url: 'https://cdn.datatables.net/plug-ins/1.13.6/i18n/es-ES.json' },
        pageLength: 10,
        order: []
    });
    <?php endif; ?>

    // Avisos según la validación hecha en PHP
    <?php if ($fechaInvalida): ?>
    Swal.fire({ icon: 'error', title: 'Fecha inválida', text: 'La fecha seleccionada no es válida' });
    <?php elseif ($seBusco && empty($ventas) && $hayFiltros): ?>
    Swal.fire({ icon: 'info', title: 'Sin ventas', text: 'No se encontraron ventas con los filtros seleccionados' });
    <?php elseif ($seBusco && empty($ventas)): ?>
    Swal.fire({ icon: 'info', title: 'Sin ventas', text: 'No se encontraron ventas para el día seleccionado' });
    <?php endif; ?>
});

// Valida que la fecha exista y no sea futura
function fechaValida(fecha) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(fecha)) return false;
    const d = new Date(fecha + 'T00:00:00');
    if (isNaN(d.getTime())) return false;
    return fecha <= HOY;
}

// Validar antes de enviar
document.getElementById('formFecha').addEventListener('submit', function(e) {
    const fecha = document.getElementById('inputFecha').value;
    if (!fechaValida(fecha)) {
        e.preventDefault();
        Swal.fire({ icon: 'error', title: 'Fecha inválida', text: 'La fecha seleccionada no es válida' });
    }
});

// Buscar al cambiar la fecha o un filtro
document.querySelectorAll('#inputFecha, .filtro-auto').forEach(function(campo) {
    campo.addEventListener('change', function() {
        document.getElementById('formFecha').requestSubmit();
    });
});

let modalDetalleVenta;
document.addEventListener('DOMContentLoaded', function() {
    modalDetalleVenta = new bootstrap.Modal(document.getElementById('modalDetalleVenta'));
});

function verDetalleVenta(venta) {
    document.getElementById('dvFolio').textContent = venta.folio;
    document.getElementById('dvFecha').textContent = venta.fecha;
    document.getElementById('dvIdentificador').textContent = venta.identificador;
    document.getElementById('dvTipo').textContent = venta.tipo;
    document.getElementById('dvPago').textContent = venta.pago;
    document.getElementById('dvTotal').textContent = '$' + parseFloat(venta.total).toFixed(2);

    let html = '';
    venta.items.forEach(item => {
        let toppingsHtml = '';
        if (item.toppings && item.toppings.length > 0) {
            const nombres = item.toppings.map(t => t.nombre).join(', ');
            toppingsHtml = `<div style="font-size:11px; color:#999;">+ ${nombres}</div>`;
        }
        html += `
        <tr>
            <td>${item.nombre}${toppingsHtml}</td>
            <td>${item.cantidad}</td>
            <td>$${parseFloat(item.precio_unitario).toFixed(2)}</td>
            <td class="fw-bold">$${parseFloat(item.subtotal).toFixed(2)}</td>
        </tr>`;
    });
    document.getElementById('dvItemsBody').innerHTML = html || '<tr><td colspan="4" class="text-center text-muted">Sin platillos registrados.</td></tr>';

    modalDetalleVenta.show();
}
</script>
</body>
</html>
