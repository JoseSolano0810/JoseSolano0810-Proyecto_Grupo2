/**
 * paciente.js — Portal del paciente
 *  · PAC-04: detalle del avance actual del tratamiento
 *  · PAC-06: historial cronológico de avances
 *  · PAC-07: detalle de un tratamiento (finalizados y vigentes)
 *  · PAC-08: apertura del tratamiento desde una notificación
 */
(function () {
    'use strict';

    const ETIQUETAS = {
        pendiente: 'Pendiente',
        en_proceso: 'En proceso',
        finalizado: 'Finalizado',
        cancelado: 'Cancelado'
    };

    function el(tag, clase, texto) {
        const e = document.createElement(tag);
        if (clase) e.className = clase;
        if (texto !== undefined && texto !== null) e.textContent = texto;
        return e;
    }

    async function api(accion, cuerpo) {
        const opciones = cuerpo === undefined
            ? { headers: { 'Accept': 'application/json' } }
            : {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json'
                },
                body: JSON.stringify(cuerpo)
            };

        const res = await fetch(window.ODENT.base + '/index.php?accion=' + accion, opciones);

        if (res.status === 401) {
            if (typeof mostrarToast === 'function') {
                mostrarToast('Su sesión expiró. Inicie sesión nuevamente.', 'aviso');
            }

            setTimeout(() => {
                location.href = window.ODENT.base + '/index.php?accion=logout&motivo=inactividad';
            }, 1500);

            throw new Error('sesion');
        }

        return res.json();
    }

    function dato(etiqueta, valor) {
        const d = el('div');

        d.append(
            el('strong', null, etiqueta),
            el('br'),
            document.createTextNode(valor || '—')
        );

        return d;
    }

    function pintarResumenAvance(cuerpo, t) {
        const ultimo = t.ultimo_procedimiento;

        cuerpo.appendChild(el('h4', 'tre-sub', 'Avance actual'));

        if (!ultimo) {
            cuerpo.appendChild(
                el(
                    'p',
                    'tre-sin-datos',
                    'Este tratamiento todavía no tiene avances clínicos registrados.'
                )
            );
            return;
        }

        const grid = el('div', 'td-grid');

        grid.append(
            dato('Último procedimiento', ultimo.nombre || 'Avance clínico'),
            dato('Fecha realizada', ultimo.fecha),
            dato('Odontólogo responsable', ultimo.odontologo),
            dato('Etapa actual', t.etapa_actual || '—'),
            dato('Siguiente etapa', t.siguiente_etapa || '—')
        );

        cuerpo.appendChild(grid);

        if (ultimo.observaciones) {
            const obs = el('div', 'tre-linea-obs');

            obs.append(
                el('strong', null, 'Indicaciones del odontólogo: '),
                document.createTextNode(ultimo.observaciones)
            );

            cuerpo.appendChild(obs);
        }
    }

    function crearDetalleAvance(h) {
        const detalle = el('div', 'tre-linea-obs');

        detalle.style.display = 'none';
        detalle.style.marginTop = '8px';

        detalle.appendChild(
            dato(
                'Procedimiento',
                h.procedimiento || h.titulo || 'Avance clínico'
            )
        );

        detalle.appendChild(dato('Fecha', h.fecha));
        detalle.appendChild(dato('Odontólogo', h.odontologo || h.usuario));

        if (h.observaciones) {
            detalle.appendChild(
                dato('Indicaciones', h.observaciones)
            );
        }

        return detalle;
    }

    function pintarHistorial(cuerpo, historial) {
        cuerpo.appendChild(el('h4', 'tre-sub', 'Historial de avances'));

        if (!historial.length) {
            cuerpo.appendChild(
                el(
                    'p',
                    'tre-sin-datos',
                    'Este tratamiento todavía no tiene avances registrados.'
                )
            );
            return;
        }

        const linea = el('div', 'tre-timeline');

        historial.slice().reverse().forEach(h => {
            const item = el('div', 'tre-linea');

            item.setAttribute('role', 'button');
            item.setAttribute('tabindex', '0');
            item.style.cursor = 'pointer';

            item.appendChild(el('span', 'tre-linea-punto'));

            item.appendChild(
                el(
                    'div',
                    'tre-linea-cab',
                    h.titulo || h.procedimiento || 'Avance clínico'
                )
            );

            item.appendChild(
                el(
                    'div',
                    'tre-linea-sub',
                    h.fecha + (h.odontologo ? ' · ' + h.odontologo : '')
                )
            );

            if (h.etapa_actual || h.siguiente_etapa) {
                const etapas = [];

                if (h.etapa_actual) {
                    etapas.push('Etapa: ' + h.etapa_actual);
                }

                if (h.siguiente_etapa) {
                    etapas.push('Siguiente: ' + h.siguiente_etapa);
                }

                item.appendChild(
                    el(
                        'div',
                        'tre-linea-sub',
                        etapas.join(' · ')
                    )
                );
            }

            const detalle = crearDetalleAvance(h);
            item.appendChild(detalle);

            const alternar = () => {
                detalle.style.display =
                    detalle.style.display === 'none'
                        ? 'block'
                        : 'none';
            };

            item.addEventListener('click', alternar);

            item.addEventListener('keydown', e => {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    alternar();
                }
            });

            linea.appendChild(item);
        });

        cuerpo.appendChild(linea);
    }

    function pintarDetalle(t, historial) {
        const finalizado = t.estado === 'finalizado';
        const cuerpo = document.getElementById('td-cuerpo');

        cuerpo.replaceChildren();

        document.getElementById('td-titulo').textContent = t.nombre;

        const estado = el(
            'span',
            'badge-estado badge-' + t.estado,
            ETIQUETAS[t.estado] || t.estado
        );

        const cab = el('div', 'td-cab');
        cab.appendChild(estado);
        cuerpo.appendChild(cab);

        const grid = el('div', 'td-grid');

        grid.append(
            dato('Fecha de inicio', t.inicio),
            dato(
                finalizado
                    ? 'Fecha de finalización'
                    : 'Fin estimado',
                finalizado
                    ? (t.fin_real || t.fin_estimada)
                    : t.fin_estimada
            ),
            dato('Odontólogo responsable', t.odontologo),
            dato(
                finalizado
                    ? 'Porcentaje final'
                    : 'Avance actual',
                (t.progreso || 0) + '%'
            )
        );

        cuerpo.appendChild(grid);

        const barra = el('div', 'barra-progreso');

        const rel = el(
            'div',
            'barra-relleno' +
            (t.estado === 'cancelado'
                ? ' tre-cancelado'
                : '')
        );

        rel.style.width =
            Math.max(
                0,
                Math.min(100, t.progreso || 0)
            ) + '%';

        barra.appendChild(rel);
        cuerpo.appendChild(barra);

        pintarResumenAvance(cuerpo, t);
        pintarHistorial(cuerpo, historial);
    }

    window.abrirDetalleTratamiento = async function (id) {
        try {
            const r = await api(
                'tratamientos.detalle&id=' +
                encodeURIComponent(id)
            );

            if (!r.ok) {
                if (typeof mostrarToast === 'function') {
                    mostrarToast(
                        r.error ||
                        'No pudimos abrir el tratamiento.',
                        'aviso'
                    );
                }

                return null;
            }

            pintarDetalle(
                r.data,
                r.historial || []
            );

            abrirModal('modal-trat-detalle');

            return r.data;

        } catch (e) {
            if (
                e.message !== 'sesion' &&
                typeof mostrarToast === 'function'
            ) {
                mostrarToast(
                    navigator.onLine
                        ? 'No pudimos cargar el tratamiento. Intente de nuevo.'
                        : 'Sin conexión a internet.',
                    'peligro'
                );
            }

            return null;
        }
    };

    async function abrirTratamientoDeNotificacion(id) {
        const t = await window.abrirDetalleTratamiento(id);

        if (
            t &&
            typeof mostrarPagina === 'function'
        ) {
            mostrarPagina(
                t.estado === 'finalizado'
                    ? 'finalizados'
                    : 'tratamientos'
            );
        }
    }

    window.ODENT_ABRIR_NOTIF = function (n) {
        if (n.id_tratamiento) {
            return abrirTratamientoDeNotificacion(
                n.id_tratamiento
            );
        }
    };

    const abrirId =
        window.PACIENTE &&
        window.PACIENTE.abrirTratamiento;

    if (abrirId) {
        const url = new URL(location.href);

        url.searchParams.delete('trat');

        history.replaceState(
            null,
            '',
            url.pathname +
            url.search +
            url.hash
        );

        document.addEventListener(
            'DOMContentLoaded',
            () => abrirTratamientoDeNotificacion(abrirId)
        );
    }
})();