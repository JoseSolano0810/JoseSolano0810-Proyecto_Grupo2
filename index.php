<?php
// Silenciar errores de display ANTES de cualquier require, para que los
// warnings de XAMPP no contaminen respuestas JSON. El log de PHP sigue activo.
$_accionTemp = $_GET['accion'] ?? '';
if (str_contains($_accionTemp, '.')) {
    ini_set('display_errors', '0');
}
unset($_accionTemp);

define('ROOT_PATH', str_replace('\\', '/', __DIR__));

require_once __DIR__ . '/config/config.php';
require_once ROOT_PATH . '/database/Database.php';
require_once ROOT_PATH . '/models/Usuario.php';
require_once ROOT_PATH . '/services/AuthService.php';
require_once ROOT_PATH . '/controllers/LoginController.php';
require_once ROOT_PATH . '/controllers/UsuarioController.php';
require_once ROOT_PATH . '/controllers/CitaController.php';
require_once ROOT_PATH . '/controllers/PacienteController.php';
require_once ROOT_PATH . '/controllers/TratamientoController.php';
require_once ROOT_PATH . '/controllers/NotificacionController.php';
require_once ROOT_PATH . '/controllers/CotizacionController.php';
require_once ROOT_PATH . '/controllers/PagoController.php';
require_once ROOT_PATH . '/models/Pago.php';
require_once ROOT_PATH . '/controllers/BitacoraController.php';
require_once ROOT_PATH . '/controllers/ExpedienteController.php';
require_once ROOT_PATH . '/controllers/OdontogramaController.php';
require_once ROOT_PATH . '/controllers/DocumentoController.php';
require_once ROOT_PATH . '/models/Bitacora.php';
require_once ROOT_PATH . '/services/RecordatorioService.php';
require_once ROOT_PATH . '/controllers/InventarioController.php';
require_once ROOT_PATH . '/controllers/AsistenteController.php';
require_once ROOT_PATH . '/controllers/ReporteController.php';
require_once ROOT_PATH . '/controllers/AsistenteReportesController.php';
require_once ROOT_PATH . '/controllers/AsistenteSolicitudController.php';

$accion = $_GET['accion'] ?? 'inicio';
$metodo = $_SERVER['REQUEST_METHOD'];

if (str_contains($accion, '.')) {
    header('Content-Type: application/json; charset=utf-8');
    // Evitar que warnings de PHP contaminen el JSON (especialmente en XAMPP con display_errors=On)
    ini_set('display_errors', '0');
}

switch ($accion) {

    case 'inicio':
    case 'login':
        $ctrl = new LoginController();
        if ($metodo === 'POST') {
            $ctrl->autenticar();
        } else {
            $ctrl->mostrar();
        }
        break;

    case 'logout':
        AuthService::logout($_GET['motivo'] ?? '');
        break;

    // mantiene viva la sesión mientras el usuario interactúa (USU-04)
    case 'ping':
        AuthService::requerir(AuthService::ROLES);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true]);
        break;

    // el usuario cambia su propia contraseña
    case 'perfil.contrasena':
        header('Content-Type: application/json; charset=utf-8');
        (new LoginController())->cambiarContrasena();
        break;

    // PAC-08: enlace de una notificación (correo o campana); pide login si no hay sesión
    case 'abrir_notificacion':
        NotificacionController::abrir();
        break;

    // PAC-08: campana de notificaciones del portal del paciente
    case 'notificaciones.listar':
        (new NotificacionController())->listar();
        break;

    case 'notificaciones.leer':
        (new NotificacionController())->leer();
        break;

    // bitácora
    case 'bitacora.listar':
        (new BitacoraController())->listar();
        break;

    //inventario 
    // ── Inventario ─────────────────────────────────────────────
    case 'inventario.listar':
        (new InventarioController())->listar();
        break;

    case 'inventario.crear':
        (new InventarioController())->crear();
        break;

    case 'inventario.editar':
        (new InventarioController())->editar();
        break;

    case 'inventario.desactivar':
        (new InventarioController())->desactivar();
        break;

    case 'inventario.activar':
        (new InventarioController())->activar();
        break;

    case 'inventario.historial':
        (new InventarioController())->historial();
        break;

    case 'inventario.movimiento':
        (new InventarioController())->movimiento();
        break;

    // ── Asistente inteligente del paciente (ASI-01 a ASI-03) ──
    case 'asistente.consulta':
        (new AsistenteController())->consultar();
        break;

    case 'asistente.catalogos':
        (new AsistenteController())->catalogos();
        break;

    case 'asistente.reporte.enviar':
        (new AsistenteController())->enviarReporte();
        break;

    case 'asistente.reporte.cancelar':
        (new AsistenteController())->cancelarReporte();
        break;

    // ── Solicitud de cita desde un reporte del asistente (ASI-05) ──
    case 'asistente.disponibilidad':
        (new AsistenteSolicitudController())->disponibilidad();
        break;

    case 'asistente.solicitud.crear':
        (new AsistenteSolicitudController())->crear();
        break;

    case 'asistente.solicitud.cancelar':
        (new AsistenteSolicitudController())->cancelar();
        break;

    // ── Reportes del asistente para recepción / asistente dental (ASI-04) ──
    case 'asistente.reportes.listar':
        (new AsistenteReportesController())->listar();
        break;

    case 'asistente.reportes.detalle':
        (new AsistenteReportesController())->detalle();
        break;

    // ── Bandeja de solicitudes de cita para el personal (ASI-05) ──
    case 'asistente.solicitudes.listar':
        (new AsistenteReportesController())->solicitudes();
        break;

    case 'asistente.solicitudes.programada':
        (new AsistenteReportesController())->programada();
        break;

    case 'asistente.solicitudes.programarCita':
        (new AsistenteReportesController())->programarCita();
        break;

    case 'asistente.solicitudes.descartar':
        (new AsistenteReportesController())->descartar();
        break;

    // panel * rol
    case 'panel':
    case 'demo':
        AuthService::requerir(AuthService::ROLES);
        cargarPanel(AuthService::usuarioActual());
        break;

    case 'cambiar_rol':
        AuthService::requerir(AuthService::ROLES);
        AuthService::cambiarRolActivo($_GET['rol'] ?? '');
        header('Location: ' . BASE_URL . '/index.php?accion=panel');
        exit;

        // ── Usuarios ──────────────────────────────────────────────
    case 'usuarios.listar':
        (new UsuarioController())->listar();
        break;

    case 'usuarios.roles':
        (new UsuarioController())->roles();
        break;

    case 'usuarios.crear':
        $ctrl = new UsuarioController();
        $ctrl->crear();
        break;

    case 'usuarios.restablecer':
        $ctrl = new UsuarioController();
        $ctrl->restablecerContrasena();
        break;

    case 'usuarios.estado':
        $ctrl = new UsuarioController();
        $ctrl->cambiarEstado();
        break;

    case 'usuarios.editar':
        $ctrl = new UsuarioController();
        $ctrl->editar();
        break;

    case 'usuarios.asignarRol':
        $ctrl = new UsuarioController();
        $ctrl->asignarRol();
        break;

    // ── Citas ─────────────────────────────────────────────────
    case 'citas.listar':
        (new CitaController())->consultar();
        break;

    case 'citas.catalogos':
        (new CitaController())->catalogos();
        break;

    case 'citas.historial':
        (new CitaController())->historial();
        break;

    case 'citas.crear':
        (new CitaController())->crear();
        break;

    case 'citas.editar':
        (new CitaController())->editar();
        break;

    case 'citas.reprogramar':
        (new CitaController())->reprogramar();
        break;
            case 'citas.cambio.solicitar':
        (new CitaController())->solicitarCambio();
        break;

    case 'citas.cambio.responder':
        (new CitaController())->responderCambio();
        break;

    case 'citas.cambio.pendientes':
        (new CitaController())->cambiosPendientes();
        break;

    case 'citas.cancelar':
        (new CitaController())->cancelar();
        break;

    case 'citas.estado':
        (new CitaController())->cambiarEstado();
        break;

    case 'citas.recordatorios':
        (new CitaController())->recordatorios();
        break;

    case 'citas.recordatorios.ejecutar':
        (new CitaController())->ejecutarRecordatorios();
        break;

    // ── Pacientes ─────────────────────────────────────────────
    case 'pacientes.listar':
        $ctrl = new PacienteController();
        echo json_encode($ctrl->listar());
        break;

    case 'pacientes.crear':
        $ctrl = new PacienteController();
        $ctrl->crear();
        break;

    case 'pacientes.editarDatosBasicos':
        $ctrl = new PacienteController();
        $ctrl->editarDatosBasicos();
        break;

    // ── Cotizaciones ──────────────────────────────────────────
    case 'cotizaciones.listar':
        (new CotizacionController())->listarJson();
        break;

    case 'cotizaciones.crear':
        (new CotizacionController())->crear();
        break;

    case 'cotizaciones.estado':
        (new CotizacionController())->cambiarEstado();
        break;

    case 'cotizaciones.detalle':
        (new CotizacionController())->detalle();
        break;

    case 'cotizaciones.tratamientosDisponibles':
        (new CotizacionController())->tratamientosDisponibles();
        break;

    // ── Pagos ─────────────────────────────────────────────────
    case 'pagos.listar':
        $ctrl = new PagoController();
        echo json_encode($ctrl->listar());
        break;

    case 'pagos.estadoFinanciero':
        $ctrl = new PagoController();
        $ctrl->estadoFinanciero();
        break;

    case 'pagos.registrar':
        $ctrl = new PagoController();
        $ctrl->registrar();
        break;


    // ── Expedientes clínicos  ────────────────
    case 'expedientes.pacientes':
        (new ExpedienteController())->listarPacientes();
        break;

    case 'expedientes.obtener':
        (new ExpedienteController())->obtener();
        break;

    case 'expedientes.tratamientos':
        (new ExpedienteController())->listarTratamientos();
        break;

    case 'expedientes.crear':
        (new ExpedienteController())->crear();
        break;

    case 'expedientes.actualizar':
        (new ExpedienteController())->actualizar();
        break;

    case 'expedientes.atenciones':
        (new ExpedienteController())->listarAtenciones();
        break;

    case 'expedientes.atencion.registrar':
        (new ExpedienteController())->registrarAtencion();
        break;

    case 'expedientes.paciente.actualizar':
        (new ExpedienteController())->actualizarPaciente();
        break;

    // ── Odontograma  ─────────────────────────
    case 'odontograma.obtener':
        (new OdontogramaController())->obtener();
        break;

    case 'odontograma.guardar':
        (new OdontogramaController())->guardar();
        break;

    // ── Documentos clínicos  ──────────────────────────
    case 'documentos.listar':
        (new DocumentoController())->listar();
        break;

    case 'documentos.subir':
        (new DocumentoController())->subir();
        break;

    case 'documentos.descargar':
        // Descarga directa — no JSON, sirve el archivo con headers
        (new DocumentoController())->descargar();
        break;

    case 'documentos.eliminar':
        (new DocumentoController())->eliminar();
        break;

    // ── Tratamientos ──────────────────────────────────────────
    case 'tratamientos.listar':
        (new TratamientoController())->consultar();
        break;

    case 'tratamientos.detalle':
        (new TratamientoController())->detalle();
        break;

    case 'tratamientos.catalogos':
        (new TratamientoController())->catalogos();
        break;

    case 'tratamientos.crear':
        (new TratamientoController())->crear();
        break;

    case 'tratamientos.estado':
        (new TratamientoController())->actualizarEstado();
        break;

    case 'tratamientos.asociar':
        (new TratamientoController())->asociar();
        break;

        // Portal del paciente: solo los tratamientos del paciente autenticado
    case 'tratamientos.mios':
        (new TratamientoController())->misTratamientos();
        break;

    case 'tratamientos.odontograma':
        (new TratamientoController())->odontograma();
        break;

    // ── Reportes del administrador  ──────────
    case 'reportes.citas':
        (new ReporteController())->citas();
        break;

    case 'reportes.financiero':
        (new ReporteController())->financiero();
        break;

    case 'reportes.egreso.crear':
        (new ReporteController())->egresoCrear();
        break;

    case 'reportes.egreso.eliminar':
        (new ReporteController())->egresoEliminar();
        break;

    default:
        http_response_code(404);
        $ctrl = new LoginController();
        $ctrl->mostrar();
        break;
}

/**
 * Panel * rol
 */
function cargarPanel(array $sesion): void
{
    $usuario       = ['nombre' => $sesion['nombre'], 'iniciales' => $sesion['iniciales']];
    $rol           = $sesion['rol'];                 // rol activo
    $roles_sesion  = $sesion['roles'] ?? [$rol];     // todos sus roles
    $pagina_activa = 'inicio';
    $notif_campana = (new NotificacionController())->datosCampana();   // campana del topbar (todos los roles)

    switch ($rol) {

        case 'administrador':
        case 'odontologo':
            $citas        = (new CitaController())->listar();
            $pacientes    = (new PacienteController())->listar();
            $tratamientos = (new TratamientoController())->listarGestion();
            $cotizaciones = (new CotizacionController())->listar();
            $pagos        = (new PagoController())->listar();
            $usuarios_sistema = [];
            $roles            = [];

            if ($rol === 'administrador') {
                $datos            = (new UsuarioController())->datosVista();
                $usuarios_sistema = $datos['usuarios'];
                $roles            = $datos['roles'];
            }

            require ROOT_PATH . '/views/odontologo/index.php';
            break;

        case 'recepcionista':
            $citas        = (new CitaController())->listar();
            $pacientes    = (new PacienteController())->listar();
            $cotizaciones = (new CotizacionController())->listar();
            $pagos        = (new PagoController())->listar();

            require ROOT_PATH . '/views/recepcionista/index.php';
            break;

        case 'asistente_dental':
            $citas        = (new CitaController())->listar();
            $pacientes    = (new PacienteController())->listar();
            $cotizaciones = [];
            $pagos        = [];

            require ROOT_PATH . '/views/recepcionista/index.php';
            break;

        case 'paciente':
            $citaCtrl         = new CitaController();
            $mis_citas        = $citaCtrl->listarMisCitas();
            $proxima_cita     = $citaCtrl->proximaCita();
            $mis_tratamientos = (new TratamientoController())->listarPortalPaciente();

            // PAC-08 esc. 2: tratamiento a abrir al llegar desde una notificación
            $abrir_tratamiento = (int) ($_GET['trat'] ?? 0);

            try {
                $resumen_pagos = (new Pago())->resumenPortalPaciente((int) $sesion['id']);
            } catch (Throwable $e) {
                $resumen_pagos = [
                    'pagos' => [],
                    'pendientes' => [],
                    'saldo' => 0.0
                ];
            }

            require ROOT_PATH . '/views/paciente/index.php';
            break;

        default:
            AuthService::logout();
    }
}