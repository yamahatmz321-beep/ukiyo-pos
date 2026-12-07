<?php
session_start();
include '../conexion.php';
if (!isset($_SESSION['idUsuario']) || $_SESSION['rol'] !== 'admin') { header('Location: ../login.php'); exit(); }

$mensaje = '';
$tipo_mensaje = '';

// Agregar nueva mesa
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $numero    = intval($_POST['numero'] ?? 0);
    $capacidad = intval($_POST['capacidad'] ?? 0);

    if ($numero <= 0 || $capacidad <= 0) {
        $mensaje = 'Número y capacidad son obligatorios y deben ser mayores a 0.';
        $tipo_mensaje = 'danger';
    } else {
        $stmt = mysqli_prepare($conn, "INSERT INTO mesas (numero, capacidad) VALUES (?, ?)");
        mysqli_stmt_bind_param($stmt, 'ii', $numero, $capacidad);
        if (mysqli_stmt_execute($stmt)) {
            header('Location: index.php?exito=1');
            exit();
        } else {
            $mensaje = 'Error: ese número de mesa ya existe.';
            $tipo_mensaje = 'danger';
        }
    }
}

$exito = $_GET['exito'] ?? 0;
$mesas = mysqli_query($conn, "SELECT * FROM mesas ORDER BY numero ASC");

// Cuentas abiertas (el admin puede cancelarlas con motivo)
include '../cuentas_funciones.php';
$cuentasAbiertas = [];
$resC = mysqli_query($conn, "SELECT c.idCuenta, c.fechaApertura, u.nombre AS empleado
                             FROM cuentas c JOIN usuarios u ON u.idUsuario = c.idUsuarioApertura
                             WHERE c.estado = 'abierta' ORDER BY c.fechaApertura");
while ($c = mysqli_fetch_assoc($resC)) {
    $detalle = detalleCuenta($conn, (int) $c['idCuenta']);
    $detalle['empleado'] = $c['empleado'];
    $cuentasAbiertas[] = $detalle;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ukiyo | Mesas</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../estilos.css">
</head>
<body>

<nav class="navbar-ukiyo">
    <a class="navbar-brand-ukiyo" href="../index.php">
        <div class="brand-icon"><img src="../assets/logo.png" alt="Ukiyo" style="width:36px; height:36px; object-fit:contain;"></div>
        <div class="brand-text"><span class="brand-name">UKIYO</span><span class="brand-sub">Restaurante Japonés</span></div>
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
        <span class="section-title">Mesas</span>
    </div>
    <div class="divider-rojo"></div>

    <?php if ($exito == 1): ?>
    <div class="alert alert-success mb-3"><i class="bi bi-check-circle"></i> Mesa registrada correctamente.</div>
    <?php endif; ?>
    <?php if ($mensaje): ?>
    <div class="alert alert-<?php echo $tipo_mensaje; ?> mb-3"><?php echo $mensaje; ?></div>
    <?php endif; ?>

    <div class="row g-4">

        <!-- Formulario nueva mesa -->
        <div class="col-md-4">
            <div class="card-ukiyo">
                <div class="card-header-ukiyo"><i class="bi bi-plus-circle"></i> Agregar mesa</div>
                <div class="card-body-ukiyo">
                    <form method="POST">
                        <div class="row g-3">
                            <div class="col-6">
                                <label class="form-label">Número de mesa</label>
                                <input type="number" name="numero" class="form-control" min="1" placeholder="Ej: 6" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label">Capacidad</label>
                                <input type="number" name="capacidad" class="form-control" min="1" placeholder="Ej: 4" required>
                            </div>
                            <div class="col-12">
                                <button type="submit" class="btn-ukiyo w-100"><i class="bi bi-plus-lg"></i> Agregar mesa</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Tabla de mesas -->
        <div class="col-md-8">
            <div class="card-ukiyo">
                <div class="card-header-ukiyo"><i class="bi bi-table"></i> Mesas registradas</div>
                <div class="card-body-ukiyo">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Mesa</th>
                                    <th>Capacidad (personas)</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($m = mysqli_fetch_assoc($mesas)): ?>
                                <tr>
                                    <td style="font-size:16px; font-weight:700;">Mesa <?php echo $m['numero']; ?></td>
                                    <td>
                                        <div style="display:flex; align-items:center; gap:8px;">
                                            <input type="number" min="1"
                                                   class="form-control form-control-sm"
                                                   style="width:80px;"
                                                   id="cap_<?php echo $m['idMesa']; ?>"
                                                   value="<?php echo $m['capacidad']; ?>">
                                            <button class="btn-accion"
                                                    style="padding:4px 10px;"
                                                    onclick="guardarCapacidad(<?php echo $m['idMesa']; ?>)"
                                                    title="Guardar">
                                                <i class="bi bi-check-lg"></i>
                                            </button>
                                        </div>
                                    </td>
                                    <td>
                                        <button class="btn-accion btn-eliminar"
                                                onclick="eliminar(<?php echo $m['idMesa']; ?>, <?php echo $m['numero']; ?>)">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Cuentas abiertas: solo el admin puede cancelarlas -->
        <div class="col-12">
            <div class="card-ukiyo">
                <div class="card-header-ukiyo"><i class="bi bi-receipt"></i> Cuentas abiertas (<?php echo count($cuentasAbiertas); ?>)</div>
                <div class="card-body-ukiyo">
                    <?php if (empty($cuentasAbiertas)): ?>
                    <p class="mb-0" style="color:#aaa;">No hay mesas con cuenta abierta.</p>
                    <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Mesa</th>
                                    <th>Abierta desde</th>
                                    <th>Abrió</th>
                                    <th>Órdenes</th>
                                    <th>Total pendiente</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($cuentasAbiertas as $c): ?>
                                <tr>
                                    <td style="font-weight:700;">Mesa <?php echo $c['numero']; ?></td>
                                    <td><?php echo date('d/m/Y H:i', strtotime($c['fechaApertura'])); ?></td>
                                    <td><?php echo htmlspecialchars($c['empleado']); ?></td>
                                    <td><?php echo count($c['ordenes']); ?></td>
                                    <td>$<?php echo number_format($c['total'], 2); ?></td>
                                    <td>
                                        <button class="btn-accion btn-eliminar" title="Cancelar cuenta"
                                                onclick="cancelarCuenta(<?php echo $c['idCuenta']; ?>, <?php echo $c['numero']; ?>, '<?php echo number_format($c['total'], 2); ?>')">
                                            <i class="bi bi-x-circle"></i> Cancelar
                                        </button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.min.js"></script>
<script>
function guardarCapacidad(idMesa) {
    const capacidad = parseInt($('#cap_' + idMesa).val()) || 0;
    if (capacidad <= 0) {
        Swal.fire({ icon: 'warning', title: 'Capacidad inválida', confirmButtonColor: '#C0392B' });
        return;
    }
    $.ajax({
        type: 'POST',
        url: 'actualizar.php',
        data: { idMesa: idMesa, capacidad: capacidad },
        dataType: 'json',
        success: function(r) {
            if (r.success) {
                Swal.fire({ icon: 'success', title: 'Guardado', timer: 1000, showConfirmButton: false, toast: true, position: 'top-end' });
            } else {
                Swal.fire({ icon: 'error', title: 'Error', text: r.mensaje, confirmButtonColor: '#C0392B' });
            }
        }
    });
}

// Cancelar una cuenta abierta: motivo obligatorio; devolver inventario es opcional (desmarcado)
function cancelarCuenta(idCuenta, numero, total) {
    Swal.fire({
        title: 'Cancelar cuenta de Mesa ' + numero,
        html: '<p style="font-size:14px;">Total pendiente: <b>$' + total + '</b>. Las órdenes no contarán como venta y la mesa quedará libre.</p>'
            + '<textarea id="motivoCancelacion" class="form-control" rows="3" maxlength="255" placeholder="Motivo de la cancelación (obligatorio)"></textarea>'
            + '<div class="form-check text-start mt-3">'
            + '  <input class="form-check-input" type="checkbox" id="devolverInventario">'
            + '  <label class="form-check-label" for="devolverInventario">Devolver ingredientes al inventario</label>'
            + '  <div style="font-size:12px; color:#888;">Solo si los platillos no se prepararon. Se calcula con las recetas actuales.</div>'
            + '</div>',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#C0392B',
        cancelButtonColor: '#555',
        confirmButtonText: 'Sí, cancelar cuenta',
        cancelButtonText: 'Volver',
        preConfirm: () => {
            const motivo = document.getElementById('motivoCancelacion').value.trim();
            if (!motivo) {
                Swal.showValidationMessage('Escribe el motivo de la cancelación');
                return false;
            }
            return { motivo: motivo, devolver: document.getElementById('devolverInventario').checked ? '1' : '' };
        }
    }).then(result => {
        if (!result.isConfirmed) return;
        $.ajax({
            type: 'POST',
            url: 'cancelarCuenta.php',
            data: { idCuenta: idCuenta, motivo: result.value.motivo, devolver: result.value.devolver },
            dataType: 'json',
            success: function(r) {
                if (r.success) {
                    const texto = r.devueltos && r.devueltos.length ? 'Se devolvió al inventario: ' + r.devueltos.join(', ') : 'No se devolvió inventario.';
                    Swal.fire({ icon: 'success', title: 'Cuenta cancelada', text: texto, confirmButtonColor: '#C0392B' })
                        .then(() => location.reload());
                } else {
                    Swal.fire({ icon: 'error', title: 'Error', text: r.mensaje, confirmButtonColor: '#C0392B' })
                        .then(() => location.reload());
                }
            }
        });
    });
}

function eliminar(idMesa, numero) {
    Swal.fire({
        title: 'Eliminar Mesa ' + numero,
        text: 'Esta acción no se puede deshacer.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#C0392B',
        cancelButtonColor: '#555',
        confirmButtonText: 'Sí, eliminar',
        cancelButtonText: 'Cancelar'
    }).then(result => {
        if (result.isConfirmed) {
            $.ajax({
                type: 'POST',
                url: 'eliminar.php',
                data: { id: idMesa },
                dataType: 'json',
                success: function(r) {
                    if (r.success) {
                        Swal.fire({ icon: 'success', title: 'Eliminada', timer: 1500, showConfirmButton: false });
                        setTimeout(() => location.reload(), 1500);
                    } else {
                        Swal.fire({ icon: 'error', title: 'Error', text: r.mensaje, confirmButtonColor: '#C0392B' });
                    }
                }
            });
        }
    });
}
</script>
</body>
</html>
