<?php
session_start();
include 'conexion.php';

// Solo chef, admin y superadmin pueden ver la cocina
if (!isset($_SESSION['idUsuario']) || !in_array($_SESSION['rol'], ['chef', 'admin', 'superadmin'])) {
    header('Location: login.php');
    exit();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ukiyo | Cocina</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <style>
        :root {
            --rojo: #C0392B;
            --rojo-oscuro: #922b21;
            --naranja: #e67e22;
            --naranja-oscuro: #ca6f1e;
            --verde: #27ae60;
            --verde-oscuro: #1e8449;
            --negro: #1a1a1a;
            --gris-fondo: #f0f0f0;
            --muted: #aaaaaa;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            background: var(--gris-fondo);
            font-family: 'Segoe UI', sans-serif;
            color: var(--negro);
            min-height: 100vh;
        }

        /* ── Navbar ── */
        .navbar-cocina {
            background: var(--negro);
            border-bottom: 3px solid var(--rojo);
            height: 60px;
            display: grid;
            grid-template-columns: 1fr auto 1fr;
            align-items: center;
            padding: 0 24px;
        }

        /* Izquierda: título */
        .nav-titulo {
            color: white;
            font-size: 15px;
            font-weight: 800;
            letter-spacing: 1px;
        }
        .nav-titulo span {
            color: var(--muted);
            font-size: 9px;
            font-weight: 400;
            letter-spacing: 2px;
            text-transform: uppercase;
            display: block;
            margin-top: 1px;
        }

        /* Centro: reloj */
        .nav-reloj {
            color: white;
            font-size: 22px;
            font-weight: 700;
            letter-spacing: 3px;
            font-variant-numeric: tabular-nums;
        }

        /* Derecha: controles */
        .nav-der {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 12px;
        }
        .nav-refresh {
            font-size: 11px;
            color: var(--muted);
        }
        .btn-volver {
            background: transparent;
            border: 1px solid #444;
            color: #aaa;
            font-size: 12px;
            padding: 5px 12px;
            border-radius: 4px;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 5px;
            transition: all 0.2s;
        }
        .btn-volver:hover { border-color: var(--rojo); color: var(--rojo); }
        .btn-salir-cocina {
            background: var(--rojo);
            border: 1px solid var(--rojo);
            color: white;
            font-size: 12px;
            padding: 5px 12px;
            border-radius: 4px;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 5px;
            transition: background 0.2s;
        }
        .btn-salir-cocina:hover { background: var(--rojo-oscuro); border-color: var(--rojo-oscuro); }

        /* ── Grid ── */
        .pedidos-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 16px;
            padding: 20px;
        }

        /* ── Tarjeta ── */
        .pedido-card {
            background: white;
            border-radius: 12px;
            overflow: hidden;
            border: 2px solid transparent;
            box-shadow: 0 1px 4px rgba(0,0,0,0.08);
        }
        .pedido-card.preparando {
            border-color: var(--naranja);
            box-shadow: 0 4px 12px rgba(230,126,34,0.2);
        }

        /* Cabecera de tarjeta */
        .card-head {
            background: var(--negro);
            color: white;
            padding: 12px 16px;
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
        }
        .card-folio { font-size: 10px; color: var(--muted); margin-bottom: 2px; letter-spacing: 0.5px; }
        .card-identificador { font-size: 17px; font-weight: 800; }
        .card-tipo { font-size: 11px; color: var(--muted); margin-top: 2px; }

        .card-meta { text-align: right; }
        .badge-estado {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .badge-pendiente  { background: #333; color: #ccc; }
        .badge-preparando { background: var(--naranja); color: white; }

        .card-minutos {
            font-size: 12px;
            font-weight: 700;
            margin-top: 6px;
        }

        /* Lista de platillos */
        .platillos-lista { padding: 12px 16px; }
        .platillo-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 8px 0;
            border-bottom: 1px solid #f5f5f5;
        }
        .platillo-item:last-child { border-bottom: none; }

        .badge-primero {
            background: rgba(192,57,43,0.1);
            color: var(--rojo);
            font-size: 9px;
            font-weight: 800;
            padding: 2px 7px;
            border-radius: 10px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            white-space: nowrap;
        }
        .platillo-nombre { font-size: 13px; flex: 1; font-weight: 500; }
        .platillo-cant {
            font-size: 12px;
            font-weight: 700;
            color: var(--rojo);
            background: rgba(192,57,43,0.08);
            padding: 2px 8px;
            border-radius: 10px;
        }

        /* Pie de tarjeta */
        .card-foot { padding: 12px 16px; border-top: 1px solid #f0f0f0; }

        .btn-accion {
            width: 100%;
            padding: 10px;
            border: none;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            transition: background 0.2s;
        }
        .btn-preparando { background: var(--naranja); color: white; }
        .btn-preparando:hover { background: var(--naranja-oscuro); }
        .btn-listo { background: var(--verde); color: white; }
        .btn-listo:hover { background: var(--verde-oscuro); }

        /* Sin pedidos */
        .sin-pedidos {
            grid-column: 1 / -1;
            text-align: center;
            padding: 80px 20px;
        }
        .sin-pedidos i { font-size: 64px; color: #ddd; }
        .sin-pedidos-titulo { font-size: 20px; font-weight: 700; color: #aaa; margin-top: 16px; }
        .sin-pedidos-sub { font-size: 13px; color: #ccc; margin-top: 6px; }
    </style>
</head>
<body>

<nav class="navbar-cocina">
    <!-- Izquierda: logo + título -->
    <div style="display:flex; align-items:center; gap:10px;">
        <img src="assets/logo.png" alt="Ukiyo" style="width:36px; height:36px; object-fit:contain;">
        <div class="nav-titulo">
            COCINA — UKIYO
            <span>Restaurante Japonés</span>
        </div>
    </div>

    <!-- Centro: reloj en tiempo real -->
    <div class="nav-reloj" id="reloj">00:00:00</div>

    <!-- Derecha: contador, volver y cerrar sesión -->
    <div class="nav-der">
        <span class="nav-refresh" id="navRefresh">Actualiza en 30s</span>
        <a href="index.php" class="btn-volver">
            <i class="bi bi-arrow-left"></i> Volver
        </a>
        <a href="cerrarSesion.php" class="btn-salir-cocina">
            <i class="bi bi-box-arrow-right"></i> Cerrar sesión
        </a>
    </div>
</nav>

<div class="pedidos-grid" id="pedidosGrid">
    <!-- Cargando... -->
    <div class="sin-pedidos">
        <i class="bi bi-arrow-repeat" style="color:#ddd; font-size:48px;"></i>
        <div class="sin-pedidos-titulo" style="color:#ccc;">Cargando pedidos...</div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
    const TIPO_LABEL = { local: 'Local', llevar: 'Para llevar', domicilio: 'Domicilio' };

    // ── Reloj en tiempo real ──────────────────────────────────────────────────
    function actualizarReloj() {
        const ahora = new Date();
        const h = String(ahora.getHours()).padStart(2, '0');
        const m = String(ahora.getMinutes()).padStart(2, '0');
        const s = String(ahora.getSeconds()).padStart(2, '0');
        $('#reloj').text(h + ':' + m + ':' + s);
    }
    setInterval(actualizarReloj, 1000);
    actualizarReloj();

    // ── Auto-refresh cada 30 segundos ────────────────────────────────────────
    let cuenta = 10;
    setInterval(function() {
        cuenta--;
        $('#navRefresh').text('Actualiza en ' + cuenta + 's');
        if (cuenta <= 0) {
            cuenta = 10;
            cargarPedidos();
        }
    }, 1000);

    // ── Cargar pedidos via AJAX ───────────────────────────────────────────────
    function cargarPedidos() {
        $.getJSON('obtenerPedidosCocina.php', function(data) {
            if (data.success) {
                renderPedidos(data.pedidos);
            }
        });
    }

    // ── Renderizar tarjetas ───────────────────────────────────────────────────
    function renderPedidos(pedidos) {
        const grid = $('#pedidosGrid');

        if (pedidos.length === 0) {
            grid.html(`
                <div class="sin-pedidos">
                    <i class="bi bi-check-circle"></i>
                    <div class="sin-pedidos-titulo">Sin pedidos pendientes</div>
                    <div class="sin-pedidos-sub">La cocina está al día</div>
                </div>
            `);
            return;
        }

        let html = '';
        pedidos.forEach(function(p) {
            // Color según minutos de espera
            let colorMin = '#27ae60';
            if (p.minutos >= 20)      colorMin = '#C0392B';
            else if (p.minutos >= 10) colorMin = '#e67e22';

            // Platillos
            let platillosHtml = '';
            p.platillos.forEach(function(d, i) {
                const primero = (i === 0 && p.platillos.length > 1)
                    ? '<span class="badge-primero">PRIMERO</span>' : '';
                platillosHtml += `
                    <div class="platillo-item">
                        ${primero}
                        <span class="platillo-nombre">${d.nombre}</span>
                        <span class="platillo-cant">x${d.cantidad}</span>
                    </div>`;
            });

            // Botón según estado
            const boton = p.estado === 'pendiente'
                ? `<button class="btn-accion btn-preparando" onclick="cambiarEstado(${p.idPedido}, 'preparando')">
                       <i class="bi bi-fire"></i> Preparando
                   </button>`
                : `<button class="btn-accion btn-listo" onclick="cambiarEstado(${p.idPedido}, 'listo')">
                       <i class="bi bi-check-lg"></i> Listo
                   </button>`;

            html += `
            <div class="pedido-card ${p.estado}" id="pedido_${p.idPedido}">
                <div class="card-head">
                    <div>
                        <div class="card-folio">#${p.folio}</div>
                        <div class="card-identificador">${p.identificador}</div>
                        <div class="card-tipo">${TIPO_LABEL[p.tipo] || p.tipo}</div>
                    </div>
                    <div class="card-meta">
                        <span class="badge-estado badge-${p.estado}">${p.estado}</span>
                        <div class="card-minutos" style="color:${colorMin};">
                            <i class="bi bi-clock"></i> hace ${p.minutos} min
                        </div>
                    </div>
                </div>
                <div class="platillos-lista">${platillosHtml}</div>
                <div class="card-foot">${boton}</div>
            </div>`;
        });

        grid.html(html);
    }

    // ── Cambiar estado de pedido ──────────────────────────────────────────────
    function cambiarEstado(idPedido, estado) {
        $.ajax({
            type: 'POST',
            url: 'actualizarEstadoPedido.php',
            contentType: 'application/json',
            data: JSON.stringify({ idPedido: idPedido, estado: estado }),
            dataType: 'json',
            success: function(data) {
                if (data.success) {
                    const card = $('#pedido_' + idPedido);
                    if (estado === 'preparando') {
                        // Solo cambia el botón y el badge en ESTA tarjeta, sin re-renderizar nada
                        card.removeClass('pendiente').addClass('preparando');
                        card.find('.badge-estado')
                            .removeClass('badge-pendiente')
                            .addClass('badge-preparando')
                            .text('preparando');
                        card.find('.card-foot').html(`
                            <button class="btn-accion btn-listo" onclick="cambiarEstado(${idPedido}, 'listo')">
                                <i class="bi bi-check-lg"></i> Listo
                            </button>
                        `);
                    } else if (estado === 'listo') {
                        // El pedido desaparece, y si ya no quedan tarjetas carga el mensaje vacío
                        card.fadeOut(300, function() {
                            $(this).remove();
                            if ($('.pedido-card').length === 0) cargarPedidos();
                        });
                    }
                } else {
                    Swal.fire({ icon: 'error', title: 'Error', text: data.mensaje || 'Error desconocido', confirmButtonColor: '#C0392B' });
                }
            },
            error: function() {
                Swal.fire({ icon: 'error', title: 'Error de conexión', confirmButtonColor: '#C0392B' });
            }
        });
    }

    // Cargar al iniciar la página
    $(document).ready(function() {
        cargarPedidos();
    });
</script>

</body>
</html>
