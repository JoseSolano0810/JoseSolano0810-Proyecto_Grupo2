/**
 * cambios_fecha.js — PAC / retroalimentación: un cambio de fecha de cita debe confirmarlo la otra parte.
 *  · Paciente (#pagina-citas): pide un cambio de una de sus citas y confirma/rechaza los que propone la clínica.
 *  · Personal (#pagina-agenda): confirma/rechaza los cambios que pidió un paciente y ve los que esperan al paciente.
 * Se inyecta solo en esas páginas; todo el texto del servidor se escribe con textContent.
 */
(function () {
    'use strict';

    const esPaciente = !!document.getElementById('pagina-citas');
    const destino = document.getElementById(esPaciente ? 'pagina-citas' : 'pagina-agenda');
    if (!destino) return;

    function el(tag, clase, texto) {
        const e = document.createElement(tag);
        if (clase) e.className = clase;
        if (texto !== undefined && texto !== null) e.textContent = texto;
        return e;
    }

    function aviso(msg, tipo) {
        if (typeof mostrarToast === 'function') mostrarToast(msg, tipo || 'exito');
    }

    async function api(accion, cuerpo) {
        const opciones = cuerpo === undefined
            ? { headers: { 'Accept': 'application/json' } }
            : { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' }, body: JSON.stringify(cuerpo) };
        const res = await fetch(window.ODENT.base + '/index.php?accion=' + accion, opciones);
        if (res.status === 401) { location.reload(); throw new Error('sesion'); }
        return res.json();
    }

    const panel = el('div', 'tarjeta');
    panel.id = 'panel-cambios-fecha';
    panel.style.marginBottom = '20px';
    const titulo = destino.querySelector('h2');
    if (titulo && titulo.nextSibling) titulo.parentNode.insertBefore(panel, titulo.nextSibling);
    else destino.prepend(panel);

    /* ── Lista de propuestas pendientes ─────────────────────── */

    async function responder(id, decision) {
        try {
            const r = await api('citas.cambio.responder', { id_cambio: id, decision });
            aviso(r.mensaje || r.error, r.ok ? 'exito' : 'peligro');
            if (r.ok && decision === 'confirmar') { setTimeout(() => location.reload(), 900); return; }
            pintar();
        } catch (e) { /* sesión expirada: ya se recargó */ }
    }

    function filaPropuesta(x) {
        const fila = el('div');
        fila.style.cssText = 'display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between;padding:10px 0;border-top:1px solid #e5e9f0;';
        const info = el('div');
        const quien = x.propone === 'paciente' ? 'El paciente pidió' : 'La clínica propone';
        info.append(
            el('strong', null, (esPaciente ? '' : (x.paciente || 'Paciente') + ' · ') + (x.tipo || 'Cita')),
            el('br'),
            document.createTextNode(quien + ' pasar la cita del ' + x.fecha_actual + ' al ' + x.fecha_nueva + '.')
        );
        fila.append(info);

        if (x.puede_responder) {
            const acciones = el('div');
            const ok = el('button', 'btn-primario', 'Confirmar');
            const no = el('button', 'btn-secundario', 'Rechazar');
            ok.type = no.type = 'button';
            no.style.marginLeft = '8px';
            ok.addEventListener('click', () => { ok.disabled = no.disabled = true; responder(x.id_cambio, 'confirmar'); });
            no.addEventListener('click', () => { ok.disabled = no.disabled = true; responder(x.id_cambio, 'rechazar'); });
            acciones.append(ok, no);
            fila.append(acciones);
        } else {
            fila.append(el('span', null, esPaciente ? 'Esperando confirmación de la clínica' : 'Esperando confirmación del paciente'));
        }
        return fila;
    }

    let formulario = null;

    async function pintar() {
        let lista = [];
        try {
            const r = await api('citas.cambio.pendientes');
            lista = r.ok ? r.data : [];
        } catch (e) { return; }

        panel.replaceChildren(el('h3', null, 'Cambios de fecha pendientes de confirmar'));
        if (!lista.length) {
            const vacio = el('p', null, 'No hay cambios de fecha pendientes.');
            vacio.style.color = 'var(--gris-azulado)';
            panel.append(vacio);
        }
        lista.forEach(x => panel.append(filaPropuesta(x)));
        if (esPaciente) panel.append(formulario || (formulario = crearFormulario()));
    }

    /* ── Paciente: pedir un cambio ──────────────────────────── */

    function crearFormulario() {
        const f = el('div');
        f.style.cssText = 'border-top:1px solid #e5e9f0;margin-top:12px;padding-top:12px;';
        f.append(el('strong', null, 'Pedir un cambio de fecha'));

        const fila = el('div');
        fila.style.cssText = 'display:flex;flex-wrap:wrap;gap:10px;margin-top:8px;align-items:end;';
        const sel = el('select');
        const fecha = el('input'); fecha.type = 'date'; fecha.min = new Date().toISOString().slice(0, 10);
        const hora = el('input'); hora.type = 'time'; hora.step = 900;
        const btn = el('button', 'btn-primario', 'Enviar solicitud'); btn.type = 'button';
        [sel, fecha, hora].forEach(c => c.className = 'form-control');
        fila.append(sel, fecha, hora, btn);
        f.append(fila, el('small', null, 'La cita cambiará cuando la clínica confirme la nueva fecha.'));

        api('citas.listar').then(r => {
            const citas = (r.data || r.citas || []).filter(c => ['programada', 'confirmada'].includes(c.estado));
            if (!citas.length) { sel.append(new Option('No tiene citas activas', '')); btn.disabled = true; return; }
            citas.forEach(c => sel.append(new Option(c.fecha_fmt + ' ' + c.hora + ' · ' + c.tipo_consulta, c.id)));
        }).catch(() => {});

        btn.addEventListener('click', async () => {
            if (!sel.value || !fecha.value || !hora.value) return aviso('Elija la cita, la nueva fecha y la nueva hora.', 'aviso');
            btn.disabled = true;
            try {
                const r = await api('citas.cambio.solicitar', { id: Number(sel.value), fecha: fecha.value, hora: hora.value });
                aviso(r.mensaje || r.error, r.ok ? 'exito' : 'peligro');
                if (r.ok) { fecha.value = ''; hora.value = ''; pintar(); }
            } catch (e) { /* sesión */ }
            btn.disabled = false;
        });
        return f;
    }

    pintar();
})();
