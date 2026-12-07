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
    $imagen       = NULL;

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
        // Imagen opcional: validar extensión y tamaño
        $errorImagen = $_FILES['imagen']['error'] ?? UPLOAD_ERR_NO_FILE;

        if ($errorImagen === UPLOAD_ERR_INI_SIZE || $errorImagen === UPLOAD_ERR_FORM_SIZE) {
            $mensaje = 'La imagen no debe superar 2MB.';
            $tipo_mensaje = 'danger';
        } elseif ($errorImagen === UPLOAD_ERR_OK) {
            $extension = strtolower(pathinfo($_FILES['imagen']['name'], PATHINFO_EXTENSION));
            $permitidas = ['jpg', 'jpeg', 'png', 'webp'];

            if (!in_array($extension, $permitidas)) {
                $mensaje = 'Solo se permiten imágenes JPG, PNG o WEBP.';
                $tipo_mensaje = 'danger';
            } elseif ($_FILES['imagen']['size'] > 2 * 1024 * 1024) {
                $mensaje = 'La imagen no debe superar 2MB.';
                $tipo_mensaje = 'danger';
            } else {
                $carpeta = '../uploads/ingredientes/';
                if (!is_dir($carpeta)) {
                    mkdir($carpeta, 0755, true);
                }
                $nombreArchivo = uniqid('ingrediente_') . '.' . $extension;

                if (move_uploaded_file($_FILES['imagen']['tmp_name'], $carpeta . $nombreArchivo)) {
                    $imagen = $nombreArchivo;
                } else {
                    $mensaje = 'Error al subir la imagen.';
                    $tipo_mensaje = 'danger';
                }
            }
        } elseif ($errorImagen !== UPLOAD_ERR_NO_FILE) {
            $mensaje = 'Error al subir la imagen.';
            $tipo_mensaje = 'danger';
        }

        // Guardar solo si no hubo error con la imagen
        if (!$mensaje) {
            $stmt = mysqli_prepare($conn, "INSERT INTO inventario (nombre, tipo, cantidad, unidad, stock_minimo, imagen) VALUES (?, 'ingrediente', ?, ?, ?, ?)");
            mysqli_stmt_bind_param($stmt, 'sdsds', $nombre, $cantidad, $unidad, $stock_minimo, $imagen);

            if (mysqli_stmt_execute($stmt)) {
                header('Location: ingredientes.php?exito=1');
                exit();
            } else {
                $mensaje = 'Ese ingrediente ya existe.';
                $tipo_mensaje = 'danger';
            }
        }
    }
}

$exito = $_GET['exito'] ?? 0;
// en_recetas: cuántas recetas lo usan (para bloquear el cambio de unidad)
$resultado = mysqli_query($conn, "SELECT i.*,
        (SELECT COUNT(*) FROM recetas r WHERE r.idIngrediente = i.idInventario)
      + (SELECT COUNT(*) FROM topping_ingredientes t WHERE t.idIngrediente = i.idInventario) AS en_recetas
    FROM inventario i WHERE i.tipo = 'ingrediente' ORDER BY i.nombre");

$ingredientes = [];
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
    $ingredientes[] = $row;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ukiyo | Ingredientes</title>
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
        <span class="section-title">Ingredientes</span>
        <button type="button" class="btn-ukiyo ms-auto" data-bs-toggle="modal" data-bs-target="#modalNuevo">
            <i class="bi bi-plus-lg"></i> Nuevo ingrediente
        </button>
    </div>
    <div class="divider-rojo"></div>

    <?php if ($exito == 1): ?>
    <div class="alert alert-success mb-3"><i class="bi bi-check-circle"></i> Ingrediente registrado correctamente.</div>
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
        <?php if (empty($ingredientes)): ?>
        <div style="grid-column:1/-1; text-align:center; padding:40px; color:#aaa;">
            <i class="bi bi-basket2" style="font-size:40px;"></i>
            <p style="margin-top:12px;">No hay ingredientes registrados.</p>
        </div>
        <?php else: ?>
        <?php foreach ($ingredientes as $i): ?>
        <div class="ing-card ing-card-<?php echo $i['nivel']; ?>" data-nivel="<?php echo $i['nivel']; ?>"
             onclick='abrirEditar(<?php echo htmlspecialchars(json_encode($i), ENT_QUOTES, 'UTF-8'); ?>)'>
            <div class="ing-tag ing-tag-<?php echo $i['nivel']; ?>"><?php echo $i['nivelLabel']; ?></div>
            <button class="ing-btn-eliminar" title="Eliminar"
                    onclick="event.stopPropagation(); eliminar(<?php echo $i['idInventario']; ?>, '<?php echo htmlspecialchars($i['nombre'], ENT_QUOTES); ?>')">
                <i class="bi bi-trash"></i>
            </button>
            <?php if (!empty($i['imagen'])): ?>
                <img src="../uploads/ingredientes/<?php echo htmlspecialchars($i['imagen']); ?>" class="ing-icon" style="object-fit:cover;" alt="">
            <?php else: ?>
                <div class="ing-icon"><i class="bi bi-basket2"></i></div>
            <?php endif; ?>
            <div class="ing-nombre"><?php echo htmlspecialchars($i['nombre']); ?></div>
            <div class="ing-cantidad"><?php echo rtrim(rtrim(number_format($i['cantidad'], 3, '.', ''), '0'), '.'); ?> <span><?php echo htmlspecialchars($i['unidad']); ?></span></div>
            <div class="ing-minimo">Mínimo: <?php echo rtrim(rtrim(number_format($i['stock_minimo'], 3, '.', ''), '0'), '.'); ?> <?php echo htmlspecialchars($i['unidad']); ?></div>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<!-- Modal nuevo ingrediente -->
<div class="modal fade" id="modalNuevo" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius:10px; overflow:hidden;">
            <div class="card-header-ukiyo">
                <i class="bi bi-plus-circle"></i> Registrar ingrediente
                <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <form method="POST" enctype="multipart/form-data" id="formNuevo" novalidate>
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Nombre</label>
                            <input type="text" name="nombre" id="nuevoNombre" class="form-control" placeholder="Ej: Arroz, Camarón, Pasta..." required>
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
                                <option value="kg">Kilogramos (kg)</option>
                                <option value="g">Gramos (g)</option>
                                <option value="l">Litros (l)</option>
                                <option value="ml">Mililitros (ml)</option>
                                <option value="piezas">Piezas</option>
                                <option value="paquetes">Paquetes</option>
                                <option value="cajas">Cajas</option>
                                <option value="botellas">Botellas</option>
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
                            <label class="form-label">Imagen (opcional)</label>
                            <input type="file" name="imagen" id="inputImagen" class="form-control" accept=".jpg,.jpeg,.png,.webp" onchange="previsualizarImagen(this, 'previewImagen')">
                            <div class="mt-2 text-center">
                                <img id="previewImagen" src="" alt="Vista previa" style="max-width:100%; max-height:160px; border-radius:8px; display:none;">
                            </div>
                        </div>
                        <div class="col-12">
                            <button type="submit" id="btnGuardarNuevo" class="btn-ukiyo w-100"><i class="bi bi-plus-lg"></i> Registrar ingrediente</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Modal editar ingrediente -->
<div class="modal fade" id="modalEditar" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius:10px; overflow:hidden;">
            <div class="card-header-ukiyo">
                <i class="bi bi-pencil"></i> Editar ingrediente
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
                                <option value="kg">Kilogramos (kg)</option>
                                <option value="g">Gramos (g)</option>
                                <option value="l">Litros (l)</option>
                                <option value="ml">Mililitros (ml)</option>
                                <option value="piezas">Piezas</option>
                                <option value="paquetes">Paquetes</option>
                                <option value="cajas">Cajas</option>
                                <option value="botellas">Botellas</option>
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
                            <label class="form-label">Imagen (opcional, deja vacío para conservar la actual)</label>
                            <input type="file" id="editImagen" class="form-control" accept=".jpg,.jpeg,.png,.webp" onchange="previsualizarImagen(this, 'editPreview')">
                            <div class="mt-2 text-center">
                                <img id="editPreview" src="" alt="Vista previa" style="max-width:100%; max-height:160px; border-radius:8px; display:none;">
                            </div>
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
conectarUnidadMinimo(camposNuevo, document.getElementById('nuevoUnidadMinimo'), document.getElementById('nuevoResumenMinimo'), 'ingrediente');
const refrescarUnidadEditar = conectarUnidadMinimo(camposEditar, document.getElementById('editUnidadMinimo'), document.getElementById('editResumenMinimo'), 'ingrediente');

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

// Nuevo ingrediente: revisión final antes de enviar el formulario
document.getElementById('formNuevo').addEventListener('submit', function(e) {
    if (!validarAntesDeGuardar(camposNuevo, null)) {
        e.preventDefault();
    }
});

const MAX_IMAGEN = 2 * 1024 * 1024;
const EXT_PERMITIDAS = ['jpg', 'jpeg', 'png', 'webp'];

// Regresa la vista previa a la imagen original (o la oculta)
function restaurarPreview(preview) {
    if (preview.dataset.original) {
        preview.src = preview.dataset.original;
        preview.style.display = 'inline-block';
    } else {
        preview.style.display = 'none';
    }
}

// Valida la imagen y muestra la vista previa
function previsualizarImagen(input, previewId) {
    const preview = document.getElementById(previewId);
    const archivo = input.files[0];

    if (!archivo) {
        restaurarPreview(preview);
        return;
    }

    const ext = archivo.name.split('.').pop().toLowerCase();
    if (!EXT_PERMITIDAS.includes(ext)) {
        Swal.fire({ icon: 'error', title: 'Formato no válido', text: 'Solo se permiten imágenes JPG, PNG o WEBP.', confirmButtonColor: '#C0392B' });
        input.value = '';
        restaurarPreview(preview);
        return;
    }
    if (archivo.size > MAX_IMAGEN) {
        Swal.fire({ icon: 'error', title: 'Imagen muy grande', text: 'La imagen no debe superar 2MB', confirmButtonColor: '#C0392B' });
        input.value = '';
        restaurarPreview(preview);
        return;
    }

    const reader = new FileReader();
    reader.onload = e => {
        preview.src = e.target.result;
        preview.style.display = 'inline-block';
    };
    reader.readAsDataURL(archivo);
}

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
    document.getElementById('editImagen').value = '';
    originalEditar = { cantidad: item.cantidad, stock_minimo: item.stock_minimo, unidad: item.unidad, en_recetas: item.en_recetas };
    refrescarUnidadEditar();
    revisarStockEditar();

    // Mostrar la imagen actual si tiene
    const preview = document.getElementById('editPreview');
    preview.dataset.original = item.imagen ? '../uploads/ingredientes/' + encodeURIComponent(item.imagen) : '';
    restaurarPreview(preview);

    modalEditar.show();
}

document.getElementById('formEditar').addEventListener('submit', function(e) {
    e.preventDefault();
    if (!validarAntesDeGuardar(camposEditar, originalEditar)) {
        return;
    }

    // FormData para poder enviar la imagen
    const datos = new FormData();
    datos.append('id', document.getElementById('editId').value);
    datos.append('nombre', document.getElementById('editNombre').value);
    datos.append('cantidad', document.getElementById('editCantidad').value);
    datos.append('unidad', document.getElementById('editUnidad').value);
    datos.append('stock_minimo', document.getElementById('editStockMinimo').value);

    const archivo = document.getElementById('editImagen').files[0];
    if (archivo) {
        datos.append('imagen', archivo);
    }

    $.ajax({
        type: 'POST',
        url: 'actualizar.php',
        data: datos,
        processData: false,
        contentType: false,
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
