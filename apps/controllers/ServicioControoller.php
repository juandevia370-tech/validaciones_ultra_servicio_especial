<?php

require_once __DIR__ . '/../models/Servicio.php';
require_once __DIR__ . '/../models/Cliente.php';
require_once __DIR__ . '/../models/Conductor.php';
require_once __DIR__ . '/../models/Pasajero.php';
require_once __DIR__ . '/../models/Vehiculo.php';
require_once __DIR__ . '/../models/Destino.php';

class ServicioController
{
    private $servicioModel;
    private $clienteModel;
    private $conductorModel;
    private $pasajeroModel;
    private $vehiculoModel;
    private $destinoModel;

    public function __construct($conexion)
    {
        $this->servicioModel =
            new Servicio($conexion);
        $this->clienteModel = new Cliente($conexion);
        $this->conductorModel = new Conductor($conexion);
        $this->pasajeroModel = new Pasajero($conexion);
        $this->vehiculoModel = new Vehiculo($conexion);
        $this->destinoModel = new Destino($conexion);
    }

    public function index()
    {
        return $this->servicioModel->obtenerTodos();
    }

    public function crear()
    {
        $catalogos = $this->cargarCatalogos();
        $clientes = $catalogos['clientes'];
        $pasajeros = $catalogos['pasajeros'];
        $conductores = $catalogos['conductores'];
        $vehiculos = $catalogos['vehiculos'];
        $destinos = $catalogos['destinos'];

        require __DIR__ . '/../views/servicio/crear.php';
    }

    private function datosFormulario()
    {
        $campos = [
            'cliente_id', 'pasajero_id', 'conductor_id', 'vehiculo_id', 'destino_id',
            'telefono_contacto', 'ciudad_origen', 'direccion_origen', 'ciudad_destino',
            'direccion_destino', 'fecha_servicio', 'hora_servicio', 'hora_llegada', 'flete',
            'estado', 'tipo_servicio', 'observaciones',
        ];
        $datos = [];
        foreach ($campos as $campo) {
            $datos[$campo] = is_string($_POST[$campo] ?? null) ? $_POST[$campo] : '';
        }

        return $datos;
    }

    /**
     * Paradas adicionales del formulario (listas parada_ciudad[] y parada_direccion[]).
     */
    private function paradasFormulario()
    {
        $ciudades = is_array($_POST['parada_ciudad'] ?? null) ? array_values($_POST['parada_ciudad']) : [];
        $direcciones = is_array($_POST['parada_direccion'] ?? null) ? array_values($_POST['parada_direccion']) : [];
        $paradas = [];
        $total = min(max(count($ciudades), count($direcciones)), 50);
        for ($i = 0; $i < $total; $i++) {
            $paradas[] = [
                'ciudad' => is_string($ciudades[$i] ?? null) ? $ciudades[$i] : '',
                'direccion' => is_string($direcciones[$i] ?? null) ? $direcciones[$i] : '',
            ];
        }

        return $paradas;
    }

    public function guardar()
    {
        try {
            return $this->servicioModel->guardar($this->datosFormulario(), $this->paradasFormulario());
        } catch (InvalidArgumentException $e) {
            $_SESSION['flash_error'] = $e->getMessage();
            return false;
        }
    }

    public function resultado($registros)
    {
        if (!is_array($registros) || $registros === []) {
            $registros = $this->index();
        }

        require __DIR__ . '/../views/resultado.php';
    }

    public function show($id)
    {
        return $this->servicioModel->getById($id);
    }

    public function editar()
    {
        $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
        if (!$id || $id < 1) {
            http_response_code(400);
            exit('ID de servicio no válido.');
        }

        $servicio = $this->servicioModel->getById($id);
        if (!$servicio) {
            http_response_code(404);
            exit('Servicio no encontrado.');
        }
        if ($servicio['bloqueado']) {
            $_SESSION['flash_error'] = Servicio::MENSAJE_BLOQUEADO;
            header('Location: ' . app_url('/servicio/ver?id=' . (int) $id . '&msg=error'));
            exit;
        }
        $paradas = $this->servicioModel->obtenerParadas($id);
        $aviso = self::avisoDeLaUrl();

        $catalogos = $this->cargarCatalogos();
        $clientes = $catalogos['clientes'];
        $pasajeros = $catalogos['pasajeros'];
        $conductores = $catalogos['conductores'];
        $vehiculos = $catalogos['vehiculos'];
        $destinos = $catalogos['destinos'];

        require __DIR__ . '/../views/servicio/editar.php';
    }

    public function actualizar()
    {
        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        $ok = false;
        if ($id && $id > 0) {
            try {
                $ok = $this->servicioModel->actualizar($id, $this->datosFormulario(), $this->paradasFormulario());
            } catch (InvalidArgumentException $e) {
                $_SESSION['flash_error'] = $e->getMessage();
            }
        }

        if ($ok) {
            header('Location: ' . app_url('/servicio/ver?id=' . (int) $id . '&msg=editado'));
        } elseif ($id && $id > 0) {
            // Vuelve al formulario con el motivo del error (si quedó finalizado, editar lleva al detalle).
            header('Location: ' . app_url('/servicio/editar?id=' . (int) $id . '&msg=error'));
        } else {
            header('Location: ' . app_url('/?tabla=servicios&msg=error'));
        }
        exit;
    }

    public function eliminar()
    {
        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        $ok = false;
        try {
            $ok = $id && $id > 0 && $this->servicioModel->eliminar($id);
        } catch (InvalidArgumentException $e) {
            $_SESSION['flash_error'] = $e->getMessage();
        }

        header('Location: ' . app_url('/?tabla=servicios&msg=' . ($ok ? 'eliminado' : 'error')));
        exit;
    }

    /**
     * Detalle del servicio: mensaje para el conductor, WhatsApp, llamadas y novedades.
     */
    public function ver()
    {
        $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
        if (!$id || $id < 1) {
            http_response_code(400);
            exit('ID de servicio no válido.');
        }

        $servicio = $this->servicioModel->getById($id);
        if (!$servicio) {
            http_response_code(404);
            exit('Servicio no encontrado.');
        }

        $paradas = $this->servicioModel->obtenerParadas($id);
        $novedades = $this->servicioModel->obtenerNovedades($id);
        $mensajeConductor = Servicio::mensajeConfirmacion($servicio, $paradas);
        $enlaceWhatsApp = Servicio::enlaceWhatsApp($servicio['telefono_conductor'] ?? '', $mensajeConductor);
        $llamarPasajero = Servicio::enlaceLlamada($servicio['telefono'] ?? '');
        $llamarConductor = Servicio::enlaceLlamada($servicio['telefono_conductor'] ?? '');
        $aviso = self::avisoDeLaUrl();

        require __DIR__ . '/../views/servicio/ver.php';
    }

    public function agregarNovedad()
    {
        $id = filter_input(INPUT_POST, 'servicio_id', FILTER_VALIDATE_INT);
        if (!$id || $id < 1) {
            http_response_code(400);
            exit('ID de servicio no válido.');
        }

        $ok = false;
        try {
            $usuario = $_SESSION['supabase_user']['email'] ?? '';
            $ok = $this->servicioModel->agregarNovedad(
                $id,
                is_string($_POST['reportado_por'] ?? null) ? $_POST['reportado_por'] : '',
                is_string($_POST['descripcion'] ?? null) ? $_POST['descripcion'] : '',
                is_string($usuario) ? $usuario : ''
            );
        } catch (InvalidArgumentException $e) {
            $_SESSION['flash_error'] = $e->getMessage();
        }

        header('Location: ' . app_url('/servicio/ver?id=' . (int) $id . '&msg=' . ($ok ? 'novedad' : 'error') . '#novedades'));
        exit;
    }

    /**
     * Mensaje de resultado (?msg=) para las páginas del servicio.
     */
    public static function avisoDeLaUrl()
    {
        $mensajes = [
            'creado' => 'Servicio creado. Ya puedes enviarle la confirmación al conductor.',
            'editado' => 'Servicio actualizado.',
            'novedad' => 'Novedad registrada.',
            'error' => 'No se pudo completar la operación. Verifica los datos.',
        ];
        $codigo = is_string($_GET['msg'] ?? null) ? $_GET['msg'] : '';
        $texto = $mensajes[$codigo] ?? '';
        if ($codigo === 'error' && !empty($_SESSION['flash_error']) && is_string($_SESSION['flash_error'])) {
            $texto = $_SESSION['flash_error'];
        }
        if ($codigo !== '') {
            unset($_SESSION['flash_error']);
        }

        return ['texto' => $texto, 'error' => $codigo === 'error'];
    }

    private function cargarCatalogos()
    {
        return [
            'clientes' => $this->clienteModel->obtenerTodos(),
            'pasajeros' => $this->pasajeroModel->obtenerTodos(),
            'conductores' => $this->conductorModel->obtenerTodos(),
            'vehiculos' => $this->vehiculoModel->obtenerTodos(),
            'destinos' => $this->destinoModel->obtenerTodos(),
        ];
    }
}