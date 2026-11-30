<?php
// Modal de ingredientes compartido por platillos y toppings.
// Antes de incluirlo se define $recetaDe = 'platillo' o 'topping'.
$ingredientes = mysqli_query($conn, "SELECT idInventario, nombre, unidad, imagen, cantidad FROM inventario WHERE tipo = 'ingrediente' ORDER BY nombre");
?>
<style>
        .btn-ingredientes { background: #eaf7ee; color: #1e8449; }
        .btn-ingredientes:hover { background: #1e8449; color: white; }

        /* Viñetas de ingredientes en el modal */
        .grid-ing { display: grid; grid-template-columns: repeat(auto-fill, minmax(120px, 1fr)); gap: 10px; }
        .card-ing { background: #fafafa; border: 1px solid #eee; border-radius: 10px; padding: 10px 8px; text-align: center; position: relative; }
        .ci-img, .ci-placeholder { width: 56px; height: 56px; border-radius: 50%; object-fit: cover; margin: 4px auto 6px; display: block; }
        .ci-placeholder { background: #eee; color: #bbb; font-size: 22px; display: flex; align-items: center; justify-content: center; }
        .ci-nombre { font-size: 12px; font-weight: 600; line-height: 1.2; }
        .ci-cantidad { font-size: 12px; color: var(--rojo); font-weight: 700; margin-top: 2px; }
        .ci-eliminar { position: absolute; top: 4px; right: 4px; width: 22px; height: 22px; border: none; border-radius: 50%; background: #fdecea; color: var(--rojo); font-size: 11px; display: flex; align-items: center; justify-content: center; }
        .ci-eliminar:hover { background: var(--rojo); color: white; }
        .ci-vacio { grid-column: 1/-1; text-align: center; color: #999; padding: 16px; }

        /* Viñetas para elegir ingrediente */
        .grid-opciones { max-height: 260px; overflow-y: auto; padding: 2px; }
        .opcion-ing { cursor: pointer; transition: all 0.15s; border-width: 2px; }
        .opcion-ing:hover { border-color: #ddd; }
        .opcion-ing.seleccionado { border-color: var(--rojo); background: #fdf2f1; }
        .opcion-ing.asignado { opacity: 0.45; cursor: not-allowed; }
        .ci-unidad { font-size: 11px; color: #999; }
        .ci-asignado { display: none; font-size: 10px; color: #1e8449; font-weight: 700; margin-top: 2px; }
        .opcion-ing.asignado .ci-asignado { display: block; }
</style>

<!-- Modal de ingredientes -->
<div class="modal fade" id="modalIngredientes" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content" style="border-radius:10px; overflow:hidden;">
            <div class="card-header-ukiyo">
                <i class="bi bi-card-list"></i> Ingredientes de <span id="miNombre"></span>
                <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <!-- Ingredientes asignados -->
                <h6 class="fw-bold mb-2">Ingredientes asignados</h6>
                <div class="grid-ing mb-4" id="miLista"></div>

                <!-- Agregar ingrediente -->
                <h6 class="fw-bold mb-2">Agregar ingrediente</h6>
                <input type="text" id="buscarIng" class="form-control form-control-sm mb-2" placeholder="Buscar ingrediente..." oninput="filtrarOpciones()">
                <input type="hidden" id="miIngrediente">

                <!-- Viñetas de ingredientes registrados para elegir -->
                <div class="grid-ing grid-opciones mb-3" id="opcionesIng">
                    <?php while ($i = mysqli_fetch_assoc($ingredientes)): ?>
                    <div class="card-ing opcion-ing" data-id="<?php echo $i['idInventario']; ?>"
                         data-nombre="<?php echo htmlspecialchars(mb_strtolower($i['nombre'], 'UTF-8')); ?>"
                         data-unidad="<?php echo htmlspecialchars($i['unidad']); ?>"
                         data-stock="<?php echo floatval($i['cantidad']); ?>"
                         onclick="seleccionarIngrediente(this)">
                        <?php if (!empty($i['imagen'])): ?>
                            <img src="../uploads/ingredientes/<?php echo htmlspecialchars($i['imagen']); ?>" class="ci-img" alt="">
                        <?php else: ?>
                            <div class="ci-placeholder"><i class="bi bi-basket2"></i></div>
                        <?php endif; ?>
                        <div class="ci-nombre"><?php echo htmlspecialchars($i['nombre']); ?></div>
                        <div class="ci-unidad"><?php echo htmlspecialchars($i['unidad']); ?></div>
                        <div class="ci-asignado">Ya asignado</div>
                    </div>
                    <?php endwhile; ?>
                    <?php if (mysqli_num_rows($ingredientes) === 0): ?>
                    <div class="ci-vacio">No hay ingredientes registrados en inventario.</div>
                    <?php endif; ?>
                </div>

                <div class="row g-2 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label">Ingrediente seleccionado</label>
                        <div id="ingSeleccionado" class="form-control text-muted">Ninguno</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Porción</label>
                        <select id="miPorcion" class="form-select" onchange="cambiarPorcion()" disabled>
                            <option value="">Elige un ingrediente</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" id="lblCantidad">Cantidad</label>
                        <input type="number" id="miCantidad" class="form-control" step="0.01" min="0.01" placeholder="0" oninput="mostrarEquivalencia()">
                    </div>
                </div>

                <!-- Mini formulario para porciones en pedazos -->
                <div class="row g-2 mt-1" id="seccionPedazos" style="display:none;">
                    <div class="col-md-6">
                        <label class="form-label" id="lblDivisiones">¿En cuántos pedazos se divide?</label>
                        <input type="number" id="miDivisiones" class="form-control" step="1" min="2" placeholder="Ej: 4" oninput="mostrarEquivalencia()">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">¿Cuántos pedazos lleva este <?php echo $recetaDe; ?>?</label>
                        <input type="number" id="miPedazos" class="form-control" step="1" min="1" placeholder="Ej: 1" oninput="mostrarEquivalencia()">
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mt-3 flex-wrap gap-2">
                    <div id="equivalencia" class="text-muted" style="font-size:12px;"></div>
                    <button type="button" class="btn-ukiyo" onclick="agregarIngrediente()"><i class="bi bi-plus-lg"></i> Agregar ingrediente</button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// La receta puede ser de un platillo o de un topping
const RECETA_DE = '<?php echo $recetaDe; ?>';
const COLUMNA_RECETA = RECETA_DE === 'topping' ? 'idTopping' : 'idPlatillo';

let modalIngredientes;
let recetaActual = 0;

document.addEventListener('DOMContentLoaded', function() {
    modalIngredientes = new bootstrap.Modal(document.getElementById('modalIngredientes'));
});

// Abrir modal de ingredientes
function abrirIngredientes(id, nombre) {
    recetaActual = id;
    document.getElementById('miNombre').textContent = nombre;
    document.getElementById('buscarIng').value = '';
    filtrarOpciones();
    limpiarSeleccion();
    cargarIngredientes();
    modalIngredientes.show();
}

// Marcar un ingrediente como seleccionado
function seleccionarIngrediente(card) {
    if (card.classList.contains('asignado')) return;
    document.querySelectorAll('.opcion-ing').forEach(c => c.classList.remove('seleccionado'));
    card.classList.add('seleccionado');

    document.getElementById('miIngrediente').value = card.dataset.id;
    const sel = document.getElementById('ingSeleccionado');
    sel.textContent = card.querySelector('.ci-nombre').textContent;
    sel.classList.remove('text-muted');

    unidadActual = card.dataset.unidad;
    llenarPorciones(unidadActual);
}

// Unidad del ingrediente seleccionado
let unidadActual = '';

// Opciones de porción según la unidad del ingrediente
function llenarPorciones(unidad) {
    const select = document.getElementById('miPorcion');
    let opciones;
    if (unidad === 'kg' || unidad === 'g') {
        opciones = [['g', 'Gramos (g)'], ['kg', 'Kilogramos (kg)']];
    } else if (unidad === 'l' || unidad === 'ml') {
        opciones = [['ml', 'Mililitros (ml)'], ['l', 'Litros (l)']];
    } else {
        opciones = [['unidad', 'Completo (' + unidad + ')'], ['pedazo', 'Pedazos']];
    }

    select.innerHTML = '';
    opciones.forEach(([valor, texto]) => {
        const op = document.createElement('option');
        op.value = valor;
        op.textContent = texto;
        select.appendChild(op);
    });
    // Por defecto la misma unidad del inventario
    select.value = (unidad === 'kg' || unidad === 'g' || unidad === 'l' || unidad === 'ml') ? unidad : 'unidad';
    select.disabled = false;
    cambiarPorcion();
}

// Mostrar el mini formulario de pedazos o la cantidad normal
function cambiarPorcion() {
    const porcion = document.getElementById('miPorcion').value;
    const esPedazo = porcion === 'pedazo';
    const nombre = document.getElementById('ingSeleccionado').textContent;

    document.getElementById('seccionPedazos').style.display = esPedazo ? '' : 'none';
    document.getElementById('miCantidad').closest('.col-md-4').style.display = esPedazo ? 'none' : '';
    document.getElementById('lblDivisiones').textContent = '¿En cuántos pedazos se divide ' + nombre.toLowerCase() + '?';

    const etiquetas = { unidad: unidadActual, g: 'gramos', kg: 'kilogramos', ml: 'mililitros', l: 'litros' };
    document.getElementById('lblCantidad').textContent = 'Cantidad en ' + (etiquetas[porcion] || '');

    mostrarEquivalencia();
    (esPedazo ? document.getElementById('miDivisiones') : document.getElementById('miCantidad')).focus();
}

// Calcula cuánto se descuenta del inventario por cada platillo
function calcularBase() {
    const porcion = document.getElementById('miPorcion').value;
    const factores = { g: 1, kg: 1000, ml: 1, l: 1000 };

    if (porcion === 'pedazo') {
        const div = parseInt(document.getElementById('miDivisiones').value);
        const ped = parseInt(document.getElementById('miPedazos').value);
        return (div >= 2 && ped >= 1) ? ped / div : 0;
    }
    const cant = parseFloat(document.getElementById('miCantidad').value);
    if (!(cant > 0)) return 0;
    if (porcion === 'unidad') return cant;
    return cant * factores[porcion] / factores[unidadActual];
}

// Muestra la equivalencia en la unidad del inventario
function mostrarEquivalencia() {
    const base = calcularBase();
    document.getElementById('equivalencia').textContent = base > 0
        ? 'Se descontarán ' + parseFloat(base.toFixed(4)) + ' ' + unidadActual + ' del inventario por ' + RECETA_DE + '.'
        : '';
}

// Quitar la selección actual
function limpiarSeleccion() {
    document.querySelectorAll('.opcion-ing').forEach(c => c.classList.remove('seleccionado'));
    document.getElementById('miIngrediente').value = '';
    document.getElementById('miCantidad').value = '';
    document.getElementById('miDivisiones').value = '';
    document.getElementById('miPedazos').value = '';
    const sel = document.getElementById('ingSeleccionado');
    sel.textContent = 'Ninguno';
    sel.classList.add('text-muted');

    unidadActual = '';
    const select = document.getElementById('miPorcion');
    select.innerHTML = '<option value="">Elige un ingrediente</option>';
    select.disabled = true;
    document.getElementById('seccionPedazos').style.display = 'none';
    document.getElementById('miCantidad').closest('.col-md-4').style.display = '';
    document.getElementById('lblCantidad').textContent = 'Cantidad';
    document.getElementById('equivalencia').textContent = '';
}

// Texto de la porción para la viñeta
function textoPorcion(ing) {
    const cp = parseFloat(ing.cantidad_porcion);
    if (ing.porcion === 'pedazo') {
        return cp + (cp === 1 ? ' pedazo' : ' pedazos') + ' de ' + ing.divisiones;
    }
    if (['g', 'kg', 'ml', 'l'].includes(ing.porcion)) {
        return cp + ' ' + ing.porcion;
    }
    return parseFloat(ing.cantidad) + ' ' + ing.unidad;
}

// Buscar ingredientes por nombre
function filtrarOpciones() {
    const texto = document.getElementById('buscarIng').value.trim().toLowerCase();
    document.querySelectorAll('.opcion-ing').forEach(c => {
        c.style.display = c.dataset.nombre.includes(texto) ? '' : 'none';
    });
}

// Deshabilitar los ingredientes que ya tiene el platillo
function marcarAsignados(ids) {
    document.querySelectorAll('.opcion-ing').forEach(c => {
        c.classList.toggle('asignado', ids.includes(c.dataset.id));
    });
}

// Cargar la lista de ingredientes asignados
function cargarIngredientes() {
    $.ajax({
        type: 'GET',
        url: 'obtenerIngredientesPlatillo.php',
        data: { recetaDe: RECETA_DE, [COLUMNA_RECETA]: recetaActual },
        dataType: 'json',
        success: function(response) {
            const lista = document.getElementById('miLista');
            marcarAsignados(response.success ? response.ingredientes.map(i => String(i.idIngrediente)) : []);
            if (!response.success || response.ingredientes.length === 0) {
                lista.innerHTML = '<div class="ci-vacio">Este ' + RECETA_DE + ' no tiene ingredientes asignados.</div>';
                return;
            }
            lista.innerHTML = '';
            response.ingredientes.forEach(ing => {
                const card = document.createElement('div');
                card.className = 'card-ing';

                // Imagen o placeholder
                const visual = ing.imagen
                    ? `<img src="../uploads/ingredientes/${encodeURIComponent(ing.imagen)}" class="ci-img" alt="">`
                    : `<div class="ci-placeholder"><i class="bi bi-basket2"></i></div>`;

                card.innerHTML = `
                    <button class="ci-eliminar" title="Quitar"><i class="bi bi-x-lg"></i></button>
                    ${visual}
                    <div class="ci-nombre"></div>
                    <div class="ci-cantidad"></div>`;

                // Texto seguro para nombre y cantidad
                card.querySelector('.ci-nombre').textContent = ing.nombre;
                card.querySelector('.ci-cantidad').textContent = textoPorcion(ing);
                card.title = 'Descuenta ' + parseFloat(ing.cantidad) + ' ' + ing.unidad + ' por ' + RECETA_DE;
                card.querySelector('.ci-eliminar').onclick = () => eliminarIngrediente(ing.idReceta, ing.nombre);
                lista.appendChild(card);
            });
        }
    });
}

// Agregar ingrediente a la receta
function agregarIngrediente() {
    const idIngrediente = document.getElementById('miIngrediente').value;
    const porcion = document.getElementById('miPorcion').value;

    if (!idIngrediente) {
        Swal.fire({ icon: 'warning', title: 'Datos incompletos', text: 'Elige un ingrediente de las viñetas.', confirmButtonColor: '#C0392B' });
        return;
    }

    let cantidad, divisiones = '';
    if (porcion === 'pedazo') {
        divisiones = parseInt(document.getElementById('miDivisiones').value);
        cantidad = parseInt(document.getElementById('miPedazos').value);
        if (!(divisiones >= 2) || !(cantidad >= 1)) {
            Swal.fire({ icon: 'warning', title: 'Datos incompletos', text: 'Indica en cuántos pedazos se divide (mínimo 2) y cuántos pedazos lleva el ' + RECETA_DE + '.', confirmButtonColor: '#C0392B' });
            return;
        }
    } else {
        cantidad = parseFloat(document.getElementById('miCantidad').value);
        if (!(cantidad > 0)) {
            Swal.fire({ icon: 'warning', title: 'Datos incompletos', text: 'Escribe una cantidad mayor a 0.', confirmButtonColor: '#C0392B' });
            return;
        }
    }

    // La porción no puede superar lo que hay en inventario
    const tarjeta = document.querySelector('.opcion-ing.seleccionado');
    const stock = parseFloat(tarjeta.dataset.stock);
    const base = parseFloat(calcularBase().toFixed(4));
    if (base > stock) {
        Swal.fire({
            icon: 'error',
            title: 'No hay suficientes ingredientes',
            text: 'Este ' + RECETA_DE + ' usaría ' + base + ' ' + unidadActual + ' y en inventario hay ' + stock + ' ' + unidadActual + '.',
            confirmButtonColor: '#C0392B'
        });
        return;
    }

    $.ajax({
        type: 'POST',
        url: 'agregarIngredientePlatillo.php',
        data: { recetaDe: RECETA_DE, [COLUMNA_RECETA]: recetaActual, idIngrediente, porcion, cantidad, divisiones },
        dataType: 'json',
        success: function(response) {
            if (response.success) {
                limpiarSeleccion();
                cargarIngredientes();
            } else {
                Swal.fire({ icon: 'error', title: 'Error', text: response.mensaje, confirmButtonColor: '#C0392B' });
            }
        }
    });
}

// Quitar ingrediente de la receta (con confirmación)
function eliminarIngrediente(idReceta, nombre) {
    Swal.fire({
        title: 'Quitar ingrediente',
        text: '¿Quitar "' + nombre + '" de este ' + RECETA_DE + '?',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#C0392B',
        cancelButtonColor: '#555',
        confirmButtonText: 'Sí, quitar',
        cancelButtonText: 'Cancelar'
    }).then(result => {
        if (!result.isConfirmed) return;
        $.ajax({
            type: 'POST',
            url: 'eliminarIngredientePlatillo.php',
            data: { recetaDe: RECETA_DE, idReceta },
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    cargarIngredientes();
                } else {
                    Swal.fire({ icon: 'error', title: 'Error', text: response.mensaje, confirmButtonColor: '#C0392B' });
                }
            }
        });
    });
}
</script>
