<?php

require_once ROOT_PATH . '/database/Database.php';

class ExpedienteClinico
{
    private PDO $db;
    private static bool $tablasListas = false;

    public function __construct()
    {
        $this->db = Database::getInstance()->getConnection();
        $this->asegurarTablas();
    }

    private function columnaExiste(string $tabla, string $columna): bool
    {
        $stmt = $this->db->prepare(
            "SELECT COUNT(*)
             FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = ?
               AND COLUMN_NAME = ?"
        );
        $stmt->execute([$tabla, $columna]);

        return (bool) $stmt->fetchColumn();
    }

    private function asegurarTablas(): void
    {
        if (self::$tablasListas) return;

        $this->db->exec(
            "CREATE TABLE IF NOT EXISTS expediente_clinico (
                id_expediente         INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
                id_paciente           INT(11) UNSIGNED NOT NULL,
                motivo_consulta       TEXT NOT NULL,
                antecedentes          TEXT DEFAULT NULL,
                alergias              TEXT DEFAULT NULL,
                medicamentos_actuales TEXT DEFAULT NULL,
                enfermedades          TEXT DEFAULT NULL,
                observaciones         TEXT DEFAULT NULL,
                created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id_expediente),
                UNIQUE KEY uq_expediente_paciente (id_paciente),
                CONSTRAINT fk_expediente_paciente FOREIGN KEY (id_paciente)
                    REFERENCES paciente (id_paciente) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );

        $this->db->exec(
            "CREATE TABLE IF NOT EXISTS atencion_clinica (
                id_atencion           INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
                id_expediente         INT(11) UNSIGNED NOT NULL,
                id_tratamiento        INT(11) UNSIGNED DEFAULT NULL,
                id_odontologo         INT(11) NOT NULL,
                diagnostico           TEXT NOT NULL,
                tratamiento_realizado TEXT DEFAULT NULL,
                etapa_actual          VARCHAR(150) DEFAULT NULL,
                siguiente_etapa       VARCHAR(150) DEFAULT NULL,
                observaciones         TEXT DEFAULT NULL,
                visible_paciente      TINYINT(1) NOT NULL DEFAULT 0,
                created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id_atencion),
                KEY idx_atencion_expediente (id_expediente),
                KEY idx_atencion_tratamiento (id_tratamiento),
                KEY idx_atencion_odontologo (id_odontologo),
                CONSTRAINT fk_atencion_expediente FOREIGN KEY (id_expediente)
                    REFERENCES expediente_clinico (id_expediente) ON DELETE CASCADE,
                CONSTRAINT fk_atencion_odontologo FOREIGN KEY (id_odontologo)
                    REFERENCES usuario (id_usuario)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );

        if (!$this->columnaExiste('atencion_clinica', 'id_tratamiento')) {
            $this->db->exec(
                "ALTER TABLE atencion_clinica
                 ADD COLUMN id_tratamiento INT(11) UNSIGNED DEFAULT NULL
                 AFTER id_expediente"
            );
        }

        if (!$this->columnaExiste('atencion_clinica', 'etapa_actual')) {
            $this->db->exec(
                "ALTER TABLE atencion_clinica
                 ADD COLUMN etapa_actual VARCHAR(150) DEFAULT NULL
                 AFTER tratamiento_realizado"
            );
        }

        if (!$this->columnaExiste('atencion_clinica', 'siguiente_etapa')) {
            $this->db->exec(
                "ALTER TABLE atencion_clinica
                 ADD COLUMN siguiente_etapa VARCHAR(150) DEFAULT NULL
                 AFTER etapa_actual"
            );
        }

        if (!$this->columnaExiste('atencion_clinica', 'visible_paciente')) {
            $this->db->exec(
                "ALTER TABLE atencion_clinica
                 ADD COLUMN visible_paciente TINYINT(1) NOT NULL DEFAULT 0
                 AFTER observaciones"
            );
        }

        self::$tablasListas = true;
    }

    public function obtenerPorPaciente(int $idPaciente): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT e.*,
                    u.nombre_completo AS paciente_nombre,
                    u.identificacion AS paciente_cedula
             FROM expediente_clinico e
             JOIN paciente p ON p.id_paciente = e.id_paciente
             JOIN usuario u ON u.id_usuario = p.id_usuario
             WHERE e.id_paciente = ?"
        );
        $stmt->execute([$idPaciente]);

        return $stmt->fetch() ?: null;
    }

    public function mapaPorPaciente(): array
    {
        $map = [];

        foreach ($this->db->query(
            "SELECT id_paciente, id_expediente
             FROM expediente_clinico"
        ) as $f) {
            $map[(int) $f['id_paciente']] = (int) $f['id_expediente'];
        }

        return $map;
    }

    public function obtenerPorId(int $idExpediente): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT e.*,
                    u.nombre_completo AS paciente_nombre,
                    u.identificacion AS paciente_cedula
             FROM expediente_clinico e
             JOIN paciente p ON p.id_paciente = e.id_paciente
             JOIN usuario u ON u.id_usuario = p.id_usuario
             WHERE e.id_expediente = ?"
        );
        $stmt->execute([$idExpediente]);

        return $stmt->fetch() ?: null;
    }

    public function crear(array $datos): int
    {
        $this->db->prepare(
            "INSERT INTO expediente_clinico
             (id_paciente, motivo_consulta, antecedentes, alergias,
              medicamentos_actuales, enfermedades, observaciones)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        )->execute([
            $datos['id_paciente'],
            $datos['motivo_consulta'],
            ($datos['antecedentes'] ?? '') ?: null,
            ($datos['alergias'] ?? '') ?: null,
            ($datos['medicamentos_actuales'] ?? '') ?: null,
            ($datos['enfermedades'] ?? '') ?: null,
            ($datos['observaciones'] ?? '') ?: null,
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function actualizar(int $idExpediente, array $datos): void
    {
        $this->db->prepare(
            "UPDATE expediente_clinico
             SET motivo_consulta = ?,
                 antecedentes = ?,
                 alergias = ?,
                 medicamentos_actuales = ?,
                 enfermedades = ?,
                 observaciones = ?
             WHERE id_expediente = ?"
        )->execute([
            $datos['motivo_consulta'],
            ($datos['antecedentes'] ?? '') ?: null,
            ($datos['alergias'] ?? '') ?: null,
            ($datos['medicamentos_actuales'] ?? '') ?: null,
            ($datos['enfermedades'] ?? '') ?: null,
            ($datos['observaciones'] ?? '') ?: null,
            $idExpediente,
        ]);
    }

    public function atenciones(int $idExpediente, ?int $idTratamiento = null): array
    {
        $sql =
            "SELECT a.*, o.nombre_completo AS odontologo
             FROM atencion_clinica a
             JOIN usuario o ON o.id_usuario = a.id_odontologo
             WHERE a.id_expediente = ?";

        $params = [$idExpediente];

        if ($idTratamiento) {
            $sql .= " AND a.id_tratamiento = ?";
            $params[] = $idTratamiento;
        }

        $sql .= " ORDER BY a.created_at DESC, a.id_atencion DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    public function ultimaAtencionTratamiento(
        int $idExpediente,
        int $idTratamiento
    ): ?array {
        $stmt = $this->db->prepare(
            "SELECT a.*, o.nombre_completo AS odontologo
             FROM atencion_clinica a
             JOIN usuario o ON o.id_usuario = a.id_odontologo
             WHERE a.id_expediente = ?
               AND a.id_tratamiento = ?
             ORDER BY a.created_at DESC, a.id_atencion DESC
             LIMIT 1"
        );
        $stmt->execute([$idExpediente, $idTratamiento]);

        return $stmt->fetch() ?: null;
    }

    public function registrarAtencion(array $datos): int
    {
        $this->db->prepare(
            "INSERT INTO atencion_clinica
             (id_expediente, id_tratamiento, id_odontologo, diagnostico,
              tratamiento_realizado, etapa_actual, siguiente_etapa,
              observaciones, visible_paciente)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
        )->execute([
            $datos['id_expediente'],
            !empty($datos['id_tratamiento'])
                ? (int) $datos['id_tratamiento']
                : null,
            $datos['id_odontologo'],
            $datos['diagnostico'],
            ($datos['tratamiento_realizado'] ?? '') ?: null,
            ($datos['etapa_actual'] ?? '') ?: null,
            ($datos['siguiente_etapa'] ?? '') ?: null,
            ($datos['observaciones'] ?? '') ?: null,
            !empty($datos['visible_paciente']) ? 1 : 0,
        ]);

        return (int) $this->db->lastInsertId();
    }
}