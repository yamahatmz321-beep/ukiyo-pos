<?php
include 'datos_reporte.php';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ukiyo | Reportes de ventas</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../estilos.css">
    <style>
        /* Barras del desglose por método */
        .barra { height: 8px; background: #f0f0f0; border-radius: 4px; overflow: hidden; min-width: 80px; }
        .barra span { display: block; height: 100%; background: var(--rojo); }
        .metodo-efectivo .barra span { background: #1e8449; }
        .metodo-transferencia .barra span { background: #1a6fa5; }
        .metodo-tarjeta .barra span { background: #8e44ad; }
        .items-venta { font-size: 12px; line-height: 1.4; }
        .items-venta .tops { color: #999; font-size: 11px; }
        .pago-linea { font-size: 12px; white-space: nowrap; }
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
        <span class="section-title">Reportes de ventas</span>
    </div>
    <div class="divider-rojo"></div>

    <!-- Filtro de periodo -->
    <div class="card-ukiyo">
        <div class="card-header-ukiyo"><i class="bi bi-calendar-range"></i> Periodo</div>
        <div class="card-body-ukiyo">
            <form method="GET" id="formReporte" class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label">Desde</label>
                    <input type="date" name="fecha_inicio" id="fechaInicio" class="form-control" max="<?php echo $hoy; ?>" value="<?php echo $fecha_inicio; ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Hasta</label>
                    <input type="date" name="fecha_fin" id="fechaFin" class="form-control" max="<?php echo $hoy; ?>" value="<?php echo $fecha_fin; ?>">
                </div>
                <div class="col-md-6 d-flex flex-wrap gap-2">
                    <button type="submit" class="btn-ukiyo"><i class="bi bi-search"></i> Generar</button>
                    <?php foreach ($periodosRapidos as $clave => $p): ?>
                    <a href="?periodo=<?php echo $clave; ?>" class="<?php echo $periodoRapido === $clave ? 'btn-ukiyo' : 'btn-outline-ukiyo'; ?>"><?php echo $p[0]; ?></a>
                    <?php endforeach; ?>
                </div>
            </form>

            <!-- Reporte directo en hoja carta (PDF) y en Excel -->
            <div class="d-flex flex-wrap align-items-center gap-2 mt-3 pt-3 border-top">
                <span class="form-label mb-0" style="min-width:90px;"><i class="bi bi-file-earmark-pdf"></i> PDF:</span>
                <?php foreach ($periodosRapidos as $clave => $p): ?>
                <a href="carta.php?periodo=<?php echo $clave; ?>" target="_blank" class="btn-outline-ukiyo"><?php echo $p[0]; ?></a>
                <?php endforeach; ?>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
                <span class="form-label mb-0" style="min-width:90px;"><i class="bi bi-file-earmark-excel"></i> Excel:</span>
                <?php foreach ($periodosRapidos as $clave => $p): ?>
                <a href="excel.php?periodo=<?php echo $clave; ?>" class="btn-outline-ukiyo"><?php echo $p[0]; ?></a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Listados para imprimir -->
    <div class="card-ukiyo">
        <div class="card-header-ukiyo"><i class="bi bi-printer"></i> Listados para imprimir</div>
        <div class="card-body-ukiyo d-flex flex-wrap gap-2">
            <a href="listado.php?tipo=stock" target="_blank" class="btn-outline-ukiyo"><i class="bi bi-exclamation-triangle"></i> Stock bajo</a>
            <a href="listado.php?tipo=inventario" target="_blank" class="btn-outline-ukiyo"><i class="bi bi-box-seam"></i> Inventario</a>
            <a href="listado.php?tipo=platillos" target="_blank" class="btn-outline-ukiyo"><i class="bi bi-egg-fried"></i> Platillos</a>
            <a href="listado.php?tipo=toppings" target="_blank" class="btn-outline-ukiyo"><i class="bi bi-plus-circle"></i> Toppings</a>
        </div>
    </div>

    <!-- Resumen general -->
    <div class="reporte-resumen">
        <div class="reporte-card">
            <div class="reporte-icon"><i class="bi bi-cash-stack"></i></div>
            <div>
                <div class="reporte-val">$<?php echo number_format($totalGeneral, 2); ?></div>
                <div class="reporte-lbl">Total vendido</div>
            </div>
        </div>
        <div class="reporte-card">
            <div class="reporte-icon"><i class="bi bi-receipt"></i></div>
            <div>
                <div class="reporte-val"><?php echo $cantidadVentas; ?></div>
                <div class="reporte-lbl">Pedidos</div>
            </div>
        </div>
        <div class="reporte-card">
            <div class="reporte-icon"><i class="bi bi-graph-up"></i></div>
            <div>
                <div class="reporte-val">$<?php echo number_format($ticketPromedio, 2); ?></div>
                <div class="reporte-lbl">Ticket promedio</div>
            </div>
        </div>
        <div class="reporte-card">
            <div class="reporte-icon"><i class="bi bi-calendar3"></i></div>
            <div>
                <div class="reporte-val" style="font-size:15px;"><?php echo $periodo; ?></div>
                <div class="reporte-lbl">Periodo</div>
            </div>
        </div>
    </div>

    <div class="row g-3">
        <!-- Desglose por método de pago -->
        <div class="col-lg-6">
            <div class="card-ukiyo h-100">
                <div class="card-header-ukiyo"><i class="bi bi-wallet2"></i> Por método de pago</div>
                <div class="card-body-ukiyo">
                    <table class="table mb-2">
                        <thead>
                            <tr><th>Método</th><th class="text-end">Monto</th><th style="width:35%;"></th><th class="text-end">%</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach (['efectivo', 'transferencia', 'tarjeta'] as $met): ?>
                            <tr class="metodo-<?php echo $met; ?>">
                                <td><?php echo $pagoLabels[$met]; ?></td>
                                <td class="text-end fw-bold">$<?php echo number_format($porMetodo[$met], 2); ?></td>
                                <td class="align-middle"><div class="barra"><span style="width:<?php echo porcentaje($porMetodo[$met], $totalGeneral); ?>%;"></span></div></td>
                                <td class="text-end"><?php echo porcentaje($porMetodo[$met], $totalGeneral); ?>%</td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if ($porMetodo['sin_desglose'] > 0): ?>
                            <tr>
                                <td>Combinado sin desglose</td>
                                <td class="text-end fw-bold">$<?php echo number_format($porMetodo['sin_desglose'], 2); ?></td>
                                <td class="align-middle"><div class="barra"><span style="width:<?php echo porcentaje($porMetodo['sin_desglose'], $totalGeneral); ?>%; background:#999;"></span></div></td>
                                <td class="text-end"><?php echo porcentaje($porMetodo['sin_desglose'], $totalGeneral); ?>%</td>
                            </tr>
                            <?php endif; ?>
                            <tr class="fw-bold">
                                <td>Total</td>
                                <td class="text-end">$<?php echo number_format($totalGeneral, 2); ?></td>
                                <td></td><td></td>
                            </tr>
                        </tbody>
                    </table>
                    <div class="text-muted" style="font-size:12px;">
                        Pedidos por forma de pago:
                        <?php
                        $partes = [];
                        foreach ($pedidosPorMetodo as $met => $n) {
                            $partes[] = $pagoLabels[$met] . ': ' . $n;
                        }
                        echo implode(' · ', $partes);
                        ?>
                        <br>Los pagos combinados se reparten en cada método según lo que se cobró con cada uno.
                    </div>
                </div>
            </div>
        </div>

        <!-- Desglose por tipo de pedido -->
        <div class="col-lg-6">
            <div class="card-ukiyo h-100">
                <div class="card-header-ukiyo"><i class="bi bi-shop"></i> Por tipo de pedido</div>
                <div class="card-body-ukiyo">
                    <table class="table mb-0">
                        <thead>
                            <tr><th>Tipo</th><th class="text-end">Pedidos</th><th class="text-end">Monto</th><th class="text-end">%</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($porTipo as $tipo => $d): ?>
                            <tr>
                                <td><?php echo $tipoLabels[$tipo]; ?></td>
                                <td class="text-end"><?php echo $d['pedidos']; ?></td>
                                <td class="text-end fw-bold">$<?php echo number_format($d['total'], 2); ?></td>
                                <td class="text-end"><?php echo porcentaje($d['total'], $totalGeneral); ?>%</td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Ventas por día (solo si el periodo tiene más de un día) -->
        <?php if ($fecha_inicio !== $fecha_fin): ?>
        <div class="col-12">
            <div class="card-ukiyo">
                <div class="card-header-ukiyo"><i class="bi bi-calendar-week"></i> Ventas por día</div>
                <div class="card-body-ukiyo">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr><th>Día</th><th class="text-end">Pedidos</th><th class="text-end">Efectivo</th><th class="text-end">Transferencia</th><th class="text-end">Tarjeta</th><th class="text-end">Total</th></tr>
                            </thead>
                            <tbody>
                                <?php if (empty($porDia)): ?>
                                <tr><td colspan="6" class="text-center text-muted">Sin ventas en el periodo.</td></tr>
                                <?php endif; ?>
                                <?php foreach ($porDia as $dia => $d): ?>
                                <tr>
                                    <td><?php echo date('d/m/Y', strtotime($dia)); ?></td>
                                    <td class="text-end"><?php echo $d['pedidos']; ?></td>
                                    <td class="text-end">$<?php echo number_format($d['efectivo'], 2); ?></td>
                                    <td class="text-end">$<?php echo number_format($d['transferencia'], 2); ?></td>
                                    <td class="text-end">$<?php echo number_format($d['tarjeta'], 2); ?></td>
                                    <td class="text-end fw-bold">$<?php echo number_format($d['total'], 2); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Platillos más vendidos -->
        <div class="col-12">
            <div class="card-ukiyo">
                <div class="card-header-ukiyo"><i class="bi bi-trophy"></i> Platillos más vendidos</div>
                <div class="card-body-ukiyo">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr><th>#</th><th>Platillo</th><th class="text-end">Cantidad</th><th class="text-end">Importe</th></tr>
                            </thead>
                            <tbody>
                                <?php if (empty($platillosTop)): ?>
                                <tr><td colspan="4" class="text-center text-muted">Sin ventas en el periodo.</td></tr>
                                <?php endif; ?>
                                <?php $pos = 1; foreach ($platillosTop as $d): ?>
                                <tr>
                                    <td><?php echo $pos++; ?></td>
                                    <td><?php echo htmlspecialchars($d['nombre']); ?></td>
                                    <td class="text-end"><?php echo $d['cantidad']; ?></td>
                                    <td class="text-end fw-bold">$<?php echo number_format($d['importe'], 2); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Detalle de cada venta -->
        <div class="col-12">
            <div class="card-ukiyo">
                <div class="card-header-ukiyo"><i class="bi bi-list-ul"></i> Detalle de ventas</div>
                <div class="card-body-ukiyo">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Folio</th>
                                    <th>Fecha y hora</th>
                                    <th>Cliente / Mesa</th>
                                    <th>Tipo</th>
                                    <th>Atendió</th>
                                    <th>Platillos</th>
                                    <th>Pago</th>
                                    <th class="text-end">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($ventas)): ?>
                                <tr><td colspan="8" class="text-center text-muted">No hay ventas registradas en este periodo.</td></tr>
                                <?php endif; ?>
                                <?php foreach ($ventas as $v): ?>
                                <tr>
                                    <td class="fw-bold"><?php echo $v['folio']; ?></td>
                                    <td style="white-space:nowrap;"><?php echo date('d/m/Y H:i', strtotime($v['fechaRegistro'])); ?></td>
                                    <td>
                                        <?php echo htmlspecialchars($v['cliente']); ?>
                                        <?php if ($v['tipo'] === 'domicilio' && !empty($v['direccion'])): ?>
                                        <div class="text-muted" style="font-size:11px;"><?php echo htmlspecialchars($v['direccion']); ?></div>
                                        <?php endif; ?>
                                        <?php if (!empty($v['telefono'])): ?>
                                        <div class="text-muted" style="font-size:11px;"><i class="bi bi-telephone"></i> <?php echo htmlspecialchars($v['telefono']); ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo $tipoLabels[$v['tipo']] ?? $v['tipo']; ?></td>
                                    <td><?php echo htmlspecialchars($v['empleado'] ?? '—'); ?></td>
                                    <td class="items-venta">
                                        <?php foreach ($v['items'] as $it): ?>
                                        <div>
                                            <?php echo $it['cantidad']; ?>× <?php echo htmlspecialchars($it['nombre']); ?>
                                            — $<?php echo number_format($it['subtotal'], 2); ?>
                                            <?php if (!empty($it['toppings'])): ?>
                                            <div class="tops">+ <?php echo htmlspecialchars(implode(', ', $it['toppings'])); ?></div>
                                            <?php endif; ?>
                                        </div>
                                        <?php endforeach; ?>
                                    </td>
                                    <td>
                                        <div class="fw-bold" style="font-size:13px;"><?php echo $pagoLabels[$v['metodo_pago']] ?? $v['metodo_pago']; ?></div>
                                        <?php foreach ($v['pagos'] as $pg): ?>
                                            <?php if ($v['metodo_pago'] === 'combinado'): ?>
                                            <div class="pago-linea"><?php echo $pagoLabels[$pg['metodo_pago']]; ?>: $<?php echo number_format($pg['monto'], 2); ?></div>
                                            <?php endif; ?>
                                            <?php if ($pg['metodo_pago'] === 'efectivo' && $pg['monto_recibido'] !== null): ?>
                                            <div class="pago-linea text-muted">Recibido $<?php echo number_format($pg['monto_recibido'], 2); ?> · Cambio $<?php echo number_format($pg['cambio'], 2); ?></div>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </td>
                                    <td class="text-end fw-bold">$<?php echo number_format($v['total'], 2); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.min.js"></script>
<script>
const HOY = '<?php echo $hoy; ?>';

// Error de fechas detectado en PHP
<?php if ($errorFecha): ?>
Swal.fire({ icon: 'error', title: 'Fecha inválida', text: '<?php echo $errorFecha; ?>', confirmButtonColor: '#C0392B' });
<?php endif; ?>

// Si se escribe una fecha posterior a hoy, se regresa a hoy
['fechaInicio', 'fechaFin'].forEach(function(id) {
    document.getElementById(id).addEventListener('change', function() {
        if (this.value > HOY) {
            this.value = HOY;
            Swal.fire({ icon: 'error', title: 'Fecha inválida', text: 'No puedes seleccionar una fecha posterior a hoy', confirmButtonColor: '#C0392B' });
        }
    });
});

// Validar fechas antes de generar
document.getElementById('formReporte').addEventListener('submit', function(e) {
    const inicio = document.getElementById('fechaInicio').value;
    const fin = document.getElementById('fechaFin').value;
    let error = '';

    if (!inicio || !fin) {
        error = 'La fecha seleccionada no es válida';
    } else if (inicio > HOY || fin > HOY) {
        error = 'No puedes seleccionar una fecha posterior a hoy';
    } else if (inicio > fin) {
        error = 'La fecha inicial no puede ser mayor a la final';
    }

    if (error) {
        e.preventDefault();
        Swal.fire({ icon: 'error', title: 'Fecha inválida', text: error, confirmButtonColor: '#C0392B' });
    }
});
</script>
</body>
</html>
