<?php
session_start();
include 'conexion.php';

if (!isset($_SESSION['idUsuario']) || $_SESSION['rol'] !== 'empleado') {
    header('Location: login.php');
    exit();
}

$categorias = mysqli_query($conn, "SELECT * FROM categorias ORDER BY nombre");
$platillos = mysqli_query($conn, "SELECT p.*, c.nombre as categoria, s.nombre as subcategoria, COALESCE(s.permite_toppings, 0) as permite_toppings FROM platillos p JOIN categorias c ON p.idCategoria = c.idCategoria LEFT JOIN subcategorias s ON p.idSubcategoria = s.idSubcategoria WHERE p.disponible = 1 ORDER BY c.nombre, p.nombre");

$toppings_query = mysqli_query($conn, "SELECT * FROM toppings WHERE disponible = 1 ORDER BY nombre");
$lista_toppings = [];
while ($t = mysqli_fetch_assoc($toppings_query)) {
    $lista_toppings[] = $t;
}

$subcats_query = mysqli_query($conn, "SELECT s.*, c.nombre as categoria FROM subcategorias s JOIN categorias c ON s.idCategoria = c.idCategoria ORDER BY c.nombre, s.nombre");
$subcategorias_por_categoria = [];
while ($s = mysqli_fetch_assoc($subcats_query)) {
    $subcategorias_por_categoria[$s['categoria']][] = $s['nombre'];
}

// Las mesas y su estado se cargan con obtenerMesas.php (empleado.js) para que siempre estén al día

$lista_platillos = [];
while ($p = mysqli_fetch_assoc($platillos)) {
    $lista_platillos[] = $p;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ukiyo | Panel Empleado</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link rel="stylesheet" href="estilos_empleado.css?v=5">
</head>
<body>

<nav class="navbar-ukiyo d-flex align-items-center justify-content-between px-3 px-md-4">
    <a class="navbar-brand-ukiyo" href="#">
        <div class="brand-icon"><img src="assets/logo.png" alt="Ukiyo" style="width:36px; height:36px; object-fit:contain;"></div>
        <div class="brand-text">
            <span class="brand-name">UKIYO</span>
            <span class="brand-sub">Restaurante Japonés</span>
        </div>
    </a>
    <div class="d-flex align-items-center gap-3">
        <!-- Regresa a la pantalla principal (se oculta cuando ya estás en ella) -->
        <button type="button" class="btn-salir btn-inicio-nav" id="btnInicioNav" onclick="irAInicio()" style="display:none;">
            <i class="bi bi-house-door"></i> Inicio
        </button>
        <div class="usuario-badge">
            <div class="avatar"><?php echo strtoupper(substr($_SESSION['nombre'], 0, 1)); ?></div>
            <span class="d-none d-md-inline" style="color:#ccc; font-size:13px;"><?php echo $_SESSION['nombre']; ?></span>
        </div>
        <a href="cerrarSesion.php" class="btn-salir"><i class="bi bi-box-arrow-right"></i> Salir</a>
    </div>
</nav>

<!-- Tipo de servicio elegido en la pantalla de inicio (local / llevar / domicilio) -->
<input type="hidden" id="tipoServicio" value="local">

<!-- ═══ PANTALLA 1: inicio, elegir tipo de servicio ═══ -->
<div id="pantallaInicio" class="pantalla-emp">
    <div class="inicio-titulo">¿Qué tipo de pedido?</div>
    <div class="inicio-opciones">
        <button type="button" class="inicio-opcion" onclick="elegirTipo('local')">
            <i class="bi bi-shop"></i>
            <span class="inicio-opcion-nombre">Local</span>
            <span class="inicio-opcion-desc">Mesas: abrir cuenta, agregar platillos y cerrar mesa</span>
        </button>
        <button type="button" class="inicio-opcion" onclick="elegirTipo('llevar')">
            <i class="bi bi-bag"></i>
            <span class="inicio-opcion-nombre">Para llevar</span>
            <span class="inicio-opcion-desc">Se cobra al registrar</span>
        </button>
        <button type="button" class="inicio-opcion" onclick="elegirTipo('domicilio')">
            <i class="bi bi-truck"></i>
            <span class="inicio-opcion-nombre">Domicilio</span>
            <span class="inicio-opcion-desc">Se cobra al registrar</span>
        </button>
    </div>
</div>

<!-- ═══ PANTALLA 2: mapa de mesas (Local). Verde = libre, rojo = con orden guardada ═══ -->
<div id="pantallaMesas" class="pantalla-emp" style="display:none;">
    <div class="pantalla-cabecera">
        <button type="button" class="btn-volver-emp" onclick="irAInicio()"><i class="bi bi-arrow-left"></i> Inicio</button>
        <span class="pantalla-titulo">Mesas</span>
        <span class="mesas-leyenda">
            <span class="mesa-dot mesa-dot-libre"></span> Libre
            <span class="mesa-dot mesa-dot-ocupada"></span> Con orden
        </span>
    </div>
    <div class="mesas-grid mesas-grid-grande" id="mesasGrid">
        <div class="mesas-cargando">Cargando mesas...</div>
    </div>
</div>

<!-- ═══ PANTALLA 3: captura del pedido (catálogo + pedido actual) ═══ -->
<div class="emp-layout" id="pantallaPedido" style="display:none;">

    <div class="catalogo-panel">

        <div class="filtros-bar">
            <button class="filtro-btn active" onclick="filtrar('todos', this)">Todos</button>
            <?php mysqli_data_seek($categorias, 0); while ($cat = mysqli_fetch_assoc($categorias)): ?>
            <button class="filtro-btn" onclick="filtrar('<?php echo $cat['nombre']; ?>', this)"><?php echo $cat['nombre']; ?></button>
            <?php endwhile; ?>
        </div>

        <div class="subfiltros-bar" id="subfiltrosBar" style="display:none;">
            <button class="subfiltro-btn active" onclick="filtrarSub('todos', this)">Todos</button>
            <?php foreach ($subcategorias_por_categoria as $catNombre => $subs): ?>
                <?php foreach ($subs as $subNombre): ?>
                <button class="subfiltro-btn" data-cat="<?php echo $catNombre; ?>" onclick="filtrarSub('<?php echo $subNombre; ?>', this)" style="display:none;"><?php echo $subNombre; ?></button>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </div>

        <div class="platillos-grid" id="platillosGrid">
            <?php foreach ($lista_platillos as $p): ?>
            <div class="platillo-card"
                data-categoria="<?php echo $p['categoria']; ?>"
                data-nombre="<?php echo htmlspecialchars($p['nombre']); ?>"
                data-precio="<?php echo $p['precio']; ?>"
                data-id="<?php echo $p['idPlatillo']; ?>"
                data-subcat="<?php echo $p['subcategoria'] ?? ''; ?>"
                data-imagen="<?php echo $p['imagen'] ?? ''; ?>"
                data-toppings="<?php echo $p['permite_toppings']; ?>"                onclick="abrirModal(this)">
                <div class="platillo-cat-tag"><?php echo $p['subcategoria'] ?? $p['categoria']; ?></div>
                <?php if (!empty($p['imagen'])): ?>
                    <img src="uploads/platillos/<?php echo $p['imagen']; ?>" class="platillo-img" alt="<?php echo $p['nombre']; ?>">
                <?php else: ?>
                    <div class="platillo-img-placeholder"><i class="bi bi-egg-fried"></i></div>
                <?php endif; ?>
                <div class="platillo-nombre"><?php echo $p['nombre']; ?></div>
            </div>
            <?php endforeach; ?>

            <?php if (empty($lista_platillos)): ?>
            <div style="grid-column: 1/-1; text-align:center; padding:40px; color:#aaa;">
                <i class="bi bi-egg-fried" style="font-size:40px;"></i>
                <p style="margin-top:12px;">No hay platillos disponibles</p>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="carrito-panel">
        <div class="carrito-header">
            <i class="bi bi-receipt"></i> Pedido actual
            <span class="carrito-count" id="carritoCount">0</span>
        </div>

        <div class="carrito-datos">
            <!-- De qué es este pedido (Mesa 3 · cuenta nueva, Para llevar...) y regreso -->
            <div class="pedido-contexto">
                <button type="button" class="btn-volver-emp" id="btnVolverPedido" onclick="volverDesdePedido()">
                    <i class="bi bi-arrow-left"></i> <span id="btnVolverTexto">Inicio</span>
                </button>
                <span class="pedido-contexto-titulo" id="contextoTitulo"></span>
            </div>

            <!-- Al agregar platillos a una mesa: lo ya guardado, solo lectura -->
            <div id="cuentaPanel" class="cuenta-panel" style="display:none;">
                <div class="cuenta-panel-sub">Ya guardado en la cuenta (no se puede modificar). Lo nuevo se agrega como otra orden.</div>
                <div class="cuenta-enviado" id="cuentaEnviado"></div>
                <div class="cuenta-total-acumulado">
                    <span>Total de la cuenta</span>
                    <span id="cuentaTotal">$0.00</span>
                </div>
            </div>
            <div id="camposCliente" style="display:none; flex-direction:column; gap:8px;">
                <input type="text" class="carrito-input" id="nombreCliente" placeholder="Nombre del cliente">
                <div id="camposDomicilio" style="display:none; flex-direction:column; gap:8px;">
                    <input type="text" class="carrito-input" id="direccion" placeholder="Direccion de entrega">
                    <input type="text" class="carrito-input" id="telefono" placeholder="Telefono de contacto">
                </div>
            </div>
        </div>

        <div class="carrito-items" id="carritoItems">
            <div class="carrito-vacio" id="carritoVacio">
                <i class="bi bi-basket" style="font-size:32px; color:#ccc;"></i>
                <p style="color:#aaa; font-size:13px; margin-top:8px;">Sin platillos aun</p>
            </div>
        </div>

        <div class="carrito-footer">
            <div class="carrito-total">
                <span>Total</span>
                <span id="totalCarrito">$0.00</span>
            </div>
            <button class="btn-registrar" id="btnRegistrar" onclick="prepararRegistro()">
                <i class="bi bi-printer"></i> Registrar y generar ticket
            </button>
            <button class="btn-limpiar" onclick="limpiarCarrito()">
                <i class="bi bi-trash"></i> Cancelar pedido
            </button>
        </div>
    </div>
</div>

<div class="modal fade" id="modalPlatillo" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-ukiyo">
            <div class="modal-header-ukiyo">
                <div id="modalImagenWrap" style="width:56px; height:56px; border-radius:10px; overflow:hidden; flex-shrink:0; background:#f0f0f0; display:flex; align-items:center; justify-content:center;">
                    <img id="modalImagen" src="" alt="" style="width:100%; height:100%; object-fit:cover; display:none;">
                    <i class="bi bi-egg-fried" id="modalIcono" style="font-size:28px; color:#ccc;"></i>
                </div>
                <div>
                    <div class="modal-nombre" id="modalNombre"></div>
                    <div class="modal-subcat" id="modalSubcat"></div>
                </div>
                <button type="button" class="btn-close-ukiyo" data-bs-dismiss="modal"><i class="bi bi-x-lg"></i></button>
            </div>
            <div class="modal-body p-4">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <span style="font-size:22px; font-weight:800; color:#C0392B;" id="modalPrecio"></span>
                    <div class="cantidad-control">
                        <button onclick="cambiarCantidad(-1)">-</button>
                        <span id="modalCantidad">1</span>
                        <button onclick="cambiarCantidad(1)">+</button>
                    </div>
                </div>

                <div id="modalToppingsSection" style="display:none;">
                    <label class="form-label" style="font-size:12px; text-transform:uppercase; letter-spacing:0.5px; color:#888; font-weight:700;">Toppings extra</label>
                    <div id="modalToppingsList" class="mb-3"></div>
                </div>

                <button class="btn-agregar-carrito" onclick="agregarAlCarrito()">
                    <i class="bi bi-plus-circle"></i> Agregar al pedido
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Mesa con orden guardada: ver la cuenta, agregar más platillos o cerrar mesa (cobrar) -->
<div class="modal fade" id="modalMesa" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-ukiyo">
            <div class="modal-header-ukiyo">
                <div>
                    <div class="modal-nombre" id="modalMesaTitulo">Mesa</div>
                    <div class="modal-subcat">Cuenta abierta</div>
                </div>
                <button type="button" class="btn-close-ukiyo" data-bs-dismiss="modal"><i class="bi bi-x-lg"></i></button>
            </div>
            <div class="modal-body p-4">
                <div class="cuenta-enviado cuenta-enviado-modal" id="modalMesaOrdenes"></div>
                <div class="cuenta-total-acumulado mb-3" style="font-size:16px;">
                    <span>Total de la cuenta</span>
                    <span id="modalMesaTotal">$0.00</span>
                </div>
                <button type="button" class="btn-agregar-carrito mb-2" onclick="agregarMasPlatillos()">
                    <i class="bi bi-plus-circle"></i> Agregar más platillos
                </button>
                <button type="button" class="btn-cobrar-cuenta" onclick="cerrarMesa()">
                    <i class="bi bi-cash-coin"></i> Cerrar mesa (cobrar cuenta)
                </button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalPago" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-ukiyo">
            <div class="modal-header-ukiyo">
                <div>
                    <div class="modal-nombre">Método de pago</div>
                    <div class="modal-subcat">Total a cobrar: <span id="pagoTotalLabel">$0.00</span></div>
                </div>
                <button type="button" class="btn-close-ukiyo" data-bs-dismiss="modal"><i class="bi bi-x-lg"></i></button>
            </div>
            <div class="modal-body p-4">
                <label class="form-label" style="font-size:12px; text-transform:uppercase; letter-spacing:0.5px; color:#888; font-weight:700;">Selecciona el método</label>
                <select class="carrito-select mb-3" id="pagoMetodo" onchange="cambiarMetodoPago()">
                    <option value="efectivo">Efectivo</option>
                    <option value="transferencia">Transferencia</option>
                    <option value="tarjeta">Tarjeta</option>
                    <option value="combinado">Combinado (varios métodos)</option>
                </select>

                <div id="pagoEfectivoSection">
                    <label class="form-label" style="font-size:12px;">Monto recibido</label>
                    <input type="number" class="carrito-input mb-2" id="montoRecibido" step="0.01" min="0" placeholder="0.00" oninput="calcularCambio()">
                    <div style="font-size:13px; font-weight:700; display:flex; justify-content:space-between; padding:4px 0;">
                        <span>Cambio a regresar:</span>
                        <span id="cambioLabel" style="color:#C0392B;">$0.00</span>
                    </div>
                </div>

                <div id="pagoTransferenciaSection" style="display:none; font-size:12px; color:#888;">
                    El pago se recibirá por transferencia por el monto exacto, no requiere cambio.
                </div>

                <div id="pagoTarjetaSection" style="display:none; font-size:12px; color:#888;">
                    El pago se cobrará con tarjeta por el monto exacto, no requiere cambio.
                </div>

                <div id="pagoCombinadoSection" style="display:none;">
                    <div id="filasPagoCombinado"></div>
                    <button type="button" class="btn-limpiar" style="margin-top:4px;" onclick="agregarFilaPago()">
                        <i class="bi bi-plus"></i> Agregar método
                    </button>
                    <div style="font-size:12px; margin-top:12px; display:flex; justify-content:space-between; color:#555;">
                        <span>Asignado:</span>
                        <span id="combinadoAsignado">$0.00</span>
                    </div>
                    <div style="font-size:12px; display:flex; justify-content:space-between; font-weight:700;">
                        <span>Restante:</span>
                        <span id="combinadoRestante">$0.00</span>
                    </div>
                </div>

                <div id="pagoErrorMsg" style="display:none; font-size:12px; color:#C0392B; margin-top:10px; font-weight:600;"></div>

                <button class="btn-agregar-carrito mt-3" id="btnConfirmarPago" onclick="confirmarPago()">
                    <i class="bi bi-check-circle"></i> Confirmar y registrar pedido
                </button>
            </div>
        </div>
    </div>
</div>

<div id="ticketOverlay" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.7); z-index:9999; align-items:center; justify-content:center;">
    <div class="ticket-container">
        <div class="ticket-header">
            <div style="font-size:22px; font-weight:900; letter-spacing:2px;">UKIYO</div>
            <div style="font-size:11px; color:#777; letter-spacing:1px;">RESTAURANTE JAPONÉS</div>
            <div class="ticket-divider"></div>
        </div>
        <div id="ticketContenido"></div>
        <div class="ticket-divider"></div>
        <div style="text-align:center; font-size:11px; color:#888; margin-top:8px;">Gracias por su visita</div>
        <div style="text-align:center; font-size:10px; color:#bbb; margin-top:4px;">Ukiyo - Restaurante Japonés</div>
        <div class="ticket-acciones">
            <button class="btn-ticket-imprimir" onclick="window.print()"><i class="bi bi-printer"></i> Imprimir</button>
            <button class="btn-ticket-cerrar" onclick="cerrarTicket()"><i class="bi bi-x"></i> Cerrar</button>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.8/dist/umd/popper.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.min.js"></script>
<script>
const TOPPINGS_DISPONIBLES = <?php echo json_encode($lista_toppings); ?>;
</script>
<script src="empleado.js?v=6"></script>

</body>
</html>