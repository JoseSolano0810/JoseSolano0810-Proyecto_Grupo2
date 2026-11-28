'use strict';

/**
 * cotizaciones.js — FIN-01
 * Lógica de cotizaciones compartida entre la vista del odontólogo y la recepcionista.
 * Depende de app.js: mostrarToast, abrirModal, cerrarModal, guardarJSON, escapar.
 *
 * Ruta en el proyecto: public/js/cotizaciones.js
 */

/* ── Constantes ─────────────────────────────────────────────────── */

const IVA_TASA = 0.13; // 13% fijo por ley en Costa Rica

/* ── Helpers ────────────────────────────────────────────────────── */

/**
 * Formatea un número como monto en colones costarricenses.
 * @param {number|string} n
 * @returns {string}  e.g. "₡125.000,00"
 */
function cotFmt(n) {
    return '₡' + Number(n ?? 0).toLocaleString('es-CR', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

/* ── Abrir / cerrar modal ───────────────────────────────────────── */

/** Cierra el modal de nueva cotización. */
function cotCerrar() {
    cerrarModal('modal-nueva-cotizacion');
}

/* ── Recálculo IVA / Total ──────────────────────────────────────── */

/**
 * Recalcula IVA y total a partir de subtotal y descuento.
 * Actualiza los campos #cot-iva y #cot-total en el DOM.
 * Compatible con el id="cot-iva" tipo text readonly de ambas vistas.
 */
function cotRecalcular() {
    const sub  = parseFloat(document.getElementById('cot-subtotal')?.value)  || 0;
    const desc = parseFloat(document.getElementById('cot-descuento')?.value) || 0;
    const base = Math.max(0, sub - desc);
    const iva  = base > 0 ? Math.round(base * IVA_TASA * 100) / 100 : 0;
    const tot  = base > 0 ? Math.round((base + iva) * 100) / 100    : 0;

    const elIva = document.getElementById('cot-iva');
    const elTot = document.getElementById('cot-total');
    if (elIva) elIva.value   = iva > 0 ? cotFmt(iva) : '';
    if (elTot) elTot.value   = tot > 0 ? cotFmt(tot) : '';
}

/* ── Cargar tratamientos disponibles ───────────────────────────── */

/** Cache interno de tratamientos del paciente seleccionado. */
let _cotTratamientos = [];

/**
 * Carga tratamientos disponibles para un paciente y rellena el <select>.
 * El id del select puede ser 'cot-id-tratamiento' (odontólogo) o 'cot-tratamiento' (recepcionista).
 *
 * @param {string|number|null} idPaciente
 */
async function cotCargarTratamientos(idPaciente) {
    // Intentar con ambos ids según qué vista esté activa
    const sel = document.getElementById('cot-id-tratamiento')
             || document.getElementById('cot-tratamiento');
    if (!sel) return;

    if (!idPaciente) {
        sel.innerHTML = '<option value="">— Seleccione primero un paciente —</option>';
        _cotTratamientos = [];
        return;
    }

    sel.innerHTML = '<option value="">Cargando…</option>';

    try {
        const base = (window.ODENT && window.ODENT.base) || (typeof BASE !== 'undefined' ? BASE : '');
        const res  = await fetch(`${base}/index.php?accion=cotizaciones.tratamientosDisponibles`);
        const data = await res.json();
        if (!data.ok) throw new Error(data.mensaje);

        _cotTratamientos = (data.tratamientos || []).filter(
            t => String(t.id_paciente) === String(idPaciente)
        );

        if (!_cotTratamientos.length) {
            sel.innerHTML = '<option value="">Sin tratamientos disponibles</option>';
            return;
        }

        sel.innerHTML = '<option value="">— Seleccione un tratamiento —</option>' +
            _cotTratamientos.map(t =>
                `<option value="${t.id_tratamiento}">${typeof escapar === 'function' ? escapar(t.nombre) : t.nombre}</option>`
            ).join('');

        // Al elegir un tratamiento, actualizar el picker si existe en el DOM
        sel.onchange = function () {
            const idSel  = parseInt(this.value) || 0;
            const trat   = _cotTratamientos.find(t => t.id_tratamiento === idSel);
            const piezas = (trat && Array.isArray(trat.piezas)) ? trat.piezas : [];
            if (typeof trRenderPicker === 'function' && document.getElementById('cot-picker')) {
                trRenderPicker('cot-picker', piezas);
            }
        };
    } catch (e) {
        sel.innerHTML = '<option value="">Error al cargar tratamientos</option>';
        mostrarToast('No se pudieron cargar los tratamientos.', 'error');
    }
}

/* ── Guardar cotización ─────────────────────────────────────────── */

/**
 * Recoge los datos del formulario de nueva cotización y los envía al servidor.
 * Compatible con ambas vistas (ids ligeramente distintos).
 */
async function cotGuardar() {
    const base = (window.ODENT && window.ODENT.base) || (typeof BASE !== 'undefined' ? BASE : '');

    // Ids compatibles con ambas vistas
    const idPaciente    = (document.getElementById('cot-id-paciente')    || document.getElementById('cot-paciente-id'))?.value;
    const idTratamiento = (document.getElementById('cot-id-tratamiento') || document.getElementById('cot-tratamiento'))?.value;
    const subtotal      = parseFloat(document.getElementById('cot-subtotal')?.value)   || 0;
    const descuento     = parseFloat(document.getElementById('cot-descuento')?.value)  || 0;
    const descripcion   = document.getElementById('cot-descripcion')?.value?.trim()    || '';
    const observaciones = document.getElementById('cot-observaciones')?.value?.trim()  || '';
    const btnGuardar    = document.getElementById('cot-btn-guardar');

    // Piezas dentales: tomadas del tratamiento seleccionado (ya asignadas al crear el tratamiento)
    // Si existe un picker visual en el DOM se leen de ahí; si no, del array _cotTratamientos
    let piezasDentales = [];
    const pickerEl = document.getElementById('cot-picker');
    if (pickerEl && typeof trLeerPiezas === 'function') {
        piezasDentales = trLeerPiezas('cot-picker');
    } else {
        const trat = _cotTratamientos.find(t => t.id_tratamiento === parseInt(idTratamiento));
        piezasDentales = (trat && Array.isArray(trat.piezas)) ? trat.piezas : [];
    }

    if (!idPaciente)    return mostrarToast('Seleccione un paciente.',           'aviso');
    if (!idTratamiento) return mostrarToast('Seleccione un tratamiento.',         'aviso');
    if (subtotal <= 0)  return mostrarToast('Ingrese un subtotal mayor a 0.',     'aviso');
    if (!descripcion)   return mostrarToast('Ingrese una descripción.',           'aviso');

    if (btnGuardar) {
        btnGuardar.disabled   = true;
        btnGuardar.innerHTML  = '<span class="spinner-mini"></span> Guardando…';
    }

    try {
        const res  = await fetch(`${base}/index.php?accion=cotizaciones.crear`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: JSON.stringify({
                id_paciente:     parseInt(idPaciente),
                id_tratamiento:  parseInt(idTratamiento),
                subtotal,
                descuento,
                descripcion,
                observaciones,
                piezas_dentales: piezasDentales.join(', '),
            })
        });
        const data = await res.json();

        if (!data.ok) {
            mostrarToast(data.mensaje || 'Error al crear la cotización.', 'error');
            return;
        }

        mostrarToast('Cotización creada correctamente.', 'exito');
        cerrarModal('modal-nueva-cotizacion');
        _cotLimpiarFormulario();

        if (typeof recargarCotizaciones === 'function') recargarCotizaciones();

    } catch (e) {
        mostrarToast('Error de conexión al guardar cotización.', 'error');
    } finally {
        if (btnGuardar) {
            btnGuardar.disabled  = false;
            btnGuardar.innerHTML = '<i class="bi bi-check-lg"></i> Crear cotización';
        }
    }
}

/** Resetea todos los campos del formulario de nueva cotización. */
function _cotLimpiarFormulario() {
    const setVal = (id, v) => { const el = document.getElementById(id); if (el) el.value = v; };
    setVal('cot-id-paciente',  '');
    setVal('cot-paciente-id',  '');
    setVal('cot-subtotal',     '');
    setVal('cot-descuento',    '0');
    setVal('cot-iva',          '');
    setVal('cot-total',        '');
    setVal('cot-descripcion',  '');
    setVal('cot-observaciones','');

    const selTrat = document.getElementById('cot-id-tratamiento')
                 || document.getElementById('cot-tratamiento');
    if (selTrat) selTrat.innerHTML = '<option value="">— Seleccione primero un paciente —</option>';
}

/* ── Ver detalle (vista recepcionista) ──────────────────────────── */

/**
 * Muestra el modal de detalle de una cotización.
 * Solo disponible en la vista de recepcionista.
 * @param {Object} c  Objeto cotización desde el listado AJAX.
 */
function cotVerDetalle(c) {
    const contenedor = document.getElementById('cot-ver-contenido');
    if (!contenedor) return;

    const badgeMap = {
        aprobada: 'confirmada',
        rechazada: 'cancelada',
        pagada: 'confirmada',
        pendiente: 'pendiente'
    };
    const badge = badgeMap[c.estado] ?? 'pendiente';

    contenedor.innerHTML = `
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:12px;">
            <div class="campo-grupo" style="margin:0;">
                <label style="font-size:12px;color:var(--gris-azulado);">Cotización #</label>
                <p style="font-size:14px;font-weight:700;margin:0;">${c.id_cotizacion}</p>
            </div>
            <div class="campo-grupo" style="margin:0;">
                <label style="font-size:12px;color:var(--gris-azulado);">Estado</label>
                <p style="margin:0;"><span class="badge-estado badge-${badge}">${c.estado}</span></p>
            </div>
            <div class="campo-grupo" style="margin:0;">
                <label style="font-size:12px;color:var(--gris-azulado);">Paciente</label>
                <p style="font-size:14px;margin:0;">${c.paciente ?? '—'}</p>
            </div>
            <div class="campo-grupo" style="margin:0;">
                <label style="font-size:12px;color:var(--gris-azulado);">Tratamiento</label>
                <p style="font-size:14px;margin:0;">${c.tratamiento ?? '—'}</p>
            </div>
        </div>
        <div class="campo-grupo" style="margin-bottom:10px;">
            <label style="font-size:12px;color:var(--gris-azulado);">Descripción</label>
            <p style="font-size:14px;margin:0;">${c.descripcion ?? '—'}</p>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px;background:var(--fondo-odent,#f8f9fa);border-radius:8px;padding:12px;margin-top:10px;">
            <div>
                <div style="font-size:12px;color:var(--gris-azulado);">Subtotal</div>
                <div style="font-weight:600;">${cotFmt(c.subtotal)}</div>
            </div>
            <div>
                <div style="font-size:12px;color:var(--gris-azulado);">IVA 13%</div>
                <div style="font-weight:600;">${cotFmt(c.iva)}</div>
            </div>
            <div>
                <div style="font-size:12px;color:var(--gris-azulado);">Total</div>
                <div style="font-weight:700;font-size:16px;color:var(--azul-odent);">${cotFmt(c.total)}</div>
            </div>
        </div>
        ${c.observaciones ? `
        <div class="campo-grupo" style="margin-top:10px;margin-bottom:0;">
            <label style="font-size:12px;color:var(--gris-azulado);">Observaciones</label>
            <p style="font-size:14px;margin:0;">${c.observaciones}</p>
        </div>` : ''}
    `;

    abrirModal('modal-ver-cotizacion');
}

/* ── Recargar tabla de cotizaciones ────────────────────────────── */

/**
 * Recarga el tbody#cot-tbody con los datos actuales del servidor.
 */
async function recargarCotizaciones() {
    const base  = (window.ODENT && window.ODENT.base) || (typeof BASE !== 'undefined' ? BASE : '');
    const tbody = document.getElementById('cot-tbody');
    if (!tbody) return;

    try {
        const res  = await fetch(`${base}/index.php?accion=cotizaciones.listar`);
        const data = await res.json();
        if (!Array.isArray(data)) return;

        const badgeMap = {
            aprobada:  'confirmada',
            rechazada: 'cancelada',
            pagada:    'completada',
            pendiente: 'pendiente'
        };

        tbody.innerHTML = data.length
            ? data.map(c => `
                <tr>
                    <td><strong>#${c.id_cotizacion}</strong></td>
                    <td>${c.paciente ?? '—'}</td>
                    <td>${c.tratamiento ?? '—'}</td>
                    <td>${c.fecha}</td>
                    <td>₡${Number(c.total).toLocaleString('es-CR')}</td>
                    <td><span class="badge-estado badge-${badgeMap[c.estado] ?? 'pendiente'}">${c.estado.charAt(0).toUpperCase() + c.estado.slice(1)}</span></td>
                </tr>`).join('')
            : '<tr><td colspan="6" style="text-align:center;color:#888;">Sin cotizaciones registradas</td></tr>';
    } catch (e) {
        // Silencioso — la tabla simplemente no se actualiza
    }
}

/* ── Inicialización ─────────────────────────────────────────────── */

document.addEventListener('DOMContentLoaded', function () {
    // Recálculo al escribir
    ['cot-subtotal', 'cot-descuento'].forEach(id => {
        document.getElementById(id)?.addEventListener('input', cotRecalcular);
    });

    // Envío del formulario (recepcionista usa form con submit)
    document.getElementById('form-nueva-cotizacion')
        ?.addEventListener('submit', async function (e) {
            e.preventDefault();
            await cotGuardar();
        });

    // Observar apertura del modal para cargar tratamientos (recepcionista)
    const overlay = document.getElementById('modal-nueva-cotizacion');
    if (overlay) {
        new MutationObserver(function (muts) {
            muts.forEach(function (m) {
                if (m.attributeName === 'class' && overlay.classList.contains('activo')) {
                    const idPac = document.getElementById('cot-id-paciente')?.value
                               || document.getElementById('cot-paciente-id')?.value;
                    cotCargarTratamientos(idPac || null);
                }
            });
        }).observe(overlay, { attributes: true, attributeFilter: ['class'] });
    }
});