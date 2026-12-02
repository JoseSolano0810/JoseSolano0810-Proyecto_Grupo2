<?php

require_once ROOT_PATH . '/models/Pago.php';
require_once ROOT_PATH . '/models/Cotizacion.php';
require_once ROOT_PATH . '/models/Bitacora.php';
require_once ROOT_PATH . '/services/AuthService.php';

class PagoController
{
    private Pago       $model;
    private Cotizacion $cotizacionModel;

    public function __construct()
    {
        AuthService::requerir([
            'recepcionista',
            'asistente_dental',
            'administrador',
            'odontologo',
            'paciente',         // PAC-01: portal de solo lectura
        ]);

        $this->model           = new Pago();
        $this->cotizacionModel = new Cotizacion();
    }

    /* ── Para cargarPanel ────────────────────────────────────────── */

    /**
     * Devuelve todos los pagos formateados para la vista PHP.
     */
        public function listar(): array
    {
        // PAC-10: esta lista trae los pagos de TODOS los pacientes. El portal usa resumenPortalPaciente(),
        // que solo incluye al paciente en sesión, así que aquí un paciente nunca debe recibir datos.
        if ((AuthService::usuarioActual()['rol'] ?? '') === 'paciente') {
            Bitacora::registrar('ACCESO_DENEGADO', 'Un paciente intentó consultar la lista general de pagos');
            return [];
        }

        try {
            $rows = $this->model->obtenerTodos();
            $out  = [];

            foreach ($rows as $r) {
                $out[] = [
                    'id_pago'            => (int) $r['id_pago'],
                    'id_cotizacion'      => (int) $r['id_cotizacion'],
                    'paciente'           => $r['paciente_nombre'] ?? '—',
                    'monto'              => (float) $r['monto'],
                    'metodo'             => ucfirst($r['metodo']),
                    'referencia'         => $r['referencia'] ?? '',
                    'fecha'              => date(
                        'd/m/Y',
                        strtotime($r['fecha_pago'])
                    ),
                    'cotizacion_total'   => (float) $r['cotizacion_total'],
                    'cotizacion_estado'  => $r['cotizacion_estado'],
                ];
            }

            return $out;

        } catch (\Throwable $e) {
            return [];
        }
    }

    /* ── FIN-05 Estado financiero del paciente ──────────────────── */

    /**
     * GET ?accion=pagos.estadoFinanciero&id_paciente=1
     */
    public function estadoFinanciero(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        
        // PAC-10: el id_paciente llega por la URL; un paciente no puede consultar el de otra persona
        if ((AuthService::usuarioActual()['rol'] ?? '') === 'paciente') {
            Bitacora::registrar('ACCESO_DENEGADO', 'Un paciente intentó consultar el estado financiero de un paciente (id_paciente=' . (int) ($_GET['id_paciente'] ?? 0) . ')');
            http_response_code(403);
            echo json_encode(['ok' => false, 'mensaje' => 'No cuenta con los permisos necesarios.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        try {
            $idPaciente = (int) ($_GET['id_paciente'] ?? 0);

            if ($idPaciente <= 0) {
                http_response_code(400);

                echo json_encode([
                    'ok'      => false,
                    'mensaje' => 'Debe indicar un paciente válido.',
                ]);

                return;
            }

            $datos = $this->model->estadoFinancieroPaciente($idPaciente);

            if (!$datos) {
                http_response_code(404);

                echo json_encode([
                    'ok'      => false,
                    'mensaje' => 'Paciente no encontrado.',
                ]);

                return;
            }

            echo json_encode(
                [
                    'ok' => true,
                    'data' => $datos,
                ],
                JSON_UNESCAPED_UNICODE
            );

        } catch (\Throwable $e) {
            http_response_code(500);

            echo json_encode([
                'ok'      => false,
                'mensaje' => 'No se pudo consultar el estado financiero.',
            ]);
        }
    }

    /* ── PAC-01: Portal del paciente ───────────────────────────── */

    /**
     * Devuelve el resumen de pagos filtrado para el paciente en sesión.
     * Retorna: ['pagos' => [...], 'pendientes' => [...], 'saldo' => float]
     */
    public function resumenPortalPaciente(): array
    {
        try {
            $sesion    = AuthService::usuarioActual();
            $idUsuario = (int) $sesion['id'];

            $db  = \Database::getInstance()->getConexion();
            $stm = $db->prepare(
                'SELECT id_paciente FROM pacientes WHERE id_usuario = ? LIMIT 1'
            );
            $stm->execute([$idUsuario]);
            $fila = $stm->fetch(\PDO::FETCH_ASSOC);

            if (!$fila) {
                return ['pagos' => [], 'pendientes' => [], 'saldo' => 0.0];
            }

            $idPaciente = (int) $fila['id_paciente'];

            // Pagos registrados del paciente (a través de sus cotizaciones)
            $stmPagos = $db->prepare("
                SELECT p.id_pago,
                       p.fecha_pago,
                       p.monto,
                       p.metodo,
                       c.estado AS cotizacion_estado,
                       t.nombre AS concepto
                FROM   pagos p
                JOIN   cotizaciones c ON c.id_cotizacion = p.id_cotizacion
                JOIN   tratamientos t ON t.id_tratamiento = c.id_tratamiento
                WHERE  c.id_paciente = ?
                ORDER  BY p.fecha_pago DESC
            ");
            $stmPagos->execute([$idPaciente]);

            $pagos = [];
            foreach ($stmPagos->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $pagos[] = [
                    'id'       => (int) $r['id_pago'],
                    'fecha'    => date('d/m/Y', strtotime($r['fecha_pago'])),
                    'concepto' => $r['concepto']          ?? '—',
                    'monto'    => (float) $r['monto'],
                    'metodo'   => ucfirst($r['metodo']    ?? ''),
                    'estado'   => $r['cotizacion_estado'] ?? 'pendiente',
                ];
            }

            // Cotizaciones con saldo aún pendiente
            $stmPend = $db->prepare("
                SELECT c.id_cotizacion,
                       c.total,
                       t.nombre                    AS concepto,
                       COALESCE(SUM(p.monto), 0)   AS pagado
                FROM   cotizaciones c
                JOIN   tratamientos t ON t.id_tratamiento = c.id_tratamiento
                LEFT   JOIN pagos p   ON p.id_cotizacion  = c.id_cotizacion
                WHERE  c.id_paciente = ?
                  AND  c.estado NOT IN ('pagada', 'cancelada', 'rechazada')
                GROUP  BY c.id_cotizacion, c.total, t.nombre
                HAVING (c.total - COALESCE(SUM(p.monto), 0)) > 0
                ORDER  BY c.id_cotizacion ASC
            ");
            $stmPend->execute([$idPaciente]);

            $pendientes = [];
            $saldo      = 0.0;
            foreach ($stmPend->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $debe         = (float) $r['total'] - (float) $r['pagado'];
                $pendientes[] = [
                    'id_cotizacion' => (int) $r['id_cotizacion'],
                    'concepto'      => $r['concepto'] ?? '—',
                    'monto'         => $debe,
                ];
                $saldo += $debe;
            }

            return [
                'pagos'      => $pagos,
                'pendientes' => $pendientes,
                'saldo'      => round($saldo, 2),
            ];

        } catch (\Throwable $e) {
            return ['pagos' => [], 'pendientes' => [], 'saldo' => 0.0];
        }
    }

    /* ── JSON endpoints ─────────────────────────────────────────── */

    /**
     * POST ?accion=pagos.registrar
     */
    public function registrar(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        
        // PAC-10 esc. 3: el portal del paciente es de solo lectura
        if ((AuthService::usuarioActual()['rol'] ?? '') === 'paciente') {
            Bitacora::registrar('ACCESO_DENEGADO', 'Un paciente intentó registrar un pago desde el portal');
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'No cuenta con los permisos necesarios para registrar pagos.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        try {
            $datos  = $this->bodyJson();
            $sesion = AuthService::usuarioActual();

            $idCotizacion = (int) ($datos['id_cotizacion'] ?? 0);
            $monto        = (float) ($datos['monto'] ?? 0);
            $metodo       = trim($datos['metodo'] ?? '');
            $fechaPago    = trim(
                $datos['fecha_pago'] ?? date('Y-m-d')
            );

            $metodosValidos = [
                'sinpe',
                'efectivo',
                'tarjeta',
                'transferencia'
            ];

            if ($monto <= 0) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'mensaje' => 'El monto ingresado no es válido: debe ser mayor a cero.']);
                return;
            }

            if (
                !$idCotizacion ||
                !in_array($metodo, $metodosValidos, true)
            ) {
                http_response_code(400);

                echo json_encode([
                    'ok'      => false,
                    'mensaje' => 'La cotización y un método de pago válido (sinpe/efectivo/tarjeta/transferencia) son requeridos.',
                ]);

                return;
            }

            $cotizacion = $this->cotizacionModel->obtenerPorId(
                $idCotizacion
            );

            if (!$cotizacion) {
                http_response_code(404);

                echo json_encode([
                    'ok'      => false,
                    'mensaje' => 'Cotización no encontrada.',
                ]);

                return;
            }

            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaPago) || strtotime($fechaPago) === false) {
                http_response_code(400);
                echo json_encode(['ok' => false, 'mensaje' => 'La fecha del pago no es válida.']);
                return;
            }

            // FIN-03 esc. 2: la validación del monto vs. saldo se hace en el servidor
            // (dentro de una transacción), no solo en el navegador.
            try {
                $r = $this->model->crearValidado([
                    'id_cotizacion'     => $idCotizacion,
                    'monto'             => $monto,
                    'metodo'            => $metodo,
                    'referencia'        => $datos['referencia'] ?? '',
                    'observaciones'     => $datos['observaciones'] ?? '',
                    'id_registrado_por' => $sesion['id'],
                    'fecha_pago'        => $fechaPago,
                ]);
            } catch (\DomainException $e) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
                return;
            }

            $idPago      = $r['id_pago'];
            $totalPagado = $r['total_pagado'];
            $totalCot    = $r['total'];
            $saldoPend   = $r['saldo_pendiente'];

            if ($saldoPend <= 0.009) {
                $this->cotizacionModel->cambiarEstado($idCotizacion, 'pagada');
            }

            Bitacora::registrar(
                'PAGO_REGISTRADO',
                "Pago #{$idPago} de ₡{$monto} ({$metodo}) en cotización #{$idCotizacion}. Saldo pendiente: ₡{$saldoPend}",
                $sesion['id'],
                $sesion['nombre_usuario']
            );

            echo json_encode([
                'ok'                => true,
                'id_pago'           => $idPago,
                'total_pagado'      => $totalPagado,
                'saldo_pendiente'   => $saldoPend,
                'estado_cotizacion' => $saldoPend <= 0.009 ? 'pagada' : $cotizacion['estado'],
                'mensaje'           => 'Pago registrado correctamente.',
            ], JSON_UNESCAPED_UNICODE);

        } catch (\Throwable $e) {
            http_response_code(500);

            echo json_encode([
                'ok'      => false,
                'mensaje' => $e->getMessage(),
            ]);
        }
    }

    /* ── Helper ─────────────────────────────────────────────────── */

    private function bodyJson(): array
    {
        if (!empty($_POST)) {
            return $_POST;
        }

        $raw = file_get_contents('php://input');

        if (!$raw) {
            return [];
        }

        $data = json_decode($raw, true);

        return is_array($data)
            ? $data
            : [];
    }
}