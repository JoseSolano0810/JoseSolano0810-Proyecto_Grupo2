'use strict';

/**
 * pagos.js — FIN-03
 * Lógica de pagos compartida entre la vista del odontólogo y la recepcionista.
 * Depende de app.js: mostrarToast, abrirModal, cerrarModal, escapar.
 * Depende de cotizaciones.js: recargarCotizaciones.
 *
 * Ruta en el proyecto: public/js/pagos.js
 */

/* ── Cache interno ──────────────────────────────────────────────── */

/** Cotizaciones pendientes del paciente seleccionado en el modal de pago. */
let _pagoCotizacionesCache = [];

/* ── Abrir modal de nuevo pago ──────────────────────────────────── */

/**
 * Abre el modal de registro de pago y pone la fecha de hoy.
 */
function pagoAbrirNuevo() {
    document.getElementById('pago-fecha').value = new Date().toISOString().slice(0, 10);
    abrirModal('modal-nuevo-pago');
}

/* ── Cargar cotizaciones del paciente ───────────────────────────── */

/**
 * Consulta las cotizaciones pendientes/aprobadas de un paciente
 * y rellena el <select id="pago-sel-cotizacion">.
 *
 * @param {string|number|null} idPaciente
 */
async function pagoCargarCotizaciones(idPaciente) {
    const base = (window.ODENT && window.ODENT.base) || (typeof BASE !== 'undefined' ? BASE : '');
    const sel  = document.getElementById('pago-sel-cotizacion');

    document.getElementById('pago-saldo-info').style.display = 'none';
    document.getElementById('pago-id-cotizacion').value = '';
    _pagoCotizacionesCache = [];

    if (!sel) return;
    sel.innerHTML = '<option value="">Cargando…</option>';

    if (!idPaciente) {
        sel.innerHTML = '<option value="">— Seleccione primero un paciente —</option>';
        return;
    }

    try {
        const res  = await fetch(`${base}/index.php?accion=cotizaciones.listar`);
        const data = await res.json();
        _pagoCotizacionesCache = Array.isArray(data)
            ? data.filter(c =>
                String(c.id_paciente) === String(idPaciente) &&
                !['rechazada', 'pagada'].includes(c.estado)
              )
            : [];

        if (!_pagoCotizacionesCache.length) {
            sel.innerHTML = '<option value="">Sin cotizaciones pendientes para este paciente</option>';
            return;
        }

        sel.innerHTML = '<option value="">— Seleccione una cotización —</option>' +
            _pagoCotizacionesCache.map(c =>
                `<option value="${c.id_cotizacion}">#${c.id_cotizacion} — ${typeof escapar === 'function' ? escapar(c.tratamiento) : c.tratamiento} — ₡${Number(c.total).toLocaleString('es-CR')} (${c.estado})</option>`
            ).join('');
    } catch (e) {
        sel.innerHTML = '<option value="">Error al cargar cotizaciones</option>';
    }
}

/* ── Seleccionar cotización y mostrar saldo ─────────────────────── */

/**
 * Reacciona al cambio en el select de cotización:
 * muestra el total y consulta el saldo pendiente real.
 *
 * @param {HTMLSelectElement} sel
 */
async function pagoSeleccionarCotizacion(sel) {
    const base  = (window.ODENT && window.ODENT.base) || (typeof BASE !== 'undefined' ? BASE : '');
    const idCot = sel.value;

    document.getElementById('pago-id-cotizacion').value = idCot;

    const info = document.getElementById('pago-saldo-info');
    if (!idCot) { info.style.display = 'none'; return; }

    const cot = _pagoCotizacionesCache.find(c => String(c.id_cotizacion) === String(idCot));
    if (!cot) { info.style.display = 'none'; return; }

    info.style.display = '';
    document.getElementById('pago-total-cot').textContent = '₡' + Number(cot.total).toLocaleString('es-CR');

    try {
        const res   = await fetch(`${base}/index.php?accion=pagos.listar`);
        const rows  = await res.json();
        const pagados = Array.isArray(rows)
            ? rows.filter(p => String(p.id_cotizacion) === String(idCot))
                  .reduce((s, p) => s + Number(p.monto), 0)
            : 0;
        const saldo = Math.max(0, Number(cot.total) - pagados);
        document.getElementById('pago-saldo-pend').textContent = '₡' + saldo.toLocaleString('es-CR');
        document.getElementById('pago-monto').value = saldo > 0 ? saldo : '';
    } catch (e) {
        document.getElementById('pago-saldo-pend').textContent = '—';
    }
}

/* ── Abrir pago directo desde tabla de cotizaciones ────────────── */

/**
 * Pre-rellena el modal de pago a partir de un botón "Cobrar" en la tabla.
 * Solo disponible en la vista del odontólogo (que tiene esa columna de acción).
 *
 * @param {number} idCot
 * @param {string} paciente
 * @param {number} total
 */
function pagoAbrirDesdeCotizacion(idCot, paciente, total) {
    const base = (window.ODENT && window.ODENT.base) || (typeof BASE !== 'undefined' ? BASE : '');

    document.getElementById('pago-fecha').value = new Date().toISOString().slice(0, 10);
    document.getElementById('pago-id-cotizacion').value = idCot;
    document.getElementById('pago-monto').value = '';
    document.getElementById('pago-referencia').value = '';
    document.getElementById('pago-saldo-info').style.display = '';
    document.getElementById('pago-total-cot').textContent = '₡' + Number(total).toLocaleString('es-CR');
    document.getElementById('pago-saldo-pend').textContent = '—';

    // Limpiar selects — el id hidden ya tiene el valor
    document.getElementById('pago-id-paciente').value = '';
    document.getElementById('pago-sel-cotizacion').innerHTML =
        `<option value="${idCot}" selected>#${idCot} — ${typeof escapar === 'function' ? escapar(paciente) : paciente}</option>`;

    abrirModal('modal-nuevo-pago');

    // Cargar saldo real en segundo plano
    fetch(`${base}/index.php?accion=pagos.listar`)
        .then(r => r.json())
        .then(rows => {
            const pagados = Array.isArray(rows)
                ? rows.filter(p => String(p.id_cotizacion) === String(idCot))
                      .reduce((s, p) => s + Number(p.monto), 0)
                : 0;
            const saldo = Math.max(0, Number(total) - pagados);
            document.getElementById('pago-saldo-pend').textContent = '₡' + saldo.toLocaleString('es-CR');
            document.getElementById('pago-monto').value = saldo > 0 ? saldo : '';
        })
        .catch(() => {});
}

/* ── Guardar pago ───────────────────────────────────────────────── */

/**
 * Recoge los datos del formulario y registra el pago en el servidor.
 * Compatible con ambas vistas (el odontólogo usa guardarJSON; la recepcionista,
 * fetch directo con FormData — aquí usamos fetch JSON para unificar).
 */
async function pagoGuardar() {
    const base = (window.ODENT && window.ODENT.base) || (typeof BASE !== 'undefined' ? BASE : '');

    const idCotizacion = document.getElementById('pago-id-cotizacion').value;
    const monto        = parseFloat(document.getElementById('pago-monto').value) || 0;
    const metodo       = document.getElementById('pago-metodo').value;
    const fecha        = document.getElementById('pago-fecha').value || new Date().toISOString().slice(0, 10);
    const referencia   = document.getElementById('pago-referencia')?.value?.trim() || '';
    const btnGuardar   = document.getElementById('pago-btn-guardar');

    if (!idCotizacion) return mostrarToast('Seleccione una cotización.',      'aviso');
    if (monto <= 0)    return mostrarToast('Ingrese un monto mayor a 0.',     'aviso');
    if (!metodo)       return mostrarToast('Seleccione un método de pago.',   'aviso');

    // Validar que no supere el saldo pendiente mostrado
    const saldoTexto = document.getElementById('pago-saldo-pend').textContent
        .replace(/[₡\s.]/g, '')
        .replace(',', '.');
    const saldo = parseFloat(saldoTexto) || 0;
    if (saldo > 0 && monto > saldo) {
        return mostrarToast(
            `El monto no puede superar el saldo pendiente (₡${saldo.toLocaleString('es-CR')}).`,
            'error'
        );
    }

    if (btnGuardar) {
        btnGuardar.disabled  = true;
        btnGuardar.innerHTML = '<span class="spinner-mini"></span> Registrando…';
    }

    try {
        const res  = await fetch(`${base}/index.php?accion=pagos.registrar`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: JSON.stringify({
                id_cotizacion: parseInt(idCotizacion),
                monto,
                metodo,
                fecha_pago: fecha,
                referencia,
            })
        });
        const data = await res.json();

        if (!data.ok) {
            mostrarToast(data.mensaje || 'Error al registrar el pago.', 'error');
            return;
        }

        mostrarToast('Pago registrado correctamente.', 'exito');
        cerrarModal('modal-nuevo-pago');
        _pagoLimpiarFormulario();

        if (typeof recargarPagos === 'function')         recargarPagos();
        if (typeof recargarCotizaciones === 'function')  recargarCotizaciones();
        actualizarKpisPagos();

    } catch (e) {
        mostrarToast('Error de conexión al registrar el pago.', 'error');
    } finally {
        if (btnGuardar) {
            btnGuardar.disabled  = false;
            btnGuardar.innerHTML = '<i class="bi bi-check-lg"></i> Registrar';
        }
    }
}

/** Resetea todos los campos del formulario de nuevo pago. */
function _pagoLimpiarFormulario() {
    const setVal = (id, v) => { const el = document.getElementById(id); if (el) el.value = v; };
    setVal('pago-id-cotizacion', '');
    setVal('pago-id-paciente',   '');
    setVal('pago-monto',         '');
    setVal('pago-referencia',    '');
    setVal('pago-fecha',         new Date().toISOString().slice(0, 10));

    const sel = document.getElementById('pago-sel-cotizacion');
    if (sel) sel.innerHTML = '<option value="">— Seleccione primero un paciente —</option>';

    const info = document.getElementById('pago-saldo-info');
    if (info) info.style.display = 'none';
}

/* ── Recargar tabla de pagos ────────────────────────────────────── */

/**
 * Recarga el tbody#pago-tbody con los pagos actuales desde el servidor.
 */
async function recargarPagos() {
    const base  = (window.ODENT && window.ODENT.base) || (typeof BASE !== 'undefined' ? BASE : '');
    const tbody = document.getElementById('pago-tbody');
    if (!tbody) return;

    try {
        const res  = await fetch(`${base}/index.php?accion=pagos.listar`);
        const rows = await res.json();
        if (!Array.isArray(rows)) return;

        tbody.innerHTML = rows.length
            ? rows.map(p => `
                <tr>
                    <td><strong>#${p.id_pago}</strong></td>
                    <td>${p.paciente_nombre ?? p.paciente ?? '—'}</td>
                    <td>${p.fecha_pago ?? p.fecha ?? '—'}</td>
                    <td>₡${Number(p.monto).toLocaleString('es-CR')}</td>
                    <td>${p.metodo.charAt(0).toUpperCase() + p.metodo.slice(1)}</td>
                    <td>#${p.id_cotizacion}</td>
                    <td>
                        <span class="badge-estado badge-${p.cotizacion_estado === 'pagada' ? 'completada' : 'confirmada'}">
                            ${p.cotizacion_estado ? p.cotizacion_estado.charAt(0).toUpperCase() + p.cotizacion_estado.slice(1) : '—'}
                        </span>
                    </td>
                </tr>`).join('')
            : '<tr><td colspan="7" style="text-align:center;color:#888;">Sin pagos registrados</td></tr>';
    } catch (e) {
        // Silencioso — la tabla simplemente no se actualiza
    }
}

/* ── Actualizar KPIs de pagos en tiempo real ────────────────────── */

/**
 * Consulta pagos.listar y cotizaciones.listar para recalcular
 * "Cobrado hoy" y "Pendiente de cobro" y actualiza los divs
 * con data-kpi="cobrado-hoy" / data-kpi="pendiente-cobro".
 */
async function actualizarKpisPagos() {
    const base   = (window.ODENT && window.ODENT.base) || (typeof BASE !== 'undefined' ? BASE : '');
    const colones = n => '₡' + Math.round(n).toLocaleString('es-CR', { minimumFractionDigits: 0, maximumFractionDigits: 0 });

    try {
        const [resPagos, resCots] = await Promise.all([
            fetch(`${base}/index.php?accion=pagos.listar`),
            fetch(`${base}/index.php?accion=cotizaciones.listar`)
        ]);
        const pagos = await resPagos.json();
        const cots  = await resCots.json();

        if (Array.isArray(pagos)) {
            // Cobrado hoy: sumar pagos cuya fecha coincida con hoy (formato dd/mm/yyyy)
            const ahora = new Date();
            const hoy   = String(ahora.getDate()).padStart(2,'0') + '/' +
                          String(ahora.getMonth()+1).padStart(2,'0') + '/' +
                          ahora.getFullYear();
            const cobradoHoy = pagos
                .filter(p => (p.fecha_pago ?? p.fecha ?? '') === hoy)
                .reduce((s, p) => s + Number(p.monto), 0);

            document.querySelectorAll('[data-kpi="cobrado-hoy"]')
                .forEach(el => el.textContent = colones(cobradoHoy));
        }

        if (Array.isArray(cots) && Array.isArray(pagos)) {
            // Pendiente: total de cotizaciones pendientes/aprobadas menos lo ya pagado
            const pagadoPorCot = {};
            pagos.forEach(p => {
                const id = p.id_cotizacion;
                pagadoPorCot[id] = (pagadoPorCot[id] ?? 0) + Number(p.monto);
            });
            const pendiente = cots
                .filter(c => ['pendiente', 'aprobada'].includes(c.estado))
                .reduce((s, c) => s + Math.max(0, Number(c.total) - (pagadoPorCot[c.id_cotizacion] ?? 0)), 0);

            document.querySelectorAll('[data-kpi="pendiente-cobro"]')
                .forEach(el => el.textContent = colones(pendiente));
        }
    } catch (e) {
        // Silencioso — los KPIs mantienen su valor anterior
    }
}

/* ── Inicialización ─────────────────────────────────────────────── */

document.addEventListener('DOMContentLoaded', function () {
    // El odontólogo puede tener botón inline que llama pagoAbrirNuevo()
    // La recepcionista usa form con submit
    document.getElementById('form-nuevo-pago')
        ?.addEventListener('submit', async function (e) {
            e.preventDefault();
            await pagoGuardar();
        });
});