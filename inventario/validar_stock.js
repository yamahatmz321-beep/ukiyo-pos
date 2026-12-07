// Validación de cantidad y stock mínimo en los formularios de inventario.
// Es la misma regla que validar_stock.php; la de PHP es la que cuenta, esta bloquea desde la captura.

// Convierte a milésimas para comparar sin errores de decimales (38.000 -> 38000)
function aMilesimas(valor) {
    return Math.round(parseFloat(valor) * 1000);
}

// Muestra 38.000 como "38" y 1.500 como "1.5"
function formatoCantidad(valor) {
    return String(parseFloat(parseFloat(valor).toFixed(3)));
}

// Número válido: no vacío, numérico y no negativo
function esCantidadValida(texto) {
    return texto !== '' && !isNaN(Number(texto)) && Number(texto) >= 0;
}

// Regresa '' si los números están bien, o el mensaje de error
// campos: { nombre, cantidad, unidad, minimo }; original: { cantidad, stock_minimo } al editar, null al registrar
function errorStock(campos, original) {
    const cantidad = campos.cantidad.value.trim();
    const minimo = campos.minimo.value.trim() || '0'; // vacío = sin restricción
    const unidad = campos.unidad.value;

    // Un texto no numérico en un input number llega vacío; badInput lo distingue
    if (campos.cantidad.validity.badInput || (cantidad !== '' && !esCantidadValida(cantidad))) {
        return 'La cantidad debe ser un número igual o mayor a 0.';
    }
    if (campos.minimo.validity.badInput || !esCantidadValida(minimo)) {
        return 'El stock mínimo debe ser un número igual o mayor a 0.';
    }
    if (cantidad === '') return ''; // aún no captura la cantidad

    const cant = aMilesimas(cantidad);
    const min = aMilesimas(minimo);

    // Mínimo en 0 = sin restricción; igual al mínimo sí se permite
    if (min <= 0 || cant >= min) return '';

    // Al editar algo que ya estaba bajo: si no cambió cantidad, mínimo ni unidad, se permite
    if (original && unidad === original.unidad
        && cant === aMilesimas(original.cantidad) && min === aMilesimas(original.stock_minimo)) return '';

    return 'La cantidad (' + formatoCantidad(cantidad) + ' ' + unidad + ') no puede ser menor al stock mínimo ('
         + formatoCantidad(minimo) + ' ' + unidad + ').';
}

// Revisa en vivo: marca el campo, muestra el mensaje y bloquea el botón de guardar.
// obtenerOriginal: función que regresa los valores originales (o null en registros nuevos).
// Regresa la función para refrescar a mano (por ejemplo al abrir el modal de editar).
function conectarValidacionStock(campos, mensaje, boton, obtenerOriginal) {
    function revisar() {
        const error = errorStock(campos, obtenerOriginal());
        mensaje.textContent = error;
        mensaje.style.display = error ? 'block' : 'none';
        campos.cantidad.classList.toggle('is-invalid', error !== '');
        boton.disabled = error !== '';
    }

    campos.cantidad.addEventListener('input', revisar);
    campos.minimo.addEventListener('input', revisar);
    campos.unidad.addEventListener('change', revisar);
    revisar();
    return revisar;
}

// Revisión final al enviar (por si el botón se habilitó de otra forma)
// Regresa true si se puede enviar
function validarAntesDeGuardar(campos, original) {
    let error = '';
    if (!campos.nombre.value.trim() || !campos.unidad.value || campos.cantidad.value.trim() === '') {
        error = 'El nombre, la cantidad y la unidad son obligatorios.';
    } else if (original && campos.unidad.value !== original.unidad && campos.minimo.value.trim() === '') {
        error = 'Cambiaste la unidad: captura de nuevo el stock mínimo en ' + campos.unidad.value + '.';
    } else {
        error = errorStock(campos, original);
    }

    if (error) {
        Swal.fire({ icon: 'error', title: 'No se puede guardar', text: error, confirmButtonColor: '#C0392B' });
        return false;
    }
    return true;
}

// Cambio de unidad al editar:
// - si el insumo se usa en recetas se bloquea (las recetas guardan cantidades en la unidad actual);
// - si no, se borran cantidad y mínimo para capturarlos de nuevo en la nueva unidad.
// obtenerOriginal: regresa { cantidad, stock_minimo, unidad, en_recetas }; alCambiar refresca la vista.
function conectarCambioUnidad(campos, obtenerOriginal, alCambiar) {
    campos.unidad.addEventListener('change', function() {
        const original = obtenerOriginal();
        const nueva = campos.unidad.value;
        if (!original || nueva === original.unidad) return;

        if (parseInt(original.en_recetas) > 0) {
            campos.unidad.value = original.unidad; // regresar a la unidad actual
            alCambiar();
            Swal.fire({
                icon: 'error',
                title: 'No se puede cambiar la unidad',
                text: 'Este ingrediente se usa en ' + original.en_recetas + ' receta(s) de platillos o toppings con cantidades en '
                    + original.unidad + '. Si se cambia a ' + nueva + ', el inventario se descontaría mal. Quítalo primero de esas recetas.',
                confirmButtonColor: '#C0392B'
            });
            return;
        }

        // Los números actuales están en la unidad anterior: se capturan de nuevo
        campos.cantidad.value = '';
        campos.minimo.value = '';
        alCambiar();
        Swal.fire({
            icon: 'info',
            title: 'Vuelve a capturar las cantidades',
            text: 'Cambiaste la unidad de ' + original.unidad + ' a ' + nueva + '. La cantidad (' + formatoCantidad(original.cantidad) + ' '
                + original.unidad + ') y el stock mínimo (' + formatoCantidad(original.stock_minimo) + ' ' + original.unidad
                + ') estaban en ' + original.unidad + '; captúralos de nuevo en ' + nueva + '.',
            confirmButtonColor: '#C0392B'
        }).then(() => campos.cantidad.focus());
    });
}

// Muestra la unidad elegida junto al stock mínimo y un resumen
// ("Aguacate – stock mínimo: 2 kg"). Regresa la función para refrescarlo a mano.
function conectarUnidadMinimo(campos, sufijo, resumen, nombreTipo) {
    function actualizar() {
        const unidad = campos.unidad.value;
        const nombre = campos.nombre.value.trim() || ('Nuevo ' + nombreTipo);
        const minimo = esCantidadValida(campos.minimo.value.trim()) ? formatoCantidad(campos.minimo.value) : '0';

        sufijo.textContent = unidad || 'unidad';
        resumen.textContent = unidad
            ? nombre + ' – stock mínimo: ' + minimo + ' ' + unidad
            : nombre + ' – elige una unidad';
    }

    campos.unidad.addEventListener('change', actualizar);
    campos.minimo.addEventListener('input', actualizar);
    campos.nombre.addEventListener('input', actualizar);
    actualizar();
    return actualizar;
}
