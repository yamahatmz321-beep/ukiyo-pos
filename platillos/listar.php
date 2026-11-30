<?php
session_start();
include '../conexion.php';

if (!isset($_SESSION['idUsuario']) || $_SESSION['rol'] !== 'admin') {
    header('Location: ../login.php');
    exit();
}
$exito = $_GET['exito'] ?? 0;

$platillos = mysqli_query($conn, "SELECT p.*, c.nombre as categoria, s.nombre as subcategoria FROM platillos p JOIN categorias c ON p.idCategoria = c.idCategoria LEFT JOIN subcategorias s ON p.idSubcategoria = s.idSubcategoria ORDER BY p.idPlatillo DESC");


// Categorías y subcategorías para los filtros
$categorias = mysqli_query($conn, "SELECT idCategoria, nombre FROM categorias ORDER BY nombre");
$subcategorias = mysqli_query($conn, "SELECT idSubcategoria, idCategoria, nombre FROM subcategorias ORDER BY nombre");
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ukiyo | Platillos</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../estilos.css">
    <style>
        /* Grid de tarjetas de platillos */
        .grid-platillos { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 16px; }
        .card-platillo { background: white; border-radius: 12px; padding: 12px; box-shadow: 0 1px 3px rgba(0,0,0,0.08); border: 2px solid transparent; transition: all 0.2s; display: flex; flex-direction: column; position: relative; }
        .card-platillo:hover { border-color: var(--rojo); transform: translateY(-2px); }
        .card-platillo.no-disponible { opacity: 0.6; }
        .cp-img, .cp-placeholder { width: 100%; height: 130px; border-radius: 8px; object-fit: cover; }
        .cp-placeholder { background: #f5f5f5; display: flex; align-items: center; justify-content: center; color: #ccc; font-size: 40px; }
        .cp-nombre { font-weight: 600; font-size: 14px; margin-top: 10px; line-height: 1.3; }
        .cp-precio { color: var(--rojo); font-weight: 700; font-size: 15px; margin-top: 2px; }
        .cp-cat { font-size: 11px; color: #999; margin-top: 2px; }
        .cp-estado { position: absolute; top: 18px; right: 18px; }
        .cp-acciones { display: flex; justify-content: center; gap: 8px; margin-top: auto; padding-top: 10px; border-top: 1px solid #eee; }
        /* Buscador y filtros */
        .barra-filtros { display: flex; flex-direction: column; gap: 10px; margin-bottom: 18px; }
        .buscador { position: relative; max-width: 360px; }
        .buscador i { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: #aaa; }
        .buscador input { padding-left: 34px; border-radius: 20px; }
        .fila-filtros { display: flex; flex-wrap: wrap; gap: 6px; }
        .fila-sub .filtro-btn { font-size: 11px; padding: 4px 12px; }
    </style>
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
        <span class="section-title">Platillos y menú</span>
        <a href="../reportes/listado.php?tipo=platillos" target="_blank" class="btn-outline-ukiyo ms-auto"><i class="bi bi-printer"></i> Imprimir</a>
        <a href="categorias.php" class="btn-outline-ukiyo ms-2"><i class="bi bi-tags"></i> Categorías</a>
        <a href="toppings.php" class="btn-outline-ukiyo ms-2"><i class="bi bi-plus-circle"></i> Toppings</a>
        <a href="registrar.php" class="btn-ukiyo ms-2"><i class="bi bi-plus-lg"></i> Nuevo platillo</a>
    </div>
    <div class="divider-rojo"></div>

    <?php if ($exito == 1): ?>
    <div class="alert alert-success mb-3"><i class="bi bi-check-circle"></i> Platillo registrado correctamente.</div>
    <?php elseif ($exito == 2): ?>
    <div class="alert alert-success mb-3"><i class="bi bi-check-circle"></i> Platillo actualizado correctamente.</div>
    <?php endif; ?>

    <!-- Buscador y filtros -->
    <div class="barra-filtros">
        <div class="buscador">
            <i class="bi bi-search"></i>
            <input type="text" id="buscador" class="form-control" placeholder="Buscar platillo por nombre..." oninput="aplicarFiltros()">
        </div>

        <div class="fila-filtros" id="filtrosCat">
            <button class="filtro-btn active" data-cat="todos" onclick="filtrarCategoria('todos', this)">Todas</button>
            <?php while ($c = mysqli_fetch_assoc($categorias)): ?>
            <button class="filtro-btn" data-cat="<?php echo $c['idCategoria']; ?>" onclick="filtrarCategoria('<?php echo $c['idCategoria']; ?>', this)"><?php echo htmlspecialchars($c['nombre']); ?></button>
            <?php endwhile; ?>
        </div>

        <!-- Subcategorías: solo se muestran las de la categoría elegida -->
        <div class="fila-filtros fila-sub" id="filtrosSub" style="display:none;">
            <button class="filtro-btn active" data-sub="todos" onclick="filtrarSubcategoria('todos', this)">Todas</button>
            <?php while ($s = mysqli_fetch_assoc($subcategorias)): ?>
            <button class="filtro-btn" data-sub="<?php echo $s['idSubcategoria']; ?>" data-cat="<?php echo $s['idCategoria']; ?>" onclick="filtrarSubcategoria('<?php echo $s['idSubcategoria']; ?>', this)"><?php echo htmlspecialchars($s['nombre']); ?></button>
            <?php endwhile; ?>
        </div>
    </div>

    <div class="grid-platillos" id="gridPlatillos">
        <?php while ($p = mysqli_fetch_assoc($platillos)): ?>
        <div class="card-platillo <?php echo $p['disponible'] ? '' : 'no-disponible'; ?>"
             data-nombre="<?php echo htmlspecialchars(mb_strtolower($p['nombre'], 'UTF-8')); ?>"
             data-cat="<?php echo $p['idCategoria']; ?>"
             data-sub="<?php echo $p['idSubcategoria'] ?? ''; ?>">
            <?php if (!$p['disponible']): ?>
                <span class="badge-nodisponible cp-estado">No disponible</span>
            <?php endif; ?>

            <?php if (!empty($p['imagen'])): ?>
                <img src="../uploads/platillos/<?php echo htmlspecialchars($p['imagen']); ?>" class="cp-img" alt="<?php echo htmlspecialchars($p['nombre']); ?>">
            <?php else: ?>
                <div class="cp-placeholder"><i class="bi bi-egg-fried"></i></div>
            <?php endif; ?>

            <div class="cp-nombre"><?php echo htmlspecialchars($p['nombre']); ?></div>
            <div class="cp-precio">$<?php echo number_format($p['precio'], 2); ?></div>
            <div class="cp-cat">
                <?php echo htmlspecialchars($p['categoria']); ?>
                <?php if (!empty($p['subcategoria'])): ?> · <?php echo htmlspecialchars($p['subcategoria']); ?><?php endif; ?>
            </div>
            <div class="cp-acciones">
                <a href="editar.php?id=<?php echo $p['idPlatillo']; ?>" class="btn-accion btn-editar" title="Editar"><i class="bi bi-pencil"></i></a>
                <button class="btn-accion btn-eliminar" title="Eliminar" onclick="eliminar(<?php echo $p['idPlatillo']; ?>)"><i class="bi bi-trash"></i></button>
                <button class="btn-accion btn-ingredientes" title="Ingredientes" data-nombre="<?php echo htmlspecialchars($p['nombre']); ?>" onclick="abrirIngredientes(<?php echo $p['idPlatillo']; ?>, this.dataset.nombre)"><i class="bi bi-card-list"></i></button>
            </div>
        </div>
        <?php endwhile; ?>
    </div>

    <?php if (mysqli_num_rows($platillos) === 0): ?>
    <div class="text-center text-muted p-5">
        <i class="bi bi-egg-fried" style="font-size:40px;"></i>
        <p class="mt-2">No hay platillos registrados</p>
    </div>
    <?php endif; ?>

    <!-- Mensaje cuando los filtros no encuentran nada -->
    <div class="text-center text-muted p-5" id="sinResultados" style="display:none;">
        <i class="bi bi-search" style="font-size:40px;"></i>
        <p class="mt-2">No se encontraron platillos con esos filtros</p>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.min.js"></script>
<script>
// Filtros activos
let catActiva = 'todos';
let subActiva = 'todos';

// Elegir categoría y mostrar solo sus subcategorías
function filtrarCategoria(idCat, btn) {
    catActiva = idCat;
    subActiva = 'todos';

    document.querySelectorAll('#filtrosCat .filtro-btn').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');

    let haySubs = false;
    document.querySelectorAll('#filtrosSub .filtro-btn').forEach(b => {
        b.classList.toggle('active', b.dataset.sub === 'todos');
        if (b.dataset.sub === 'todos') return;
        const visible = b.dataset.cat === idCat;
        b.style.display = visible ? '' : 'none';
        if (visible) haySubs = true;
    });
    document.getElementById('filtrosSub').style.display = haySubs ? '' : 'none';

    aplicarFiltros();
}

// Elegir subcategoría
function filtrarSubcategoria(idSub, btn) {
    subActiva = idSub;
    document.querySelectorAll('#filtrosSub .filtro-btn').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
    aplicarFiltros();
}

// Combina buscador + categoría + subcategoría
function aplicarFiltros() {
    const texto = document.getElementById('buscador').value.trim().toLowerCase();
    const tarjetas = document.querySelectorAll('#gridPlatillos .card-platillo');
    let visibles = 0;

    tarjetas.forEach(card => {
        const okNombre = card.dataset.nombre.includes(texto);
        const okCat = catActiva === 'todos' || card.dataset.cat === catActiva;
        const okSub = subActiva === 'todos' || card.dataset.sub === subActiva;
        const mostrar = okNombre && okCat && okSub;
        card.style.display = mostrar ? '' : 'none';
        if (mostrar) visibles++;
    });

    document.getElementById('sinResultados').style.display = (tarjetas.length > 0 && visibles === 0) ? '' : 'none';
}

function eliminar(id) {
    Swal.fire({
        title: 'Eliminar platillo',
        text: 'Esta accion no se puede deshacer.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#C0392B',
        cancelButtonColor: '#555',
        confirmButtonText: 'Si, eliminar',
        cancelButtonText: 'Cancelar'
    }).then(result => {
        if (result.isConfirmed) {
            $.ajax({
                type: 'POST',
                url: 'eliminar.php',
                data: { id },
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        Swal.fire({ icon: 'success', title: 'Eliminado', timer: 1500, showConfirmButton: false });
                        setTimeout(() => location.reload(), 1500);
                    } else {
                        Swal.fire({ icon: 'error', title: 'Error', text: response.mensaje, confirmButtonColor: '#C0392B' });
                    }
                }
            });
        }
    });
}

</script>
<?php
$recetaDe = 'platillo';
include 'modal_ingredientes.php';
?>
</body>
</html>
