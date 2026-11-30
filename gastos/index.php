<?php
session_start();
include '../conexion.php';
if (!isset($_SESSION['idUsuario']) || $_SESSION['rol'] !== 'admin') { header('Location: ../login.php'); exit(); }

$mensaje = '';
$tipo_mensaje = '';

// Registrar nuevo gasto
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tipo              = trim($_POST['tipo'] ?? '');
    $descripcion       = trim($_POST['descripcion'] ?? '');
    $monto             = $_POST['monto'] ?? '';
    $fecha_pago        = $_POST['fecha_pago'] ?? '';
    $fecha_proximo     = !empty($_POST['fecha_proximo_pago']) ? $_POST['fecha_proximo_pago'] : null;

    if (empty($tipo) || empty($monto) || empty($fecha_pago)) {
        $mensaje = 'Tipo, monto y fecha de pago son obligatorios.';
        $tipo_mensaje = 'danger';
    } else {
        $sql  = "INSERT INTO gastos (tipo, descripcion, monto, fecha_pago, fecha_proximo_pago) VALUES (?, ?, ?, ?, ?)";
        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, 'ssdss', $tipo, $descripcion, $monto, $fecha_pago, $fecha_proximo);

        if (mysqli_stmt_execute($stmt)) {
            header('Location: index.php?exito=1');
            exit();
        } else {
            $mensaje = 'Error al registrar el gasto.';
            $tipo_mensaje = 'danger';
        }
    }
}

$exito  = $_GET['exito'] ?? 0;
$gastos = mysqli_query($conn, "SELECT * FROM gastos ORDER BY fecha_pago DESC");
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ukiyo | Gastos</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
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
        <span class="section-title">Gastos</span>
    </div>
    <div class="divider-rojo"></div>

    <?php if ($exito == 1): ?>
    <div class="alert alert-success mb-3"><i class="bi bi-check-circle"></i> Gasto registrado correctamente.</div>
    <?php endif; ?>

    <?php if ($mensaje): ?>
    <div class="alert alert-<?php echo $tipo_mensaje; ?> mb-3"><?php echo $mensaje; ?></div>
    <?php endif; ?>

    <div class="row g-4">

        <!-- Formulario -->
        <div class="col-md-5">
            <div class="card-ukiyo">
                <div class="card-header-ukiyo"><i class="bi bi-plus-circle"></i> Registrar gasto</div>
                <div class="card-body-ukiyo">
                    <form method="POST">
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label">Tipo de gasto</label>
                                <input type="text" name="tipo" class="form-control" placeholder="Ej: Renta, Luz, Gas, Insumos..." required>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Descripción <span style="color:#aaa; font-size:11px;">(opcional)</span></label>
                                <input type="text" name="descripcion" class="form-control" placeholder="Detalle adicional">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Monto</label>
                                <div class="input-group">
                                    <span class="input-group-text">$</span>
                                    <input type="number" name="monto" class="form-control" placeholder="0.00" step="0.01" min="0" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Fecha de pago</label>
                                <input type="date" name="fecha_pago" class="form-control" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Próximo pago <span style="color:#aaa; font-size:11px;">(opcional)</span></label>
                                <input type="date" name="fecha_proximo_pago" class="form-control">
                            </div>
                            <div class="col-12">
                                <button type="submit" class="btn-ukiyo"><i class="bi bi-plus-lg"></i> Registrar gasto</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Tabla de gastos -->
        <div class="col-md-7">
            <div class="card-ukiyo">
                <div class="card-header-ukiyo"><i class="bi bi-receipt"></i> Gastos registrados</div>
                <div class="card-body-ukiyo">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0" id="tablaGastos">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Tipo</th>
                                    <th>Monto</th>
                                    <th>Fecha pago</th>
                                    <th>Próximo pago</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($g = mysqli_fetch_assoc($gastos)): ?>
                                <tr>
                                    <td><?php echo $g['idGasto']; ?></td>
                                    <td>
                                        <div style="font-weight:600;"><?php echo htmlspecialchars($g['tipo']); ?></div>
                                        <?php if (!empty($g['descripcion'])): ?>
                                        <div style="font-size:11px; color:#999;"><?php echo htmlspecialchars($g['descripcion']); ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td style="font-weight:700; color:#C0392B;">$<?php echo number_format($g['monto'], 2); ?></td>
                                    <td><?php echo date('d/m/Y', strtotime($g['fecha_pago'])); ?></td>
                                    <td>
                                        <?php if (!empty($g['fecha_proximo_pago'])): ?>
                                            <?php echo date('d/m/Y', strtotime($g['fecha_proximo_pago'])); ?>
                                        <?php else: ?>
                                            <span style="color:#ccc;">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <button class="btn-accion btn-eliminar" onclick="eliminar(<?php echo $g['idGasto']; ?>)">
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

    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.min.js"></script>
<script>
$(document).ready(function() {
    $('#tablaGastos').DataTable({
        language: { url: 'https://cdn.datatables.net/plug-ins/1.13.6/i18n/es-ES.json' },
        pageLength: 10,
        order: [[3, 'desc']]
    });
});

function eliminar(id) {
    Swal.fire({
        title: 'Eliminar gasto',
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
                data: { id: id },
                dataType: 'json',
                success: function(r) {
                    if (r.success) {
                        Swal.fire({ icon: 'success', title: 'Eliminado', timer: 1500, showConfirmButton: false });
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
