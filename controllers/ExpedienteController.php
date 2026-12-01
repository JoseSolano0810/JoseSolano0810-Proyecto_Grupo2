<?php

require_once ROOT_PATH . '/models/Paciente.php';
require_once ROOT_PATH . '/models/ExpedienteClinico.php';
require_once ROOT_PATH . '/models/Tratamiento.php';
require_once ROOT_PATH . '/models/Bitacora.php';
require_once ROOT_PATH . '/services/AuthService.php';

class ExpedienteController
{
    private Paciente $paciente;
    private ExpedienteClinico $expediente;
    private Tratamiento $tratamiento;

    public function __construct()
    {
        AuthService::requerir([
            'odontologo',
            'administrador',
            'asistente_dental',
            'recepcionista'
        ]);

        $this->paciente = new Paciente();
        $this->expediente = new ExpedienteClinico();
        $this->tratamiento = new Tratamiento();
    }

    public function listarPacientes(): void
    {
        $q = trim($_GET['q'] ?? '');

        $lista = $q !== ''
            ? $this->paciente->buscar($q)
            : $this->paciente->obtenerTodos();

        $mapa = $this->expediente->mapaPorPaciente();

        foreach ($lista as &$p) {
            $idPac = (int) ($p['id_paciente'] ?? 0);

            $p['id_expediente'] =
                $idPac && isset($mapa[$idPac])
                    ? $mapa[$idPac]
                    : null;

            $p['tiene_expediente'] =
                $p['id_expediente'] !== null;
        }

        unset($p);

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($lista);
    }

    public function obtener(): void
    {
        header('Content-Type: application/json; charset=utf-8');

        $idPaciente = (int) ($_GET['id_paciente'] ?? 0);

        if (!$idPaciente) {
            http_response_code(400);

            echo json_encode([
                'ok' => false,
                'error' => 'Falta id_paciente'
            ]);

            return;
        }

        $exp = $this->expediente->obtenerPorPaciente($idPaciente);

        echo json_encode(
            $exp ?? (object) []
        );
    }

    public function listarTratamientos(): void
    {
        header('Content-Type: application/json; charset=utf-8');

        $idPaciente = (int) ($_GET['id_paciente'] ?? 0);

        if (!$idPaciente) {
            http_response_code(400);

            echo json_encode([
                'ok' => false,
                'error' => 'Falta id_paciente'
            ]);

            return;
        }

        $filas = $this->tratamiento->consultar([
            'id_paciente' => $idPaciente,
            'estado' => [
                'pendiente',
                'en_proceso'
            ]
        ]);

        $tratamientos = array_map(
            function (array $t): array {
                $estado = $t['estado'] ?? '';

                return [
                    'id_tratamiento' => (int) $t['id_tratamiento'],
                    'nombre' => $t['nombre'] ?? '',
                    'estado' => $estado,
                    'estado_texto' => Tratamiento::ETIQUETAS[$estado] ?? $estado,
                    'progreso' => (int) ($t['progreso'] ?? 0)
                ];
            },
            $filas
        );

        echo json_encode([
            'ok' => true,
            'tratamientos' => $tratamientos
        ]);
    }

    public function crear(): void
    {
        header('Content-Type: application/json; charset=utf-8');

        $datos = $this->bodyJson();

        $idPaciente = (int) ($datos['id_paciente'] ?? 0);

        if (!$idPaciente && !empty($datos['id_usuario'])) {
            $pac = $this->paciente->obtenerPorUsuario(
                (int) $datos['id_usuario']
            );

            if (!$pac) {
                http_response_code(404);

                echo json_encode([
                    'ok' => false,
                    'error' => 'El usuario no es un paciente'
                ]);

                return;
            }

            $idPaciente = (int) (
                $pac['id_paciente']
                ?: $this->paciente->crear([
                    'id_usuario' => (int) $datos['id_usuario']
                ])
            );

            $datos['id_paciente'] = $idPaciente;
        }

        if (
            !$idPaciente ||
            trim($datos['motivo_consulta'] ?? '') === ''
        ) {
            http_response_code(400);

            echo json_encode([
                'ok' => false,
                'error' => 'Faltan campos requeridos'
            ]);

            return;
        }

        if ($this->expediente->obtenerPorPaciente($idPaciente)) {
            http_response_code(409);

            echo json_encode([
                'ok' => false,
                'error' => 'El paciente ya tiene un expediente'
            ]);

            return;
        }

        $id = $this->expediente->crear($datos);

        $ses = AuthService::usuarioActual();

        Bitacora::registrar(
            'EXPEDIENTE_CREADO',
            "Expediente clínico ID $id creado para paciente ID $idPaciente",
            $ses['id'],
            $ses['usuario']
        );

        echo json_encode([
            'ok' => true,
            'id_expediente' => $id
        ]);
    }

    public function actualizar(): void
    {
        header('Content-Type: application/json; charset=utf-8');

        $datos = $this->bodyJson();

        $idExpediente = (int) ($datos['id_expediente'] ?? 0);

        if (
            !$idExpediente ||
            trim($datos['motivo_consulta'] ?? '') === ''
        ) {
            http_response_code(400);

            echo json_encode([
                'ok' => false,
                'error' => 'Faltan campos requeridos'
            ]);

            return;
        }

        $this->expediente->actualizar(
            $idExpediente,
            $datos
        );

        $ses = AuthService::usuarioActual();

        Bitacora::registrar(
            'EXPEDIENTE_EDITADO',
            "Expediente clínico ID $idExpediente actualizado",
            $ses['id'],
            $ses['usuario']
        );

        echo json_encode([
            'ok' => true
        ]);
    }

    public function listarAtenciones(): void
    {
        header('Content-Type: application/json; charset=utf-8');

        $idExpediente = (int) ($_GET['id_expediente'] ?? 0);
        $idTratamiento = (int) ($_GET['id_tratamiento'] ?? 0);

        if (!$idExpediente) {
            http_response_code(400);

            echo json_encode([
                'ok' => false,
                'error' => 'Falta id_expediente'
            ]);

            return;
        }

        echo json_encode(
            $this->expediente->atenciones(
                $idExpediente,
                $idTratamiento ?: null
            )
        );
    }

    public function registrarAtencion(): void
    {
        header('Content-Type: application/json; charset=utf-8');

        $datos = $this->bodyJson();

        $idExpediente = (int) ($datos['id_expediente'] ?? 0);
        $idTratamiento = (int) ($datos['id_tratamiento'] ?? 0);

        $diagnostico = trim(
            (string) ($datos['diagnostico'] ?? '')
        );

        $tratamientoRealizado = trim(
            (string) ($datos['tratamiento_realizado'] ?? '')
        );

        $etapaActual = trim(
            (string) ($datos['etapa_actual'] ?? '')
        );

        $siguienteEtapa = trim(
            (string) ($datos['siguiente_etapa'] ?? '')
        );

        $observaciones = trim(
            (string) ($datos['observaciones'] ?? '')
        );

        if (!$idExpediente || $diagnostico === '') {
            http_response_code(400);

            echo json_encode([
                'ok' => false,
                'error' => 'Faltan campos requeridos'
            ]);

            return;
        }

        $expediente = $this->expediente->obtenerPorId(
            $idExpediente
        );

        if (!$expediente) {
            http_response_code(404);

            echo json_encode([
                'ok' => false,
                'error' => 'Expediente clínico no encontrado'
            ]);

            return;
        }

        if ($idTratamiento) {
            $tratamiento = $this->tratamiento->obtenerPorId(
                $idTratamiento
            );

            if (!$tratamiento) {
                http_response_code(404);

                echo json_encode([
                    'ok' => false,
                    'error' => 'Tratamiento no encontrado'
                ]);

                return;
            }

            if (
                (int) $tratamiento['id_paciente'] !==
                (int) $expediente['id_paciente']
            ) {
                http_response_code(400);

                echo json_encode([
                    'ok' => false,
                    'error' => 'El tratamiento no pertenece al paciente del expediente'
                ]);

                return;
            }

            if (
                in_array(
                    $tratamiento['estado'] ?? '',
                    [
                        'finalizado',
                        'cancelado'
                    ],
                    true
                )
            ) {
                http_response_code(400);

                echo json_encode([
                    'ok' => false,
                    'error' => 'No se pueden registrar avances en un tratamiento finalizado o cancelado'
                ]);

                return;
            }
        }

        if (mb_strlen($diagnostico) > 2000) {
            http_response_code(400);

            echo json_encode([
                'ok' => false,
                'error' => 'El diagnóstico es demasiado largo'
            ]);

            return;
        }

        if (mb_strlen($tratamientoRealizado) > 2000) {
            http_response_code(400);

            echo json_encode([
                'ok' => false,
                'error' => 'El tratamiento realizado es demasiado largo'
            ]);

            return;
        }

        if (
            mb_strlen($etapaActual) > 150 ||
            mb_strlen($siguienteEtapa) > 150
        ) {
            http_response_code(400);

            echo json_encode([
                'ok' => false,
                'error' => 'Las etapas no pueden superar los 150 caracteres'
            ]);

            return;
        }

        if (mb_strlen($observaciones) > 2000) {
            http_response_code(400);

            echo json_encode([
                'ok' => false,
                'error' => 'Las observaciones son demasiado largas'
            ]);

            return;
        }

        $ses = AuthService::usuarioActual();

        $esOdontologo =
            ($ses['rol'] ?? '') === 'odontologo';

        $visiblePaciente =
            $esOdontologo &&
            !empty($datos['visible_paciente']);

        $datos['id_expediente'] = $idExpediente;
        $datos['id_tratamiento'] = $idTratamiento ?: null;
        $datos['id_odontologo'] = $ses['id'];
        $datos['diagnostico'] = $diagnostico;
        $datos['tratamiento_realizado'] = $tratamientoRealizado;
        $datos['etapa_actual'] = $etapaActual;
        $datos['siguiente_etapa'] = $siguienteEtapa;
        $datos['observaciones'] = $observaciones;
        $datos['visible_paciente'] = $visiblePaciente ? 1 : 0;

        $id = $this->expediente->registrarAtencion(
            $datos
        );

        $detalle =
            "Atención clínica ID $id en expediente ID $idExpediente";

        if ($idTratamiento) {
            $detalle .=
                " asociada al tratamiento ID $idTratamiento";
        }

        Bitacora::registrar(
            'ATENCION_REGISTRADA',
            $detalle,
            $ses['id'],
            $ses['usuario']
        );

        echo json_encode([
            'ok' => true,
            'id_atencion' => $id
        ]);
    }

    public function actualizarPaciente(): void
    {
        header('Content-Type: application/json; charset=utf-8');

        try {
            $datos = $this->bodyJson();

            $idPaciente = (int) ($datos['id_paciente'] ?? 0);

            if (!$idPaciente) {
                http_response_code(400);

                echo json_encode([
                    'ok' => false,
                    'error' => 'Falta id_paciente'
                ]);

                return;
            }

            $this->paciente->actualizar(
                $idPaciente,
                $datos
            );

            $ses = AuthService::usuarioActual();

            Bitacora::registrar(
                'PACIENTE_ACTUALIZADO',
                "Datos clínicos del paciente ID $idPaciente actualizados",
                $ses['id'],
                $ses['usuario']
            );

            echo json_encode([
                'ok' => true
            ]);

        } catch (Throwable $e) {
            http_response_code(500);

            echo json_encode([
                'ok' => false,
                'error' => $e->getMessage()
            ]);
        }
    }

    private function bodyJson(): array
    {
        $raw = file_get_contents(
            'php://input'
        );

        return $raw
            ? (
                json_decode(
                    $raw,
                    true
                ) ?? []
            )
            : [];
    }
}