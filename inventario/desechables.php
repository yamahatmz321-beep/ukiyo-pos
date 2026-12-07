<?php
session_start();
include '../conexion.php';
require_once 'validar_stock.php';

if (!isset($_SESSION['idUsuario']) || $_SESSION['rol'] !== 'admin') {
    header('Location: ../login.php');
    exit();
}

$mensaje = '';
$tipo_mensaje = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombre       = trim($_POST['nombre'] ?? '');
    $cantidad     = trim($_POST['cantidad'] ?? '');
    $unidad       = trim($_POST['unidad'] ?? '');
    $stock_minimo = trim($_POST['stock_minimo'] ?? '');

    // Stock mínimo vacío = sin restricción
    if ($stock_minimo === '') {
        $stock_minimo = '0';
    }

    if (empty($nombre) || $cantidad === '' || empty($unidad)) {
        $mensaje = 'Todos los campos son obligatorios.';
        $tipo_mensaje = 'danger';
    } elseif (!esCantidadValida($cantidad) || !esCantidadValida($stock_minimo)) {
        $mensaje = 'La cantidad y el stock mínimo deben ser números iguales o mayores a 0.';
        $tipo_mensaje = 'danger';
    } elseif (($errorStock = errorBajoMinimo($cantidad, $stock_minimo, $unidad)) !== '') {
        // La cantidad no puede ser menor al mínimo
        $mensaje = $errorStock;
        $tipo_mensaje = 'danger';
    } else {
        $stmt = mysqli_prepare($conn, "INSERT INTO inventario (nombre, tipo, cantidad, unidad, stock_minimo) VALUES (?, 'desechable', ?, ?, ?)");
        mysqli_stmt_bind_param($stmt, 'sdsd', $nombre, $cantidad, $unidad, $stock_minimo);

        if (mysqli_stmt_execute($stmt)) {
            header('Location: desechables.php?exito=1');
            exit();
        } else {
            $mensaje = 'Ese desechable ya existe.';
            $tipo_mensaje = 'danger';
        }
    }
}

$exito = $_GET['exito'] ?? 0;
// en_recetas: cuántas recetas lo usan (para bloquear el cambio de unidad)
$resultado = mysqli_query($conn, "SELECT i.*,
        (SELECT COUNT(*) FROM recetas r WHERE r.idIngrediente = i.idInventario)
      + (SELECT COUNT(*) FROM topping_ingredientes t WHERE t.idIngrediente = i.idInventario) AS en_recetas
    FROM inventario i WHERE i.tipo = 'desechable' ORDER BY i.nombre");

$desechables = [];
while ($row = mysqli_fetch_assoc($resultado)) {
    $cantidad = (float) $row['cantidad'];
    $minimo   = (float) $row['stock_minimo'];

    if ($cantidad <= $minimo) {
        $nivel = 'rojo';
        $nivelLabel = 'Por acabarse';
    } elseif ($cantidad <= $minimo * 2) {
        $nivel = 'amarillo';
        $nivelLabel = 'Moderado';
    } else {
        $nivel = 'verde';
        $nivelLabel = 'Suficiente';
    }

    $row['nivel'] = $nivel;
    $row['nivelLabel'] = $nivelLabel;
    $desechables[] = $row;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ukiyo | Desechables</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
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
        <a href="listar.php" class="btn-back"><i class="bi bi-arrow-left"></i> Inventario</a>
        <span class="section-title">Desechables</span>
        <button type="button" class="btn-ukiyo ms-auto" data-bs-toggle="modal" data-bs-target="#modalNuevo">
            <i class="bi bi-plus-lg"></i> Nuevo desechable
        </button>
    </div>
    <div class="divider-rojo"></div>

    <?php if ($exito == 1): ?>
    <div class="alert alert-success mb-3"><i class="bi bi-check-circle"></i> Desechable registrado correctamente.</div>
    <?php endif; ?>
    <?php if ($mensaje): ?>
    <div class="alert alert-<?php echo $tipo_mensaje; ?> mb-3"><?php echo htmlspecialchars($mensaje); ?></div>
    <?php endif; ?>

    <div class="ing-leyenda">
        <div class="ing-leyenda-item"><span class="ing-dot ing-dot-rojo"></span> Poco inventario / por acabarse</div>
        <div class="ing-leyenda-item"><span class="ing-dot ing-dot-amarillo"></span> Moderado</div>
        <div class="ing-leyenda-item"><span class="ing-dot ing-dot-verde"></span> Suficiente</div>
    </div>

    <div class="filtros-bar" style="background:transparent; border:none; padding:0 0 16px;">
        <button class="filtro-btn active" onclick="filtrarNivel('todos', this)">Todos</button>
        <button class="filtro-btn" onclick="filtrarNivel('rojo', this)">Por acabarse</button>
        <button class="filtro-btn" onclick="filtrarNivel('amarillo', this)">Moderado</button>
        <button class="filtro-btn" onclick="filtrarNivel('verde', this)">Suficiente</button>
    </div>

    <div class="ing-grid" id="ingGrid">
        <?php if (empty($desechables)): ?>
        <div style="grid-column:1/-1; text-align:center; padding:40px; color:#aaa;">
            <i class="bi bi-bag-check" style="font-size:40px;"></i>
            <p style="margin-top:12px;">No hay desechables registrados.</p>
        </div>
        <?php else: ?>
        <?php foreach ($desechables as $d): ?>
        <div class="ing-card ing-card-<?php echo $d['nivel']; ?>" data-nivel="<?php echo $d['nivel']; ?>"
             onclick='abrirEditar(<?php echo htmlspecialchars(json_encode($d), ENT_QUOTES, 'UTF-8'); ?>)'>
            <div class="ing-tag ing-tag-<?php echo $d['nivel']; ?>"><?php echo $d['nivelLabel']; ?></div>
            <button class="ing-btn-eliminar" title="Eliminar"
                    onclick="event.stopPropagation(); eliminar(<?php echo $d['idInventario']; ?>, '<?php echo htmlspecialchars($d['nombre'], ENT_QUOTES); ?>')">
                <i class="bi bi-trash"></i>
            </button>
            <div class="ing-icon"><i class="bi bi-bag-check"></i></div>
            <div class="ing-nombre"><?php echo htmlspecialchars($d['nombre']); ?></div>
            <div class="ing-cantidad"><?php echo rtrim(rtrim(number_format($d['cantidad'], 3, '.', ''), '0'), '.'); ?> <span><?php echo htmlspecialchars($d['unidad']); ?></span></div>
            <div class="ing-minimo">Mínimo: <?php echo rtrim(rtrim(number_format($d['stock_minimo'], 3, '.', ''), '0'), '.'); ?> <?php echo htmlspecialchars($d['unidad']); ?></div>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<!-- Modal nuevo desechable -->
<div class="modal fade" id="modalNuevo" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius:10px; overflow:hidden;">
            <div class="card-header-ukiyo">
                <i class="bi bi-plus-circle"></i> Registrar desechable
                <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <form method="POST" id="formNuevo" novalidate>
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Nombre</label>
                            <input type="text" name="nombre" id="nuevoNombre" class="form-control" placeholder="Ej: Platos, Sobres, Servilletas..." required>
                        </div>
                        <div class="col-6">
                            <label class="form-label">Cantidad</label>
                            <input type="number" name="cantidad" id="nuevoCantidad" class="form-control" step="0.001" min="0" placeholder="0" required>
                            <div class="invalid-feedback" id="nuevoErrorStock"></div>
                        </div>
                        <div class="col-6">
                            <label class="form-label">Unidad</label>
                            <select name="unidad" id="nuevoUnidad" class="form-select" required>
                                <option value="">Seleccionar...</option>
                                <option value="piezas">Piezas</option>
                                <option value="paquetes">Paquetes</option>
                                <option value="cajas">Cajas</option>
                                <option value="rollos">Rollos</option>
                                <option value="bolsas">Bolsas</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Stock mínimo</label>
                            <div class="input-group">
                                <input type="number" name="stock_minimo" id="nuevoStockMinimo" class="form-control" step="0.001" min="0" placeholder="0">
                                <span class="input-group-text" id="nuevoUnidadMinimo">unidad</span>
                            </div>
                            <div class="form-text" id="nuevoResumenMinimo"></div>
                        </div>
                        <div class="col-12">
                            <button type="submit" id="btnGuardarNuevo" class="btn-ukiyo w-100"><i class="bi bi-plus-lg"></i> Registrar desechable</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Modal editar desechable -->
<div class="modal fade" id="modalEditar" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius:10px; overflow:hidden;">
            <div class="card-header-ukiyo">
                <i class="bi bi-pencil"></i> Editar desechable
                <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <form id="formEditar" novalidate>
                    <input type="hidden" id="editId">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Nombre</label>
                            <input type="text" id="editNombre" class="form-control" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label">Cantidad</label>
                            <input type="number" id="editCantidad" class="form-control" step="0.001" min="0" required>
                            <div class="invalid-feedback" id="editErrorStock"></div>
                        </div>
                        <div class="col-6">
                            <label class="form-label">Unidad</label>
                            <select id="editUnidad" class="form-select" required>
                                <option value="piezas">Piezas</option>
                                <option value="paquetes">Paquetes</option>
                                <option value="cajas">Cajas</option>
                                <option value="rollos">Rollos</option>
                                <option value="bolsas">Bolsas</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Stock mínimo</label>
                            <div class="input-group">
                                <input type="number" id="editStockMinimo" class="form-control" step="0.001" min="0">
                                <span class="input-group-text" id="editUnidadMinimo">unidad</span>
                            </div>
                            <div class="form-text" id="editResumenMinimo"></div>
                        </div>
                        <div class="col-12">
                            <button type="submit" id="btnGuardarEditar" class="btn-ukiyo w-100"><i class="bi bi-check-lg"></i> Guardar cambios</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.min.js"></script>
<script src="validar_stock.js"></script>
<script>
let modalEditar;
document.addEventListener('DOMContentLoaded', function() {
    modalEditar = new bootstrap.Modal(document.getElementById('modalEditar'));
});

// Campos de cada formulario para validar stock y mostrar la unidad
const camposNuevo = {
    nombre:   document.getElementById('nuevoNombre'),
    cantidad: document.getElementById('nuevoCantidad'),
    unidad:   document.getElementById('nuevoUnidad'),
    minimo:   document.getElementById('nuevoStockMinimo')
};
const camposEditar = {
    nombre:   document.getElementById('editNombre'),
    cantidad: document.getElementById('editCantidad'),
    unidad:   document.getElementById('editUnidad'),
    minimo:   document.getElementById('editStockMinimo')
};

// Unidad en vivo junto al stock mínimo
conectarUnidadMinimo(camposNuevo, document.getElementById('nuevoUnidadMinimo'), document.getElementById('nuevoResumenMinimo'), 'desechable');
const refrescarUnidadEditar = conectarUnidadMinimo(camposEditar, document.getElementById('editUnidadMinimo'), document.getElementById('editResumenMinimo'), 'desechable');

// Valores con los que se abrió el modal de editar (para la excepción "no cambió")
let originalEditar = null;

// Validación en vivo: si la cantidad es menor al mínimo se bloquea el botón de guardar
conectarValidacionStock(camposNuevo, document.getElementById('nuevoErrorStock'), document.getElementById('btnGuardarNuevo'), () => null);
const revisarStockEditar = conectarValidacionStock(camposEditar, document.getElementById('editErrorStock'), document.getElementById('btnGuardarEditar'), () => originalEditar);

// Cambio de unidad: se bloquea si está en recetas; si no, pide recapturar cantidad y mínimo
conectarCambioUnidad(camposEditar, () => originalEditar, function() {
    refrescarUnidadEditar();
    revisarStockEditar();
});

// Nuevo desechable: revisión final antes de enviar el formulario
document.getElementById('formNuevo').addEventListener('submit', function(e) {
    if (!validarAntesDeGuardar(camposNuevo, null)) {
        e.preventDefault();
    }
});

function filtrarNivel(nivel, btn) {
    document.querySelectorAll('.filtro-btn').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
    document.querySelectorAll('#ingGrid .ing-card').forEach(card => {
        card.style.display = (nivel === 'todos' || card.dataset.nivel === nivel) ? '' : 'none';
    });
}

function abrirEditar(item) {
    document.getElementById('editId').value = item.idInventario;
    document.getElementById('editNombre').value = item.nombre;
    document.getElementById('editCantidad').value = item.cantidad;
    document.getElementById('editUnidad').value = item.unidad;
    document.getElementById('editStockMinimo').value = item.stock_minimo;
    originalEditar = { cantidad: item.cantidad, stock_minimo: item.stock_minimo, unidad: item.unidad, en_recetas: item.en_recetas };
    refrescarUnidadEditar();
    revisarStockEditar();
    modalEditar.show();
}

document.getElementById('formEditar').addEventListener('submit', function(e) {
    e.preventDefault();
    if (!validarAntesDeGuardar(camposEditar, originalEditar)) {
        return;
    }

    $.ajax({
        type: 'POST',
        url: 'actualizar.php',
        data: {
            id: document.getElementById('editId').value,
            nombre: document.getElementById('editNombre').value,
            cantidad: document.getElementById('editCantidad').value,
            unidad: document.getElementById('editUnidad').value,
            stock_minimo: document.getElementById('editStockMinimo').value
        },
        dataType: 'json',
        success: function(r) {
            if (r.success) {
                modalEditar.hide();
                Swal.fire({ icon: 'success', title: 'Actualizado', timer: 1200, showConfirmButton: false });
                setTimeout(() => location.reload(), 1200);
            } else {
                Swal.fire({ icon: 'error', title: 'Error', text: r.mensaje, confirmButtonColor: '#C0392B' });
            }
        }
    });
});

function eliminar(id, nombre) {
    Swal.fire({
        title: 'Eliminar ' + nombre,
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
