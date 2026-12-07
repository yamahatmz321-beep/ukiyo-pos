let carrito = [];
let modalActual = {};
let modalBS;
let modalPagoBS;
let pendienteRegistro = null;
let filaPagoContador = 0;

// ── Pantallas del panel: inicio → (mesas) → pedido ────────────────────────
// inicio: elegir Local / Para llevar / Domicilio
// mesas:  mapa de mesas (solo Local). Verde = libre, rojo = con orden guardada
// pedido: catálogo + pedido actual
let pantallaActual = 'inicio';

// ── Mesas (pedidos en local) ──────────────────────────────────────────────
// mesaElegida:  mesa libre elegida para abrir cuenta nueva { idMesa, numero }
// cuentaActual: cuenta abierta a la que se agregan platillos o que se cobra { idCuenta, idMesa, numero, ordenes }
// cuentaModal:  cuenta que se está viendo en el modal de una mesa roja
let mesasActuales = [];
let mesaElegida = null;
let cuentaActual = null;
let cuentaModal = null;
let modalMesaBS;
let enviandoOrden = false;
// El modal de pago sirve para dos cosas: 'pedido' (llevar/domicilio) o 'cuenta' (cerrar mesa)
let modoPago = 'pedido';
let cuentaCobro = null;
let ticketDeCuenta = false;
const INTERVALO_MESAS = 12000; // ms: las tablets ven los cambios sin recargar

document.addEventListener('DOMContentLoaded', function() {
    modalBS = new bootstrap.Modal(document.getElementById('modalPlatillo'));
    modalPagoBS = new bootstrap.Modal(document.getElementById('modalPago'));
    modalMesaBS = new bootstrap.Modal(document.getElementById('modalMesa'));

    mostrarPantalla('inicio');
    setInterval(function() {
        if (!document.hidden && necesitaMesas()) cargarMesas();
    }, INTERVALO_MESAS);
    // Al volver a la pestaña o encender la tablet, leer el estado real enseguida
    document.addEventListener('visibilitychange', function() {
        if (!document.hidden && necesitaMesas()) cargarMesas();
    });
});

// El estado de las mesas se consulta en el mapa y mientras se captura un pedido de mesa
function necesitaMesas() {
    return pantallaActual === 'mesas' || (pantallaActual === 'pedido' && document.getElementById('tipoServicio').value === 'local');
}

function mostrarPantalla(nombre) {
    pantallaActual = nombre;
    document.getElementById('pantallaInicio').style.display = nombre === 'inicio' ? 'block' : 'none';
    document.getElementById('pantallaMesas').style.display = nombre === 'mesas' ? 'block' : 'none';
    // '' = vuelve al display del CSS (grid)
    document.getElementById('pantallaPedido').style.display = nombre === 'pedido' ? '' : 'none';
    // Botón "Inicio" de la barra superior: solo fuera de la pantalla principal
    document.getElementById('btnInicioNav').style.display = nombre === 'inicio' ? 'none' : 'flex';
}

// Evita que nombres de platillos rompan el HTML
function escaparHtml(texto) {
    const div = document.createElement('div');
    div.textContent = texto == null ? '' : String(texto);
    return div.innerHTML;
}

// Pantalla de inicio: Local abre el mapa de mesas; llevar/domicilio van directo a capturar
function elegirTipo(tipo) {
    document.getElementById('tipoServicio').value = tipo;
    mesaElegida = null;
    cuentaActual = null;
    if (tipo === 'local') {
        irAMesas();
        return;
    }
    toggleCampos();
    actualizarContexto();
    mostrarPantalla('pedido');
}

// Deja el pedido actual vacío (platillos, datos del cliente y mesa)
function limpiarPedido() {
    carrito = [];
    renderCarrito();
    ['nombreCliente', 'direccion', 'telefono'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.value = '';
    });
    mesaElegida = null;
    cuentaActual = null;
    document.getElementById('cuentaPanel').style.display = 'none';
}

// Pregunta antes de descartar platillos que aún no se guardaron
function confirmarDescartar(siguiente) {
    if (carrito.length === 0) {
        siguiente();
        return;
    }
    Swal.fire({
        icon: 'warning',
        title: 'Hay platillos sin guardar',
        text: 'Si sales se descartarán los ' + carrito.length + ' platillo(s) del pedido actual.',
        showCancelButton: true,
        confirmButtonText: 'Salir y descartar',
        cancelButtonText: 'Seguir capturando',
        confirmButtonColor: '#C0392B',
        cancelButtonColor: '#555'
    }).then(r => {
        if (r.isConfirmed) siguiente();
    });
}

function irAInicio() {
    confirmarDescartar(function() {
        limpiarPedido();
        mostrarPantalla('inicio');
    });
}

// Mapa de mesas leyendo el estado real. No borra el pedido actual (por si la mesa
// elegida se ocupó y hay que elegir otra).
function irAMesas() {
    document.getElementById('tipoServicio').value = 'local';
    mesaElegida = null;
    cuentaActual = null;
    document.getElementById('cuentaPanel').style.display = 'none';
    mostrarPantalla('mesas');
    cargarMesas();
}

// Regresar al mapa después de guardar, cobrar o si la cuenta ya se cerró
function volverAlMapa() {
    irAMesas();
}

// Botón "volver" de la pantalla de pedido
function volverDesdePedido() {
    if (document.getElementById('tipoServicio').value === 'local') {
        confirmarDescartar(function() {
            limpiarPedido();
            irAMesas();
        });
    } else {
        irAInicio();
    }
}

// Título del pedido y texto del botón "volver"
function actualizarContexto() {
    const tipo = document.getElementById('tipoServicio').value;
    let titulo = tipo === 'llevar' ? 'Para llevar' : 'Domicilio';
    if (tipo === 'local') {
        if (cuentaActual) titulo = 'Mesa ' + cuentaActual.numero + ' · agregar a la cuenta';
        else if (mesaElegida) titulo = 'Mesa ' + mesaElegida.numero + ' · cuenta nueva';
        else titulo = 'Local';
    }
    document.getElementById('contextoTitulo').textContent = titulo;
    document.getElementById('btnVolverTexto').textContent = tipo === 'local' ? 'Mesas' : 'Inicio';
    actualizarBotonRegistrar();
}

// Lee de la BD el estado de todas las mesas y redibuja el mapa
function cargarMesas() {
    fetch('obtenerMesas.php', { cache: 'no-store' })
        .then(r => r.json())
        .then(resp => {
            if (!resp.success) return;
            mesasActuales = resp.mesas;

            // La mesa libre elegida fue ocupada por otra tablet mientras se capturaba
            if (mesaElegida) {
                const m = mesasActuales.find(x => x.idMesa === mesaElegida.idMesa);
                if (!m || m.ocupada) {
                    Swal.fire({ icon: 'warning', title: 'La Mesa ' + mesaElegida.numero + ' acaba de ocuparse',
                        text: 'Otro empleado guardó una orden en esa mesa. Tus platillos se conservan: elige otra mesa, o toca la mesa roja y usa "Agregar más platillos".',
                        confirmButtonColor: '#C0392B' });
                    irAMesas();
                    return;
                }
            }

            // La cuenta que se estaba usando ya se cobró o se canceló
            if (cuentaActual) {
                const m = mesasActuales.find(x => x.idMesa === cuentaActual.idMesa);
                if (!m || m.idCuenta !== cuentaActual.idCuenta) {
                    Swal.fire({ icon: 'info', title: 'La Mesa ' + cuentaActual.numero + ' ya se cerró',
                        text: 'Los platillos que no se guardaron siguen en el pedido actual.', confirmButtonColor: '#C0392B' });
                    irAMesas();
                    return;
                }
                // Otra tablet agregó una orden a esta misma cuenta: refrescar lo ya guardado
                if (m.ordenes !== cuentaActual.ordenes) refrescarCuentaActual();
            }

            renderMesas();
        })
        .catch(() => {
            const grid = document.getElementById('mesasGrid');
            if (!mesasActuales.length) grid.innerHTML = '<div class="mesas-cargando">No se pudieron cargar las mesas. Reintentando...</div>';
        });
}

function renderMesas() {
    const grid = document.getElementById('mesasGrid');
    if (!mesasActuales.length) {
        grid.innerHTML = '<div class="mesas-cargando">No hay mesas registradas.</div>';
        return;
    }

    let html = '';
    mesasActuales.forEach(m => {
        const clase = m.ocupada ? 'mesa-btn mesa-ocupada' : 'mesa-btn mesa-libre';
        const info = m.ocupada ? m.ordenes + ' orden(es)' : m.capacidad + ' personas';
        html += `<button type="button" class="${clase}" onclick="tocarMesa(${m.idMesa})">
                    <span class="mesa-num">${m.numero}</span>
                    <span class="mesa-info">${info}</span>
                 </button>`;
    });
    grid.innerHTML = html;
}

// Mesa libre: capturar el primer pedido. Mesa roja: ver su cuenta (agregar más o cerrar mesa).
function tocarMesa(idMesa) {
    const m = mesasActuales.find(x => x.idMesa === idMesa);
    if (!m) return;

    if (m.ocupada) {
        abrirModalMesa(m.idCuenta);
        return;
    }
    mesaElegida = { idMesa: m.idMesa, numero: m.numero };
    cuentaActual = null;
    toggleCampos();
    actualizarContexto();
    mostrarPantalla('pedido');
}

// Lee una cuenta; si ya no está abierta avisa y regresa al mapa
function leerCuentaAbierta(idCuenta, siguiente) {
    fetch('obtenerCuenta.php?idCuenta=' + encodeURIComponent(idCuenta), { cache: 'no-store' })
        .then(r => r.json())
        .then(resp => {
            if (!resp.success || resp.cuenta.estado !== 'abierta') {
                Swal.fire({ icon: 'info', title: 'Esta mesa ya no tiene cuenta abierta', text: 'Se actualizó el mapa de mesas.', confirmButtonColor: '#C0392B' });
                irAMesas();
                return;
            }
            siguiente(resp.cuenta);
        })
        .catch(() => {
            Swal.fire({ icon: 'error', title: 'No se pudo leer la cuenta', text: 'Revisa la conexión e inténtalo de nuevo.', confirmButtonColor: '#C0392B' });
        });
}

// Modal de la mesa roja: lo guardado + "Agregar más platillos" y "Cerrar mesa"
function abrirModalMesa(idCuenta) {
    leerCuentaAbierta(idCuenta, function(c) {
        cuentaModal = c;
        document.getElementById('modalMesaTitulo').textContent = 'Mesa ' + c.numero;
        document.getElementById('modalMesaOrdenes').innerHTML = htmlOrdenes(c);
        document.getElementById('modalMesaTotal').textContent = '$' + c.total.toFixed(2);
        modalMesaBS.show();
    });
}

function datosCuenta(c) {
    return { idCuenta: c.idCuenta, idMesa: c.idMesa, numero: c.numero, ordenes: c.ordenes.length };
}

// "Agregar más platillos": ir a capturar; lo nuevo se guarda como otra orden de la cuenta
function agregarMasPlatillos() {
    const c = cuentaModal;
    modalMesaBS.hide();
    mesaElegida = null;
    cuentaActual = datosCuenta(c);
    renderCuenta(c);
    toggleCampos();
    actualizarContexto();
    mostrarPantalla('pedido');
}

// "Cerrar mesa": cobrar toda la cuenta
function cerrarMesa() {
    const c = cuentaModal;
    modalMesaBS.hide();
    cuentaActual = datosCuenta(c);
    cobrarCuentaActual();
}

// Vuelve a leer la cuenta que se está usando (si otra tablet le agregó algo)
function refrescarCuentaActual() {
    if (!cuentaActual) return;
    leerCuentaAbierta(cuentaActual.idCuenta, function(c) {
        cuentaActual = datosCuenta(c);
        renderCuenta(c);
    });
}

// Órdenes ya guardadas, solo lectura (sin botones para modificarlas)
function htmlOrdenes(c) {
    let html = '';
    c.ordenes.forEach((o, i) => {
        html += `<div class="cuenta-orden">
                    <div class="cuenta-orden-cab">
                        <span>Orden ${i + 1}</span>
                        <span class="cuenta-orden-estado">${o.hora}</span>
                    </div>`;
        o.items.forEach(it => {
            const tops = it.toppings.length ? `<div class="cuenta-item-tops">+ ${escaparHtml(it.toppings.join(', '))}</div>` : '';
            html += `<div class="cuenta-item">
                        <span>${it.cantidad} × ${escaparHtml(it.nombre)}${tops}</span>
                        <span>$${it.subtotal.toFixed(2)}</span>
                     </div>`;
        });
        html += '</div>';
    });
    return html || '<div class="mesas-cargando">Sin órdenes</div>';
}

// Lo ya guardado, en el panel del pedido mientras se agregan platillos
function renderCuenta(c) {
    document.getElementById('cuentaEnviado').innerHTML = htmlOrdenes(c);
    document.getElementById('cuentaTotal').textContent = '$' + c.total.toFixed(2);
    document.getElementById('cuentaPanel').style.display = cuentaActual ? 'block' : 'none';
}

// Texto del botón principal según el tipo de pedido y la mesa
function actualizarBotonRegistrar() {
    const btn = document.getElementById('btnRegistrar');
    if (!btn) return;
    const tipo = document.getElementById('tipoServicio').value;

    if (tipo !== 'local') {
        btn.innerHTML = '<i class="bi bi-printer"></i> Registrar y generar ticket';
    } else if (cuentaActual) {
        btn.innerHTML = '<i class="bi bi-plus-circle"></i> Guardar en la cuenta de Mesa ' + cuentaActual.numero;
    } else if (mesaElegida) {
        btn.innerHTML = '<i class="bi bi-plus-circle"></i> Guardar orden en Mesa ' + mesaElegida.numero;
    } else {
        btn.innerHTML = '<i class="bi bi-plus-circle"></i> Guardar en la cuenta';
    }
    btn.disabled = enviandoOrden;
}

let categoriaActual = 'todos';

function filtrar(cat, btn) {
    categoriaActual = cat;
    document.querySelectorAll('.filtro-btn').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');

    document.querySelectorAll('.platillo-card').forEach(card => {
        if (cat === 'todos' || card.dataset.categoria === cat) {
            card.style.display = '';
        } else {
            card.style.display = 'none';
        }
    });

    const subBar = document.getElementById('subfiltrosBar');
    const subBotones = document.querySelectorAll('.subfiltro-btn[data-cat]');
    let tieneSubcats = false;

    subBotones.forEach(b => {
        if (cat !== 'todos' && b.dataset.cat === cat) {
            b.style.display = '';
            tieneSubcats = true;
        } else {
            b.style.display = 'none';
        }
    });

    const btnTodosSub = subBar.querySelector('.subfiltro-btn:not([data-cat])');

    if (tieneSubcats) {
        subBar.style.display = 'flex';
        document.querySelectorAll('.subfiltro-btn').forEach(b => b.classList.remove('active'));
        btnTodosSub.classList.add('active');
    } else {
        subBar.style.display = 'none';
    }
}

function filtrarSub(subcat, btn) {
    document.querySelectorAll('.subfiltro-btn').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');

    document.querySelectorAll('.platillo-card').forEach(card => {
        const perteneceCategoria = categoriaActual === 'todos' || card.dataset.categoria === categoriaActual;
        const perteneceSubcat = subcat === 'todos' || card.dataset.subcat === subcat;

        if (perteneceCategoria && perteneceSubcat) {
            card.style.display = '';
        } else {
            card.style.display = 'none';
        }
    });
}

function abrirModal(card) {
    modalActual = {
        id: card.dataset.id,
        nombre: card.dataset.nombre,
        precio: parseFloat(card.dataset.precio),
        subcat: card.dataset.subcat,
        imagen: card.dataset.imagen || '',
        permiteToppings: card.dataset.toppings === '1'
    };
    document.getElementById('modalNombre').textContent = modalActual.nombre;
    document.getElementById('modalSubcat').textContent = modalActual.subcat || card.dataset.categoria;
    document.getElementById('modalPrecio').textContent = '$' + modalActual.precio.toFixed(2);
    document.getElementById('modalCantidad').textContent = '1';

    const imgEl = document.getElementById('modalImagen');
    const iconoEl = document.getElementById('modalIcono');
    if (modalActual.imagen) {
        imgEl.src = 'uploads/platillos/' + modalActual.imagen;
        imgEl.style.display = 'block';
        iconoEl.style.display = 'none';
    } else {
        imgEl.style.display = 'none';
        iconoEl.style.display = 'block';
    }

    const toppingsSection = document.getElementById('modalToppingsSection');
    const toppingsList = document.getElementById('modalToppingsList');

    if (modalActual.permiteToppings && TOPPINGS_DISPONIBLES.length > 0) {
        let html = '';
        TOPPINGS_DISPONIBLES.forEach(t => {
            html += `
            <div class="form-check d-flex justify-content-between align-items-center mb-2">
                <div>
                    <input class="form-check-input topping-check" type="checkbox" value="${t.idTopping}" data-nombre="${t.nombre}" data-precio="${t.precio}" id="top${t.idTopping}" onchange="actualizarPrecioModal()">
                    <label class="form-check-label" for="top${t.idTopping}" style="font-size:13px;">${t.nombre}</label>
                </div>
                <span style="font-size:12px; color:#C0392B; font-weight:700;">+$${parseFloat(t.precio).toFixed(2)}</span>
            </div>`;
        });
        toppingsList.innerHTML = html;
        toppingsSection.style.display = 'block';
    } else {
        toppingsList.innerHTML = '';
        toppingsSection.style.display = 'none';
    }

    actualizarPrecioModal();
    modalBS.show();
}

// Precio del modal: (precio + toppings marcados) x cantidad
function actualizarPrecioModal() {
    let extra = 0;
    document.querySelectorAll('.topping-check:checked').forEach(chk => {
        extra += parseFloat(chk.dataset.precio);
    });
    const cantidad = parseInt(document.getElementById('modalCantidad').textContent);
    const total = (modalActual.precio + extra) * cantidad;
    document.getElementById('modalPrecio').textContent = '$' + total.toFixed(2);
}

function cambiarCantidad(delta) {
    let el = document.getElementById('modalCantidad');
    let val = parseInt(el.textContent) + delta;
    if (val < 1) val = 1;
    el.textContent = val;
    actualizarPrecioModal();
}

function agregarAlCarrito() {
    const cantidad = parseInt(document.getElementById('modalCantidad').textContent);

    const toppingsSeleccionados = [];
    document.querySelectorAll('.topping-check:checked').forEach(chk => {
        toppingsSeleccionados.push({
            id: chk.value,
            nombre: chk.dataset.nombre,
            precio: parseFloat(chk.dataset.precio)
        });
    });

    carrito.push({
        id: modalActual.id,
        nombre: modalActual.nombre,
        precio: modalActual.precio,
        imagen: modalActual.imagen,
        cantidad,
        toppings: toppingsSeleccionados
    });

    modalBS.hide();
    renderCarrito();

    Swal.fire({
        toast: true,
        position: 'top-end',
        icon: 'success',
        title: modalActual.nombre + ' agregado',
        showConfirmButton: false,
        timer: 1500
    });
}

function precioUnitarioConToppings(item) {
    let extra = 0;
    if (item.toppings && item.toppings.length > 0) {
        item.toppings.forEach(t => extra += parseFloat(t.precio));
    }
    return item.precio + extra;
}

function renderCarrito() {
    const container = document.getElementById('carritoItems');
    const vacio = document.getElementById('carritoVacio');
    const count = document.getElementById('carritoCount');
    const total = document.getElementById('totalCarrito');

    if (carrito.length === 0) {
        container.innerHTML = '';
        container.appendChild(vacio);
        vacio.style.display = 'flex';
        count.textContent = '0';
        total.textContent = '$0.00';
        return;
    }

    vacio.style.display = 'none';
    let html = '';
    let suma = 0;
    let totalItems = 0;

    carrito.forEach((item, i) => {
        const precioUnitario = precioUnitarioConToppings(item);
        const subtotal = precioUnitario * item.cantidad;
        suma += subtotal;
        totalItems += item.cantidad;

        let toppingsHtml = '';
        if (item.toppings && item.toppings.length > 0) {
            const nombres = item.toppings.map(t => t.nombre).join(', ');
            toppingsHtml = `<div class="ci-toppings">+ ${nombres}</div>`;
        }

        html += `
        <div class="carrito-item">
            <div class="ci-emoji">
                ${item.imagen ? `<img src="uploads/platillos/${item.imagen}" style="width:32px;height:32px;object-fit:cover;border-radius:6px;">` : '<i class="bi bi-egg-fried" style="font-size:20px;color:#ccc;"></i>'}
            </div>
            <div class="ci-info">
                <div class="ci-nombre">${item.nombre}</div>
                <div class="ci-precio">$${precioUnitario.toFixed(2)} c/u</div>
                ${toppingsHtml}
            </div>
            <div class="ci-controles">
                <button onclick="ajustarCantidad(${i}, -1)">-</button>
                <span>${item.cantidad}</span>
                <button onclick="ajustarCantidad(${i}, 1)">+</button>
            </div>
            <div class="ci-subtotal">$${subtotal.toFixed(2)}</div>
            <button class="ci-quitar" onclick="quitarItem(${i})"><i class="bi bi-x"></i></button>
        </div>`;
    });

    container.innerHTML = html;
    container.appendChild(vacio); // re-insertar para que getElementById lo encuentre en la próxima llamada
    count.textContent = totalItems;
    total.textContent = '$' + suma.toFixed(2);
}

function ajustarCantidad(i, delta) {
    carrito[i].cantidad += delta;
    if (carrito[i].cantidad <= 0) carrito.splice(i, 1);
    renderCarrito();
}

function quitarItem(i) {
    carrito.splice(i, 1);
    renderCarrito();
}

function toggleCampos() {
    const tipo = document.getElementById('tipoServicio').value;
    const camposCliente = document.getElementById('camposCliente');
    const camposDomicilio = document.getElementById('camposDomicilio');

    // Datos del cliente solo para llevar/domicilio; lo ya guardado solo al agregar a una mesa
    camposCliente.style.display = tipo === 'local' ? 'none' : 'flex';
    camposDomicilio.style.display = tipo === 'domicilio' ? 'flex' : 'none';
    document.getElementById('cuentaPanel').style.display = (tipo === 'local' && cuentaActual) ? 'block' : 'none';
    actualizarBotonRegistrar();
}

function limpiarCarrito() {
    Swal.fire({
        title: 'Cancelar pedido',
        text: 'Se eliminaran todos los platillos del pedido actual.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#C0392B',
        cancelButtonColor: '#555',
        confirmButtonText: 'Si, cancelar',
        cancelButtonText: 'Volver'
    }).then(result => {
        if (result.isConfirmed) {
            carrito = [];
            renderCarrito();
            const nc = document.getElementById('nombreCliente');
            const dir = document.getElementById('direccion');
            const tel = document.getElementById('telefono');
            if (nc) nc.value = '';
            if (dir) dir.value = '';
            if (tel) tel.value = '';
        }
    });
}

function prepararRegistro() {
    const tipo = document.getElementById('tipoServicio').value;

    // En local no se cobra aquí: la orden va a la cuenta de la mesa
    if (tipo === 'local') {
        prepararOrdenMesa();
        return;
    }

    const nombre = document.getElementById('nombreCliente').value.trim();
    const idMesa = null;
    const mesaLabel = '';

    if (!nombre) {
        Swal.fire({ icon: 'warning', title: 'Falta el nombre del cliente', confirmButtonColor: '#C0392B' });
        return;
    }
    if (carrito.length === 0) {
        Swal.fire({ icon: 'warning', title: 'El pedido esta vacio', confirmButtonColor: '#C0392B' });
        return;
    }

    const direccion = document.getElementById('direccion') ? document.getElementById('direccion').value : '';
    const telefono = document.getElementById('telefono') ? document.getElementById('telefono').value : '';

    let totalSuma = 0;
    carrito.forEach(item => {
        totalSuma += precioUnitarioConToppings(item) * item.cantidad;
    });

    pendienteRegistro = { tipo, nombre, direccion, telefono, idMesa, mesaLabel, totalSuma };
    modoPago = 'pedido';
    reiniciarModalPago(totalSuma, '<i class="bi bi-check-circle"></i> Confirmar y registrar pedido');
    modalPagoBS.show();
}

// Deja el modal de pago limpio para cobrar "total"
function reiniciarModalPago(total, textoBoton) {
    document.getElementById('pagoTotalLabel').textContent = '$' + total.toFixed(2);
    document.getElementById('pagoMetodo').value = 'efectivo';
    document.getElementById('montoRecibido').value = '';
    document.getElementById('cambioLabel').textContent = '$0.00';
    document.getElementById('pagoErrorMsg').style.display = 'none';
    document.getElementById('filasPagoCombinado').innerHTML = '';
    filaPagoContador = 0;
    agregarFilaPago();
    agregarFilaPago();
    cambiarMetodoPago();
    const btn = document.getElementById('btnConfirmarPago');
    btn.innerHTML = textoBoton;
    btn.disabled = false;
}

// ── Cobrar y cerrar la cuenta de una mesa ─────────────────────────────────
// Usa el mismo modal de pago. Se lee la cuenta de nuevo para cobrar el total real.
function cobrarCuentaActual() {
    if (!cuentaActual) return;
    if (carrito.length > 0) {
        Swal.fire({ icon: 'warning', title: 'Hay platillos sin guardar',
            text: 'Tienes platillos en el pedido actual que aún no están en la cuenta. Guárdalos en la cuenta o quítalos antes de cobrar.',
            confirmButtonColor: '#C0392B' });
        return;
    }

    fetch('obtenerCuenta.php?idCuenta=' + encodeURIComponent(cuentaActual.idCuenta), { cache: 'no-store' })
        .then(r => r.json())
        .then(resp => {
            if (!resp.success || resp.cuenta.estado !== 'abierta') {
                Swal.fire({ icon: 'info', title: 'Esta cuenta ya no está abierta', confirmButtonColor: '#C0392B' });
                volverAlMapa();
                return;
            }
            const c = resp.cuenta;
            renderCuenta(c);
            cuentaCobro = c;
            // pendienteRegistro.totalSuma lo usan el cálculo de cambio y el pago combinado
            pendienteRegistro = { totalSuma: c.total };
            modoPago = 'cuenta';
            reiniciarModalPago(c.total, '<i class="bi bi-cash-coin"></i> Cobrar y cerrar cuenta de Mesa ' + c.numero);
            modalPagoBS.show();
        })
        .catch(() => {
            Swal.fire({ icon: 'error', title: 'No se pudo leer la cuenta', text: 'Revisa la conexión e inténtalo de nuevo.', confirmButtonColor: '#C0392B' });
        });
}

function enviarCobroCuenta(pagoInfo) {
    const c = cuentaCobro;
    const btn = document.getElementById('btnConfirmarPago');
    btn.disabled = true; // evitar doble cobro por doble toque

    const payload = Object.assign({ id_cuenta: c.idCuenta, total_esperado: c.total }, pagoInfo);

    $.ajax({
        url: 'cobrarCuenta.php',
        method: 'POST',
        contentType: 'application/json',
        data: JSON.stringify(payload),
        success: function(resp) {
            btn.disabled = false;
            if (resp.success) {
                modalPagoBS.hide();
                mostrarTicketCuenta(resp);
                cuentaActual = null;
                cuentaCobro = null;
                pendienteRegistro = null;
            } else if (resp.cuenta_cambio) {
                // Otra tablet agregó una orden: mostrar el total nuevo antes de cobrar
                modalPagoBS.hide();
                Swal.fire({ icon: 'warning', title: 'La cuenta cambió', text: resp.mensaje, confirmButtonColor: '#C0392B' })
                    .then(() => abrirModalMesa(c.idCuenta));
            } else {
                const errorEl = document.getElementById('pagoErrorMsg');
                errorEl.textContent = resp.mensaje;
                errorEl.style.display = 'block';
            }
        },
        error: function() {
            btn.disabled = false;
            modalPagoBS.hide();
            Swal.fire({ icon: 'error', title: 'No se pudo confirmar el cobro',
                text: 'Revisa en el mapa si la mesa ya quedó libre (cobrada) antes de volver a cobrar.', confirmButtonColor: '#C0392B' });
            volverAlMapa();
        }
    });
}

// Ticket de la cuenta cobrada, con todas sus órdenes
function mostrarTicketCuenta(resp) {
    const c = resp.cuenta;
    const metodoTexto = { efectivo: 'Efectivo', transferencia: 'Transferencia', tarjeta: 'Tarjeta', combinado: 'Combinado' };
    const fecha = new Date(resp.fecha.replace(' ', 'T'));

    let itemsHtml = '';
    c.ordenes.forEach(o => {
        o.items.forEach(it => {
            itemsHtml += `<div class="ticket-item"><span>${escaparHtml(it.nombre)} x${it.cantidad}</span><span>$${it.subtotal.toFixed(2)}</span></div>`;
            it.toppings.forEach(t => {
                itemsHtml += `<div class="ticket-item" style="font-size:11px; color:#888;"><span>&nbsp;&nbsp;+ ${escaparHtml(t)}</span><span></span></div>`;
            });
        });
    });

    const metodo = resp.lineas.length > 1 ? 'combinado' : resp.lineas[0].metodo;
    let pagoHtml = `<div class="ticket-dato"><b>Pago:</b> ${metodoTexto[metodo]}</div>`;
    if (resp.lineas.length > 1) {
        resp.lineas.forEach(l => {
            pagoHtml += `<div class="ticket-dato" style="font-size:11px; color:#666;"><span>&nbsp;&nbsp;${metodoTexto[l.metodo]}</span><span>$${l.monto.toFixed(2)}</span></div>`;
        });
    }
    if (resp.recibido !== null) {
        pagoHtml += `
        <div class="ticket-dato"><span>&nbsp;&nbsp;Recibido (efectivo)</span><span>$${resp.recibido.toFixed(2)}</span></div>
        <div class="ticket-dato"><span>&nbsp;&nbsp;Cambio</span><span>$${resp.cambio.toFixed(2)}</span></div>`;
    }

    document.getElementById('ticketContenido').innerHTML = `
        <div class="ticket-dato"><b>Cuenta:</b> CU-${String(c.idCuenta).padStart(4, '0')}</div>
        <div class="ticket-dato"><b>Fecha:</b> ${fecha.toLocaleDateString('es-MX')} ${fecha.toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' })}</div>
        <div class="ticket-dato"><b>Mesa:</b> ${c.numero}</div>
        <div class="ticket-dato"><b>Tipo:</b> Local</div>
        ${pagoHtml}
        <div class="ticket-divider"></div>
        ${itemsHtml}
        <div class="ticket-divider"></div>
        <div class="ticket-total"><span>TOTAL</span><span>$${resp.total.toFixed(2)}</span></div>`;

    ticketDeCuenta = true; // al cerrar el ticket se regresa al mapa de mesas
    document.getElementById('ticketOverlay').style.display = 'flex';
}

// Orden de mesa: confirma y la guarda en la cuenta (no va a cocina ni se cobra aquí)
function prepararOrdenMesa() {
    if (enviandoOrden) return;
    if (!mesaElegida && !cuentaActual) {
        Swal.fire({ icon: 'warning', title: 'Selecciona una mesa', text: 'Toca una mesa verde para abrir cuenta, o una roja para agregar a su cuenta.', confirmButtonColor: '#C0392B' });
        return;
    }
    if (carrito.length === 0) {
        Swal.fire({ icon: 'warning', title: 'El pedido esta vacio', confirmButtonColor: '#C0392B' });
        return;
    }

    const mesa = cuentaActual || mesaElegida;
    let piezas = 0;
    let total = 0;
    carrito.forEach(item => {
        piezas += item.cantidad;
        total += precioUnitarioConToppings(item) * item.cantidad;
    });

    Swal.fire({
        icon: 'question',
        title: cuentaActual ? 'Agregar a la cuenta de Mesa ' + mesa.numero : 'Abrir cuenta en Mesa ' + mesa.numero,
        text: 'Se guardarán ' + piezas + ' platillo(s) por $' + total.toFixed(2) + ' en la cuenta. Se cobra al cerrar la cuenta.',
        showCancelButton: true,
        confirmButtonText: 'Guardar en la cuenta',
        cancelButtonText: 'Revisar',
        confirmButtonColor: '#C0392B',
        cancelButtonColor: '#555'
    }).then(r => {
        if (r.isConfirmed) enviarOrdenMesa();
    });
}

function enviarOrdenMesa() {
    const mesa = cuentaActual || mesaElegida;
    const payload = {
        tipo: 'local',
        nombre_cliente: 'Local',
        direccion: '',
        telefono: '',
        id_mesa: mesa.idMesa,
        modo_cuenta: cuentaActual ? 'agregar' : 'nueva',
        id_cuenta: cuentaActual ? cuentaActual.idCuenta : 0,
        carrito: carrito
    };

    // Evitar doble envío por doble toque
    enviandoOrden = true;
    actualizarBotonRegistrar();

    $.ajax({
        url: 'registrarPedido.php',
        method: 'POST',
        contentType: 'application/json',
        data: JSON.stringify(payload),
        success: function(resp) {
            enviandoOrden = false;
            if (resp.success) {
                carrito = [];
                mesaElegida = null;
                renderCarrito();
                volverAlMapa();

                let texto = 'Orden UK-' + String(resp.idPedido).padStart(4, '0') + ' guardada en la cuenta.';
                if (resp.stock_bajo && resp.stock_bajo.length > 0) {
                    texto += '\n\nStock bajo, favor de revisar: ' + resp.stock_bajo.join(', ');
                }
                Swal.fire({
                    icon: resp.stock_bajo && resp.stock_bajo.length > 0 ? 'warning' : 'success',
                    title: 'Mesa ' + resp.numeroMesa + ': cuenta abierta',
                    text: texto,
                    confirmButtonColor: '#C0392B'
                });
            } else {
                // No se guardó: se conserva el carrito y se relee el estado real.
                // Si la mesa se ocupó o la cuenta se cerró, cargarMesas/refrescar regresan al mapa;
                // si fue otra cosa (ej. falta inventario) se sigue en la captura.
                actualizarBotonRegistrar();
                Swal.fire({ icon: 'error', title: 'No se guardó la orden', text: resp.mensaje, confirmButtonColor: '#C0392B' });
                if (cuentaActual) {
                    refrescarCuentaActual();
                } else {
                    cargarMesas();
                }
            }
        },
        error: function() {
            enviandoOrden = false;
            actualizarBotonRegistrar();
            Swal.fire({ icon: 'error', title: 'No se guardó la orden', text: 'No se pudo confirmar. Revisa en la cuenta de la mesa si la orden ya quedó guardada antes de volver a enviarla.', confirmButtonColor: '#C0392B' });
            cargarMesas();
        }
    });
}

function cambiarMetodoPago() {
    const metodo = document.getElementById('pagoMetodo').value;
    document.getElementById('pagoEfectivoSection').style.display = metodo === 'efectivo' ? 'block' : 'none';
    document.getElementById('pagoTransferenciaSection').style.display = metodo === 'transferencia' ? 'block' : 'none';
    document.getElementById('pagoTarjetaSection').style.display = metodo === 'tarjeta' ? 'block' : 'none';
    document.getElementById('pagoCombinadoSection').style.display = metodo === 'combinado' ? 'block' : 'none';
    document.getElementById('pagoErrorMsg').style.display = 'none';
    if (metodo === 'combinado') recalcularCombinado();
}

function calcularCambio() {
    const recibido = parseFloat(document.getElementById('montoRecibido').value) || 0;
    const total = pendienteRegistro ? pendienteRegistro.totalSuma : 0;
    const cambio = recibido - total;
    document.getElementById('cambioLabel').textContent = '$' + (cambio > 0 ? cambio.toFixed(2) : '0.00');
}

function filaPagoHTML() {
    return `
    <div class="fila-pago-combinado" style="border:1px solid #eee; border-radius:8px; padding:8px; margin-bottom:8px;">
        <div style="display:flex; gap:6px; align-items:center;">
            <select class="carrito-select fila-metodo" style="flex:1;" onchange="onFilaMetodoChange(this)">
                <option value="efectivo">Efectivo</option>
                <option value="transferencia">Transferencia</option>
                <option value="tarjeta">Tarjeta</option>
            </select>
            <input type="number" class="carrito-input fila-monto" placeholder="Monto" step="0.01" min="0" style="flex:1;" oninput="recalcularCombinado()">
            <button type="button" class="ci-quitar" onclick="quitarFilaPago(this)" title="Quitar"><i class="bi bi-x"></i></button>
        </div>
        <div class="fila-efectivo-extra" style="display:none; margin-top:6px;">
            <input type="number" class="carrito-input fila-recibido" placeholder="Recibido en efectivo" step="0.01" min="0" oninput="recalcularCombinado()">
            <div style="font-size:11px; color:#888; margin-top:3px;">Cambio: <span class="fila-cambio">$0.00</span></div>
        </div>
    </div>`;
}

function agregarFilaPago() {
    filaPagoContador++;
    document.getElementById('filasPagoCombinado').insertAdjacentHTML('beforeend', filaPagoHTML());
    recalcularCombinado();
}

function quitarFilaPago(btn) {
    const contenedor = document.getElementById('filasPagoCombinado');
    if (contenedor.children.length > 1) {
        btn.closest('.fila-pago-combinado').remove();
        recalcularCombinado();
    } else {
        Swal.fire({ icon: 'warning', title: 'Debe haber al menos un método', confirmButtonColor: '#C0392B' });
    }
}

function onFilaMetodoChange(select) {
    const fila = select.closest('.fila-pago-combinado');
    fila.querySelector('.fila-efectivo-extra').style.display = select.value === 'efectivo' ? 'block' : 'none';
    recalcularCombinado();
}

function recalcularCombinado() {
    const total = pendienteRegistro ? pendienteRegistro.totalSuma : 0;
    let asignado = 0;

    document.querySelectorAll('.fila-pago-combinado').forEach(fila => {
        const monto = parseFloat(fila.querySelector('.fila-monto').value) || 0;
        asignado += monto;

        if (fila.querySelector('.fila-metodo').value === 'efectivo') {
            const recibido = parseFloat(fila.querySelector('.fila-recibido').value) || 0;
            const cambio = recibido - monto;
            fila.querySelector('.fila-cambio').textContent = '$' + (cambio > 0 ? cambio.toFixed(2) : '0.00');
        }
    });

    asignado = Math.round(asignado * 100) / 100;
    const restante = Math.round((total - asignado) * 100) / 100;
    document.getElementById('combinadoAsignado').textContent = '$' + asignado.toFixed(2);
    const restanteEl = document.getElementById('combinadoRestante');
    restanteEl.textContent = '$' + restante.toFixed(2);
    restanteEl.style.color = Math.abs(restante) < 0.01 ? '#2ecc71' : '#C0392B';
}

function confirmarPago() {
    if (!pendienteRegistro) return;

    const metodo = document.getElementById('pagoMetodo').value;
    const errorEl = document.getElementById('pagoErrorMsg');
    errorEl.style.display = 'none';

    const pagoInfo = { metodo_pago: metodo };

    if (metodo === 'efectivo') {
        const recibido = parseFloat(document.getElementById('montoRecibido').value) || 0;
        if (recibido < pendienteRegistro.totalSuma - 0.01) {
            errorEl.textContent = 'El monto recibido debe ser al menos el total del pedido.';
            errorEl.style.display = 'block';
            return;
        }
        pagoInfo.monto_recibido = recibido;
        pagoInfo.cambio = Math.round((recibido - pendienteRegistro.totalSuma) * 100) / 100;
    } else if (metodo === 'combinado') {
        const pagos = [];
        let suma = 0;

        document.querySelectorAll('.fila-pago-combinado').forEach(fila => {
            const metodoFila = fila.querySelector('.fila-metodo').value;
            const monto = parseFloat(fila.querySelector('.fila-monto').value) || 0;
            suma += monto;

            const pago = { metodo: metodoFila, monto: monto };
            if (metodoFila === 'efectivo') {
                const recibido = parseFloat(fila.querySelector('.fila-recibido').value) || 0;
                pago.monto_recibido = recibido;
                pago.cambio = Math.round((recibido - monto) * 100) / 100;
            }
            pagos.push(pago);
        });

        suma = Math.round(suma * 100) / 100;
        if (Math.abs(suma - pendienteRegistro.totalSuma) > 0.01) {
            errorEl.textContent = 'La suma de los pagos ($' + suma.toFixed(2) + ') debe ser igual al total ($' + pendienteRegistro.totalSuma.toFixed(2) + ').';
            errorEl.style.display = 'block';
            return;
        }
        pagoInfo.pagos = pagos;
    }
    // transferencia y tarjeta: monto exacto, sin datos adicionales

    if (modoPago === 'cuenta') {
        enviarCobroCuenta(pagoInfo);
        return;
    }
    finalizarRegistro(pagoInfo);
}

function finalizarRegistro(pagoInfo) {
    const { tipo, nombre, direccion, telefono, idMesa, mesaLabel, totalSuma } = pendienteRegistro;

    const ahora = new Date();
    const fecha = ahora.toLocaleDateString('es-MX');
    const hora = ahora.toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' });
    const folio = 'UK-' + String(Math.floor(Math.random() * 9000) + 1000);

    let itemsHtml = '';
    carrito.forEach(item => {
        const precioUnitario = precioUnitarioConToppings(item);
        const sub = precioUnitario * item.cantidad;

        let toppingsTicket = '';
        if (item.toppings && item.toppings.length > 0) {
            item.toppings.forEach(t => {
                toppingsTicket += `
        <div class="ticket-item" style="font-size:11px; color:#888;">
            <span>&nbsp;&nbsp;+ ${t.nombre}</span>
            <span>$${parseFloat(t.precio).toFixed(2)}</span>
        </div>`;
            });
        }

        itemsHtml += `
        <div class="ticket-item">
            <span>${item.nombre} x${item.cantidad}</span>
            <span>$${sub.toFixed(2)}</span>
        </div>${toppingsTicket}`;
    });

    const tipoLabels = { local: 'Local', llevar: 'Para llevar', domicilio: 'Domicilio' };
    const pagoLabels = { efectivo: 'Efectivo', transferencia: 'Transferencia', tarjeta: 'Tarjeta', combinado: 'Combinado' };
    const metodoTexto = { efectivo: 'Efectivo', transferencia: 'Transferencia', tarjeta: 'Tarjeta' };

    let domicilioHtml = '';
    if (tipo === 'domicilio' && direccion) {
        domicilioHtml = `<div class="ticket-dato"><b>Direccion:</b> ${direccion}</div>`;
        if (telefono) domicilioHtml += `<div class="ticket-dato"><b>Tel:</b> ${telefono}</div>`;
    }

    let pagoHtml = `<div class="ticket-dato"><b>Pago:</b> ${pagoLabels[pagoInfo.metodo_pago]}</div>`;
    if (pagoInfo.metodo_pago === 'efectivo') {
        pagoHtml += `
        <div class="ticket-dato"><span>&nbsp;&nbsp;Recibido</span><span>$${pagoInfo.monto_recibido.toFixed(2)}</span></div>
        <div class="ticket-dato"><span>&nbsp;&nbsp;Cambio</span><span>$${pagoInfo.cambio.toFixed(2)}</span></div>`;
    } else if (pagoInfo.metodo_pago === 'combinado') {
        pagoInfo.pagos.forEach(p => {
            pagoHtml += `<div class="ticket-dato" style="font-size:11px; color:#666;"><span>&nbsp;&nbsp;${metodoTexto[p.metodo]}</span><span>$${p.monto.toFixed(2)}</span></div>`;
            if (p.metodo === 'efectivo') {
                pagoHtml += `<div class="ticket-dato" style="font-size:10px; color:#999;"><span>&nbsp;&nbsp;&nbsp;&nbsp;Cambio</span><span>$${p.cambio.toFixed(2)}</span></div>`;
            }
        });
    }

    document.getElementById('ticketContenido').innerHTML = `
        <div class="ticket-dato"><b>Folio:</b> <span id="ticketFolio">${folio}</span></div>
        <div class="ticket-dato"><b>Fecha:</b> ${fecha} ${hora}</div>
        ${tipo === 'local' ? `<div class="ticket-dato"><b>Mesa:</b> ${mesaLabel}</div>` : `<div class="ticket-dato"><b>Cliente:</b> ${nombre}</div>`}
        <div class="ticket-dato"><b>Tipo:</b> ${tipoLabels[tipo]}</div>
        ${pagoHtml}
        ${domicilioHtml}
        <div class="ticket-divider"></div>
        ${itemsHtml}
        <div class="ticket-divider"></div>
        <div class="ticket-total">
            <span>TOTAL</span>
            <span>$${totalSuma.toFixed(2)}</span>
        </div>`;

    modalPagoBS.hide();
    ticketDeCuenta = false; // ticket de llevar/domicilio: al cerrarlo se regresa al inicio
    document.getElementById('ticketOverlay').style.display = 'flex';

    const payload = Object.assign({
        tipo: tipo,
        nombre_cliente: nombre,
        direccion: direccion,
        telefono: telefono,
        id_mesa: idMesa,
        carrito: carrito
    }, pagoInfo);

    // Guardar pedido en la BD y reemplazar folio temporal por el real
    $.ajax({
        url: 'registrarPedido.php',
        method: 'POST',
        contentType: 'application/json',
        data: JSON.stringify(payload),
        success: function(resp) {
            if (resp.success) {
                const folioReal = 'UK-' + String(resp.idPedido).padStart(4, '0');
                document.getElementById('ticketFolio').textContent = folioReal;

                // Avisar si algún ingrediente quedó en stock bajo
                if (resp.stock_bajo && resp.stock_bajo.length > 0) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Stock bajo, favor de revisar',
                        text: resp.stock_bajo.join(', '),
                        confirmButtonColor: '#C0392B'
                    });
                }
            } else {
                // No se guardó: ocultar el ticket y conservar el carrito para corregirlo
                document.getElementById('ticketOverlay').style.display = 'none';
                Swal.fire({ icon: 'error', title: 'Error al registrar el pedido', text: resp.mensaje, confirmButtonColor: '#C0392B' });
            }
        },
        error: function() {
            // Sin respuesta válida no hay confirmación: conservar el carrito
            document.getElementById('ticketOverlay').style.display = 'none';
            Swal.fire({ icon: 'error', title: 'Error al registrar el pedido', text: 'No se pudo confirmar la venta. Revisa la conexión y el módulo de ventas antes de volver a cobrar.', confirmButtonColor: '#C0392B' });
        }
    });
}

function cerrarTicket() {
    document.getElementById('ticketOverlay').style.display = 'none';
    pendienteRegistro = null;
    limpiarPedido();
    // Mesa cobrada: de vuelta al mapa (ya en verde). Llevar/domicilio: a la pantalla de inicio.
    if (ticketDeCuenta) {
        irAMesas();
    } else {
        mostrarPantalla('inicio');
    }
}
