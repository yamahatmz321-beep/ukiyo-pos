let carrito = [];
let modalActual = {};
let modalBS;
let modalPagoBS;
let pendienteRegistro = null;
let filaPagoContador = 0;

document.addEventListener('DOMContentLoaded', function() {
    modalBS = new bootstrap.Modal(document.getElementById('modalPlatillo'));
    modalPagoBS = new bootstrap.Modal(document.getElementById('modalPago'));
});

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
    const mesaSelect = document.getElementById('mesaSelect');
    if (tipo === 'local') {
        camposCliente.style.display = 'none';
        camposDomicilio.style.display = 'none';
        mesaSelect.style.display = 'block';
    } else {
        camposCliente.style.display = 'flex';
        camposDomicilio.style.display = tipo === 'domicilio' ? 'flex' : 'none';
        mesaSelect.style.display = 'none';
    }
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
    const nombre = tipo !== 'local' ? document.getElementById('nombreCliente').value.trim() : 'Local';
    const mesaSel = document.getElementById('mesaSelect');
    const idMesa = tipo === 'local' ? mesaSel.value : null;
    const mesaLabel = tipo === 'local' ? mesaSel.options[mesaSel.selectedIndex].text : '';

    if (tipo === 'local' && !idMesa) {
        Swal.fire({ icon: 'warning', title: 'Selecciona una mesa', confirmButtonColor: '#C0392B' });
        return;
    }
    if (tipo !== 'local' && !nombre) {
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

    // Reiniciar el modal de pago con los datos de este pedido
    document.getElementById('pagoTotalLabel').textContent = '$' + totalSuma.toFixed(2);
    document.getElementById('pagoMetodo').value = 'efectivo';
    document.getElementById('montoRecibido').value = '';
    document.getElementById('cambioLabel').textContent = '$0.00';
    document.getElementById('pagoErrorMsg').style.display = 'none';
    document.getElementById('filasPagoCombinado').innerHTML = '';
    filaPagoContador = 0;
    agregarFilaPago();
    agregarFilaPago();
    cambiarMetodoPago();

    modalPagoBS.show();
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
    carrito = [];
    pendienteRegistro = null;
    renderCarrito();
    const nc = document.getElementById('nombreCliente');
    const dir = document.getElementById('direccion');
    const tel = document.getElementById('telefono');
    if (nc) nc.value = '';
    if (dir) dir.value = '';
    if (tel) tel.value = '';
    document.getElementById('tipoServicio').value = 'local';
    document.getElementById('camposCliente').style.display = 'none';
    document.getElementById('camposDomicilio').style.display = 'none';
    document.getElementById('mesaSelect').value = '';
    document.getElementById('mesaSelect').style.display = 'block';
}