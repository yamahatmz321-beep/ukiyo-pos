<?php
include 'datos_reporte.php';

// Con fechas inválidas regresa al módulo, que muestra el aviso
if ($errorFecha) {
    header('Location: index.php?' . http_build_query($_GET));
    exit();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ukiyo | <?php echo $tituloReporte; ?></title>
    <link rel="stylesheet" href="hoja_carta.css">
</head>
<body>

<div class="barra-acciones">
    <a href="index.php?<?php echo $queryPeriodo; ?>">Regresar</a>
    <button type="button" onclick="window.print()">Imprimir / Guardar PDF</button>
</div>

<main class="hoja">
    <header class="encabezado">
        <img src="../assets/logo.png" alt="Ukiyo">
        <div>
            <h1><?php echo $tituloReporte; ?></h1>
            <div>Ukiyo · Restaurante Japonés</div>
            <div><strong>Periodo:</strong> <?php echo $periodo; ?></div>
        </div>
        <div class="generado">
            Generado: <?php echo date('d/m/Y H:i'); ?><br>
            Por: <?php echo htmlspecialchars($_SESSION['nombre']); ?>
        </div>
    </header>

    <section class="resumen">
        <div><strong>$<?php echo number_format($totalGeneral, 2); ?></strong><span>Total vendido</span></div>
        <div><strong><?php echo $cantidadVentas; ?></strong><span>Pedidos</span></div>
        <div><strong>$<?php echo number_format($ticketPromedio, 2); ?></strong><span>Ticket promedio</span></div>
    </section>

    <div class="dos-columnas">
        <section>
            <h2>Por método de pago</h2>
            <table>
                <thead><tr><th>Método</th><th class="num">Monto</th><th class="num">%</th></tr></thead>
                <tbody>
                    <?php foreach (['efectivo', 'transferencia', 'tarjeta'] as $met): ?>
                    <tr>
                        <td><?php echo $pagoLabels[$met]; ?></td>
                        <td class="num">$<?php echo number_format($porMetodo[$met], 2); ?></td>
                        <td class="num"><?php echo porcentaje($porMetodo[$met], $totalGeneral); ?>%</td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if ($porMetodo['sin_desglose'] > 0): ?>
                    <tr>
                        <td>Combinado sin desglose</td>
                        <td class="num">$<?php echo number_format($porMetodo['sin_desglose'], 2); ?></td>
                        <td class="num"><?php echo porcentaje($porMetodo['sin_desglose'], $totalGeneral); ?>%</td>
                    </tr>
                    <?php endif; ?>
                    <tr class="fila-total"><td>Total</td><td class="num">$<?php echo number_format($totalGeneral, 2); ?></td><td></td></tr>
                </tbody>
            </table>
            <div class="nota">
                <?php
                $partes = [];
                foreach ($pedidosPorMetodo as $met => $n) {
                    $partes[] = $pagoLabels[$met] . ': ' . $n;
                }
                echo 'Pedidos: ' . implode(' · ', $partes);
                ?>
            </div>
        </section>

        <section>
            <h2>Por tipo de pedido</h2>
            <table>
                <thead><tr><th>Tipo</th><th class="num">Pedidos</th><th class="num">Monto</th><th class="num">%</th></tr></thead>
                <tbody>
                    <?php foreach ($porTipo as $tipo => $d): ?>
                    <tr>
                        <td><?php echo $tipoLabels[$tipo]; ?></td>
                        <td class="num"><?php echo $d['pedidos']; ?></td>
                        <td class="num">$<?php echo number_format($d['total'], 2); ?></td>
                        <td class="num"><?php echo porcentaje($d['total'], $totalGeneral); ?>%</td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>
    </div>

    <?php if ($fecha_inicio !== $fecha_fin): ?>
    <section>
        <h2>Ventas por día</h2>
        <table>
            <thead><tr><th>Día</th><th class="num">Pedidos</th><th class="num">Efectivo</th><th class="num">Transferencia</th><th class="num">Tarjeta</th><th class="num">Total</th></tr></thead>
            <tbody>
                <?php if (empty($porDia)): ?>
                <tr><td colspan="6">Sin ventas en el periodo.</td></tr>
                <?php endif; ?>
                <?php foreach ($porDia as $dia => $d): ?>
                <tr>
                    <td><?php echo date('d/m/Y', strtotime($dia)); ?></td>
                    <td class="num"><?php echo $d['pedidos']; ?></td>
                    <td class="num">$<?php echo number_format($d['efectivo'], 2); ?></td>
                    <td class="num">$<?php echo number_format($d['transferencia'], 2); ?></td>
                    <td class="num">$<?php echo number_format($d['tarjeta'], 2); ?></td>
                    <td class="num">$<?php echo number_format($d['total'], 2); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </section>
    <?php endif; ?>

    <section>
        <h2>Platillos vendidos</h2>
        <table>
            <thead><tr><th>Platillo</th><th class="num">Cantidad</th><th class="num">Importe</th></tr></thead>
            <tbody>
                <?php if (empty($platillosVendidos)): ?>
                <tr><td colspan="3">Sin ventas en el periodo.</td></tr>
                <?php endif; ?>
                <?php foreach ($platillosVendidos as $d): ?>
                <tr>
                    <td><?php echo htmlspecialchars($d['nombre']); ?></td>
                    <td class="num"><?php echo $d['cantidad']; ?></td>
                    <td class="num">$<?php echo number_format($d['importe'], 2); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </section>

    <section>
        <h2>Detalle de cada venta</h2>
        <?php if (empty($ventas)): ?>
        <p>No hay ventas registradas en este periodo.</p>
        <?php endif; ?>

        <?php foreach ($ventas as $v): ?>
        <article class="venta">
            <div class="venta-cab">
                <strong><?php echo $v['folio']; ?></strong>
                <span><?php echo $tipoLabels[$v['tipo']] ?? htmlspecialchars($v['tipo']); ?></span>
                <span>Estado: <?php echo ucfirst(str_replace('_', ' ', $v['estado'] ?? '—')); ?></span>
                <span class="fecha"><?php echo date('d/m/Y H:i', strtotime($v['fechaRegistro'])); ?></span>
            </div>
            <div class="venta-datos">
                <strong>Cliente / Mesa:</strong> <?php echo htmlspecialchars($v['cliente']); ?>
                · <strong>Atendió:</strong> <?php echo htmlspecialchars($v['empleado'] ?? '—'); ?>
                <?php if (!empty($v['telefono'])): ?>
                · <strong>Tel:</strong> <?php echo htmlspecialchars($v['telefono']); ?>
                <?php endif; ?>
                <?php if ($v['tipo'] === 'domicilio' && !empty($v['direccion'])): ?>
                <br><strong>Dirección:</strong> <?php echo htmlspecialchars($v['direccion']); ?>
                <?php endif; ?>
            </div>
            <table>
                <thead><tr><th class="num">Cant.</th><th style="width:60%;">Platillo</th><th class="num">P. unitario</th><th class="num">Subtotal</th></tr></thead>
                <tbody>
                    <?php foreach ($v['items'] as $it): ?>
                    <tr>
                        <td class="num"><?php echo $it['cantidad']; ?></td>
                        <td>
                            <?php echo htmlspecialchars($it['nombre']); ?>
                            <?php foreach ($it['toppings_detalle'] as $t): ?>
                            <div class="topping">+ <?php echo htmlspecialchars($t['nombre_topping']); ?> ($<?php echo number_format($t['precio_unitario'], 2); ?>)</div>
                            <?php endforeach; ?>
                        </td>
                        <td class="num">$<?php echo number_format($it['precio_unitario'], 2); ?></td>
                        <td class="num">$<?php echo number_format($it['subtotal'], 2); ?></td>
                    </tr>
                    <?php endforeach; ?>
                    <tr class="fila-total"><td colspan="3" class="num">Total</td><td class="num">$<?php echo number_format($v['total'], 2); ?></td></tr>
                </tbody>
            </table>
            <div class="venta-pago">
                <span><strong>Pago:</strong> <?php echo $pagoLabels[$v['metodo_pago']] ?? htmlspecialchars($v['metodo_pago']); ?></span>
                <?php foreach ($v['pagos'] as $pg): ?>
                    <?php if ($v['metodo_pago'] === 'combinado'): ?>
                    <span><?php echo $pagoLabels[$pg['metodo_pago']]; ?>: $<?php echo number_format($pg['monto'], 2); ?></span>
                    <?php endif; ?>
                    <?php if ($pg['metodo_pago'] === 'efectivo' && $pg['monto_recibido'] !== null): ?>
                    <span>Recibido: $<?php echo number_format($pg['monto_recibido'], 2); ?></span>
                    <span>Cambio: $<?php echo number_format($pg['cambio'], 2); ?></span>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        </article>
        <?php endforeach; ?>
    </section>
</main>

</body>
</html>
