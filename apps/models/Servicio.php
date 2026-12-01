<?php

require_once __DIR__ . '/Vehiculo.php';

class Servicio
{
    public const ESTADOS = ['Pendiente', 'Asignado', 'Confirmado', 'Finalizado', 'Cancelado'];
    // Estados en los que el servicio puede quedar sin conductor ni placa.
    public const ESTADOS_SIN_ASIGNACION = ['Pendiente', 'Cancelado'];
    public const TIPOS_SERVICIO = ['Ida', 'Vuelta', 'Entrada al aeropuerto', 'Salida del aeropuerto', 'Disponibilidad'];
    // Quién puede reportar una novedad del servicio.
    public const REPORTANTES = ['Conductor', 'Pasajero', 'Cliente', 'Operación', 'Otro'];
    public const MAX_PARADAS = 10;
    public const MENSAJE_BLOQUEADO = 'Este servicio está finalizado y ya no se puede modificar.';

    private $conexion;

    private $nombre;
    private $descripcion;
    private $precio;
    private $duracionMinutos;

    public function __construct(
        $conexion,
        $nombre = '',
        $descripcion = '',
        $precio = 0,
        $duracionMinutos = 0
    ) {
        $this->conexion = $conexion;

        if ($nombre !== '') {
            $this->setNombre($nombre);
        }

        if ($descripcion !== '') {
            $this->setDescripcion($descripcion);
        }

        if ($precio > 0) {
            $this->setPrecio($precio);
        }

        if ($duracionMinutos > 0) {
            $this->setDuracionMinutos($duracionMinutos);
        }
    }

    public function setNombre($nombre)
    {
        if (trim($nombre) === '') {
            throw new InvalidArgumentException(
                'El nombre no puede estar vacío.'
            );
        }

        $this->nombre = $nombre;
    }

    public function getNombre()
    {
        return $this->nombre;
    }


    public function setDescripcion($descripcion)
    {
        if (trim($descripcion) === '') {
            throw new InvalidArgumentException(
                'La descripción no puede estar vacía.'
            );
        }

        $this->descripcion = $descripcion;
    }

    public function getDescripcion()
    {
        return $this->descripcion;
    }


    public function setPrecio($precio)
    {
        if ($precio <= 0) {
            throw new InvalidArgumentException(
                'El precio debe ser mayor que cero.'
            );
        }

        $this->precio = $precio;
    }

    public function getPrecio()
    {
        return $this->precio;
    }


    public function setDuracionMinutos($duracionMinutos)
    {
        if ($duracionMinutos <= 0) {
            throw new InvalidArgumentException(
                'La duración debe ser mayor que cero.'
            );
        }

        $this->duracionMinutos = $duracionMinutos;
    }

    public function getDuracionMinutos()
    {
        return $this->duracionMinutos;
    }

    private function esPostgres()
    {
        return $this->conexion->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql';
    }

    /**
     * Valida un ID opcional: devuelve null si viene vacío.
     */
    private static function idOpcional($valor, $nombre)
    {
        if ($valor === null || trim((string) $valor) === '') {
            return null;
        }
        $id = filter_var($valor, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            throw new InvalidArgumentException('Selecciona un ' . $nombre . ' válido.');
        }

        return $id;
    }

    /**
     * Valida y normaliza los datos de un servicio (campos de la confirmación
     * que se envía al conductor). Lanza InvalidArgumentException con un
     * mensaje claro si algo no es válido.
     */
    private function validarDatos(array $datos)
    {
        $parametros = [];

        $estado = trim((string) ($datos['estado'] ?? ''));
        if (!in_array($estado, self::ESTADOS, true)) {
            throw new InvalidArgumentException('Selecciona un estado válido.');
        }
        $parametros[':estado'] = $estado;

        $tipoServicio = trim((string) ($datos['tipo_servicio'] ?? ''));
        if (!in_array($tipoServicio, self::TIPOS_SERVICIO, true)) {
            throw new InvalidArgumentException('Selecciona el tipo de servicio.');
        }
        $parametros[':tipo_servicio'] = $tipoServicio;

        $obligatorios = [
            'cliente_id' => 'cliente',
            'pasajero_id' => 'pasajero',
            'destino_id' => 'ruta',
        ];
        foreach ($obligatorios as $campo => $nombre) {
            $valor = self::idOpcional($datos[$campo] ?? null, $nombre);
            if ($valor === null) {
                throw new InvalidArgumentException('Selecciona un ' . $nombre . ' válido.');
            }
            $parametros[':' . $campo] = $valor;
        }

        // Conductor y placa pueden quedar sin asignar mientras el servicio está
        // Pendiente o Cancelado; en los demás estados son obligatorios.
        $parametros[':conductor_id'] = self::idOpcional($datos['conductor_id'] ?? null, 'conductor');
        $parametros[':vehiculo_id'] = self::idOpcional($datos['vehiculo_id'] ?? null, 'vehículo');
        if (!in_array($estado, self::ESTADOS_SIN_ASIGNACION, true)) {
            if ($parametros[':conductor_id'] === null) {
                throw new InvalidArgumentException('Para dejar el servicio en "' . $estado . '" asigna un conductor.');
            }
            if ($parametros[':vehiculo_id'] === null) {
                throw new InvalidArgumentException('Para dejar el servicio en "' . $estado . '" asigna una placa.');
            }
        }

        $textos = [
            'telefono_contacto' => ['Teléfono', 20, true],
            'ciudad_origen' => ['Ciudad de origen', 100, true],
            'direccion_origen' => ['Dirección de origen', 150, true],
            'ciudad_destino' => ['Ciudad de destino', 100, true],
            'direccion_destino' => ['Dirección de destino', 150, true],
            'observaciones' => ['Observaciones', 1000, false],
        ];
        foreach ($textos as $campo => [$etiqueta, $maximo, $obligatorio]) {
            $valor = trim((string) ($datos[$campo] ?? ''));
            if ($obligatorio && $valor === '') {
                throw new InvalidArgumentException('Completa el campo "' . $etiqueta . '".');
            }
            if (mb_strlen($valor) > $maximo) {
                throw new InvalidArgumentException('"' . $etiqueta . '" admite máximo ' . $maximo . ' caracteres.');
            }
            $parametros[':' . $campo] = $valor !== '' ? $valor : null;
        }

        $fecha = trim((string) ($datos['fecha_servicio'] ?? ''));
        $hora = trim((string) ($datos['hora_servicio'] ?? ''));
        $fechaValida = DateTime::createFromFormat('!Y-m-d', $fecha);
        if (!$fechaValida || $fechaValida->format('Y-m-d') !== $fecha) {
            throw new InvalidArgumentException('La fecha del servicio no es válida.');
        }
        $horaLlegada = trim((string) ($datos['hora_llegada'] ?? ''));
        $patronHora = '/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/';
        if (!preg_match($patronHora, $hora)) {
            throw new InvalidArgumentException('La hora de salida no es válida.');
        }
        if (!preg_match($patronHora, $horaLlegada)) {
            throw new InvalidArgumentException('Completa una hora de llegada válida.');
        }
        $parametros[':fecha_servicio'] = $fecha;
        $parametros[':hora_servicio'] = strlen($hora) === 5 ? $hora . ':00' : $hora;
        $parametros[':hora_llegada'] = strlen($horaLlegada) === 5 ? $horaLlegada . ':00' : $horaLlegada;

        $flete = str_replace([' ', '$'], '', (string) ($datos['flete'] ?? ''));
        $flete = filter_var($flete, FILTER_VALIDATE_FLOAT);
        if ($flete === false || $flete < 0 || $flete > 9999999999) {
            throw new InvalidArgumentException('El flete debe ser un valor numérico mayor o igual a cero.');
        }
        $parametros[':flete'] = number_format($flete, 2, '.', '');

        return $parametros;
    }

    /**
     * Valida las paradas adicionales: lista de ['ciudad' => ..., 'direccion' => ...].
     * Las filas vacías se ignoran.
     */
    private function validarParadas(array $paradas)
    {
        $validas = [];
        foreach ($paradas as $parada) {
            $ciudad = trim((string) ($parada['ciudad'] ?? ''));
            $direccion = trim((string) ($parada['direccion'] ?? ''));
            if ($ciudad === '' && $direccion === '') {
                continue;
            }
            $numero = count($validas) + 1;
            if ($direccion === '') {
                throw new InvalidArgumentException('Completa la dirección de la parada ' . $numero . '.');
            }
            if (mb_strlen($ciudad) > 100 || mb_strlen($direccion) > 150) {
                throw new InvalidArgumentException('La parada ' . $numero . ' es demasiado larga.');
            }
            $validas[] = ['ciudad' => $ciudad !== '' ? $ciudad : null, 'direccion' => $direccion];
        }
        if (count($validas) > self::MAX_PARADAS) {
            throw new InvalidArgumentException('Se admiten máximo ' . self::MAX_PARADAS . ' paradas por servicio.');
        }

        return $validas;
    }

    private function guardarParadas($servicioId, array $paradas)
    {
        $consulta = $this->conexion->prepare(
            'INSERT INTO servicio_paradas (servicio_id, orden, ciudad, direccion)
             VALUES (:servicio_id, :orden, :ciudad, :direccion)'
        );
        foreach ($paradas as $indice => $parada) {
            $consulta->execute([
                ':servicio_id' => (int) $servicioId,
                ':orden' => $indice + 1,
                ':ciudad' => $parada['ciudad'],
                ':direccion' => $parada['direccion'],
            ]);
        }
    }

    /**
     * Estado actual del servicio, bloqueando la fila hasta el fin de la transacción.
     */
    private function estadoActualParaModificar($id)
    {
        $consulta = $this->conexion->prepare('SELECT estado FROM servicios WHERE id = :id FOR UPDATE');
        $consulta->execute([':id' => (int) $id]);
        $estado = $consulta->fetchColumn();

        return $estado === false ? null : (string) $estado;
    }

    private function deshacer()
    {
        if ($this->conexion->inTransaction()) {
            $this->conexion->rollBack();
        }
    }

    /**
     * Crea el servicio con su ticket automático y sus paradas.
     * Devuelve el ID del servicio creado o false si no se pudo guardar.
     */
    public function guardar($datos, array $paradas = [])
    {
        $parametros = $this->validarDatos($datos);
        $paradas = $this->validarParadas($paradas);

        try {
            $this->conexion->beginTransaction();

            $sql = 'INSERT INTO servicios
                        (cliente_id, pasajero_id, conductor_id, vehiculo_id, destino_id, tipo_servicio,
                         telefono_contacto, ciudad_origen, direccion_origen, ciudad_destino,
                         direccion_destino, fecha_servicio, hora_servicio, hora_llegada, flete,
                         estado, observaciones)
                    VALUES
                        (:cliente_id, :pasajero_id, :conductor_id, :vehiculo_id, :destino_id, :tipo_servicio,
                         :telefono_contacto, :ciudad_origen, :direccion_origen, :ciudad_destino,
                         :direccion_destino, :fecha_servicio, :hora_servicio, :hora_llegada, :flete,
                         :estado, :observaciones)';
            if ($this->esPostgres()) {
                $consulta = $this->conexion->prepare($sql . ' RETURNING id');
                $consulta->execute($parametros);
                $id = (int) $consulta->fetchColumn();
            } else {
                $this->conexion->prepare($sql)->execute($parametros);
                $id = (int) $this->conexion->lastInsertId();
            }
            if ($id < 1) {
                throw new PDOException('No se obtuvo el ID del servicio creado.');
            }

            // Ticket automático: ULT-AAAA-NNNNN (año del servicio y número consecutivo).
            $this->conexion->prepare('UPDATE servicios SET ticket = :ticket WHERE id = :id')->execute([
                ':ticket' => self::generarTicket($parametros[':fecha_servicio'], $id),
                ':id' => $id,
            ]);
            $this->guardarParadas($id, $paradas);

            $this->conexion->commit();

            return $id;
        } catch (PDOException $e) {
            $this->deshacer();
            error_log('Error al guardar el servicio: ' . $e->getMessage());
            return false;
        }
    }

    public static function generarTicket($fecha, $id)
    {
        return sprintf('ULT-%s-%05d', substr((string) $fecha, 0, 4), (int) $id);
    }

    public function actualizar($id, $datos, array $paradas = [])
    {
        $parametros = $this->validarDatos($datos);
        $paradas = $this->validarParadas($paradas);
        $parametros[':id'] = (int) $id;

        try {
            $this->conexion->beginTransaction();

            $estadoActual = $this->estadoActualParaModificar($id);
            if ($estadoActual === null) {
                $this->deshacer();
                return false;
            }
            if ($estadoActual === 'Finalizado') {
                $this->deshacer();
                throw new InvalidArgumentException(self::MENSAJE_BLOQUEADO);
            }

            $sql = 'UPDATE servicios
                    SET cliente_id = :cliente_id, pasajero_id = :pasajero_id,
                        conductor_id = :conductor_id, vehiculo_id = :vehiculo_id,
                        destino_id = :destino_id, tipo_servicio = :tipo_servicio,
                        telefono_contacto = :telefono_contacto,
                        ciudad_origen = :ciudad_origen, direccion_origen = :direccion_origen,
                        ciudad_destino = :ciudad_destino, direccion_destino = :direccion_destino,
                        fecha_servicio = :fecha_servicio, hora_servicio = :hora_servicio,
                        hora_llegada = :hora_llegada,
                        flete = :flete, estado = :estado,
                        observaciones = :observaciones
                    WHERE id = :id';
            $this->conexion->prepare($sql)->execute($parametros);

            $this->conexion->prepare('DELETE FROM servicio_paradas WHERE servicio_id = :id')
                ->execute([':id' => (int) $id]);
            $this->guardarParadas($id, $paradas);

            $this->conexion->commit();

            return true;
        } catch (PDOException $e) {
            $this->deshacer();
            error_log('Error al actualizar el servicio: ' . $e->getMessage());
            return false;
        }
    }

    public function eliminar($id)
    {
        try {
            $this->conexion->beginTransaction();

            $estadoActual = $this->estadoActualParaModificar($id);
            if ($estadoActual === 'Finalizado') {
                $this->deshacer();
                throw new InvalidArgumentException('Este servicio está finalizado y no se puede eliminar.');
            }

            $consulta = $this->conexion->prepare(
                'DELETE FROM servicios WHERE id = :id'
            );
            $consulta->execute([':id' => (int) $id]);
            $eliminado = $consulta->rowCount() > 0;

            $this->conexion->commit();

            return $eliminado;
        } catch (PDOException $e) {
            $this->deshacer();
            error_log('Error al eliminar el servicio: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Registra una novedad del servicio con la fecha actual y quién la reporta.
     */
    public function agregarNovedad($servicioId, $reportadoPor, $descripcion, $registradoPor)
    {
        $reportadoPor = trim((string) $reportadoPor);
        $descripcion = trim((string) $descripcion);
        $registradoPor = mb_substr(trim((string) $registradoPor), 0, 254);
        if (!in_array($reportadoPor, self::REPORTANTES, true)) {
            throw new InvalidArgumentException('Indica quién reporta la novedad.');
        }
        if ($descripcion === '') {
            throw new InvalidArgumentException('Escribe la novedad.');
        }
        if (mb_strlen($descripcion) > 1000) {
            throw new InvalidArgumentException('La novedad admite máximo 1000 caracteres.');
        }

        try {
            $this->conexion->beginTransaction();

            $estadoActual = $this->estadoActualParaModificar($servicioId);
            if ($estadoActual === null) {
                $this->deshacer();
                return false;
            }
            if ($estadoActual === 'Finalizado') {
                $this->deshacer();
                throw new InvalidArgumentException(self::MENSAJE_BLOQUEADO);
            }

            // La fecha se guarda en UTC y se muestra en hora de Colombia.
            $ahora = gmdate('Y-m-d H:i:s') . ($this->esPostgres() ? '+00' : '');
            $this->conexion->prepare(
                'INSERT INTO servicio_novedades (servicio_id, reportado_por, descripcion, registrado_por, creado_en)
                 VALUES (:servicio_id, :reportado_por, :descripcion, :registrado_por, :creado_en)'
            )->execute([
                ':servicio_id' => (int) $servicioId,
                ':reportado_por' => $reportadoPor,
                ':descripcion' => $descripcion,
                ':registrado_por' => $registradoPor !== '' ? $registradoPor : null,
                ':creado_en' => $ahora,
            ]);

            $this->conexion->commit();

            return true;
        } catch (PDOException $e) {
            $this->deshacer();
            error_log('Error al registrar la novedad: ' . $e->getMessage());
            return false;
        }
    }

    public function obtenerParadas($servicioId)
    {
        try {
            $consulta = $this->conexion->prepare(
                'SELECT id, orden, ciudad, direccion FROM servicio_paradas
                 WHERE servicio_id = :id ORDER BY orden, id'
            );
            $consulta->execute([':id' => (int) $servicioId]);

            return $consulta->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('Error al obtener las paradas: ' . $e->getMessage());
            return [];
        }
    }

    public function obtenerNovedades($servicioId)
    {
        try {
            $consulta = $this->conexion->prepare(
                'SELECT id, reportado_por, descripcion, registrado_por, creado_en FROM servicio_novedades
                 WHERE servicio_id = :id ORDER BY creado_en DESC, id DESC'
            );
            $consulta->execute([':id' => (int) $servicioId]);

            return array_map(static function ($novedad) {
                try {
                    $fecha = new DateTime((string) $novedad['creado_en'], new DateTimeZone('UTC'));
                    $fecha->setTimezone(new DateTimeZone('America/Bogota'));
                    $novedad['fecha_legible'] = $fecha->format('d/m/Y h:i a');
                } catch (Exception $e) {
                    $novedad['fecha_legible'] = (string) $novedad['creado_en'];
                }

                return $novedad;
            }, $consulta->fetchAll(PDO::FETCH_ASSOC));
        } catch (PDOException $e) {
            error_log('Error al obtener las novedades: ' . $e->getMessage());
            return [];
        }
    }

    private function consultaBase()
    {
        return "SELECT
                    servicios.*,
                    clientes.nombre AS cliente,
                    pasajeros.nombre AS pasajero,
                    pasajeros.telefono AS telefono_pasajero,
                    conductores.nombre AS conductor,
                    conductores.telefono AS telefono_conductor,
                    vehiculos.tipo AS tipo_vehiculo,
                    vehiculos.capacidad AS capacidad_vehiculo,
                    vehiculos.placa AS placa,
                    CONCAT(destinos.ciudad_origen, ' - ', destinos.ciudad_destino) AS destino,
                    destinos.tarifa,
                    (SELECT COUNT(*) FROM servicio_paradas WHERE servicio_paradas.servicio_id = servicios.id) AS total_paradas
                FROM servicios
                LEFT JOIN clientes ON servicios.cliente_id = clientes.id
                LEFT JOIN pasajeros ON servicios.pasajero_id = pasajeros.id
                LEFT JOIN conductores ON servicios.conductor_id = conductores.id
                LEFT JOIN vehiculos ON servicios.vehiculo_id = vehiculos.id
                LEFT JOIN destinos ON servicios.destino_id = destinos.id";
    }

    /**
     * Agrega campos de presentación para la tabla del panel.
     */
    private function prepararParaVista(array $servicio)
    {
        $unir = static function ($ciudad, $direccion) {
            $partes = array_filter([trim((string) $ciudad), trim((string) $direccion)], 'strlen');
            return $partes ? implode(' — ', $partes) : '—';
        };

        $servicio['telefono'] = $servicio['telefono_contacto'] ?: ($servicio['telefono_pasajero'] ?? '');
        $servicio['origen'] = $unir($servicio['ciudad_origen'] ?? '', $servicio['direccion_origen'] ?? '');
        $servicio['destino_completo'] = $unir($servicio['ciudad_destino'] ?? '', $servicio['direccion_destino'] ?? '');
        $servicio['fecha_hora'] = trim(($servicio['fecha_servicio'] ?? '') . ' ' . substr((string) ($servicio['hora_servicio'] ?? ''), 0, 5));
        $servicio['direccion_origen_legible'] = trim((string) ($servicio['direccion_origen'] ?? '')) !== '' ? $servicio['direccion_origen'] : '—';
        $servicio['direccion_destino_legible'] = trim((string) ($servicio['direccion_destino'] ?? '')) !== '' ? $servicio['direccion_destino'] : '—';
        $servicio['tipo_capacidad'] = Vehiculo::etiquetaTipo($servicio['tipo_vehiculo'] ?? '', $servicio['capacidad_vehiculo'] ?? 0);
        $servicio['hora_salida'] = !empty($servicio['hora_servicio']) ? substr((string) $servicio['hora_servicio'], 0, 5) : '—';
        $servicio['hora_llegada_legible'] = !empty($servicio['hora_llegada']) ? substr((string) $servicio['hora_llegada'], 0, 5) : '—';
        $servicio['flete_legible'] = $servicio['flete'] !== null && $servicio['flete'] !== ''
            ? '$' . number_format((float) $servicio['flete'], 0, ',', '.')
            : '—';
        $observaciones = trim((string) ($servicio['observaciones'] ?? ''));
        $servicio['observaciones_corta'] = mb_strlen($observaciones) > 60
            ? mb_substr($observaciones, 0, 57) . '…'
            : ($observaciones !== '' ? $observaciones : '—');
        $servicio['conductor_legible'] = trim((string) ($servicio['conductor'] ?? '')) !== '' ? $servicio['conductor'] : 'Sin asignar';
        $servicio['placa_legible'] = trim((string) ($servicio['placa'] ?? '')) !== '' ? $servicio['placa'] : '—';
        $servicio['ticket_legible'] = trim((string) ($servicio['ticket'] ?? '')) !== '' ? $servicio['ticket'] : '—';
        $servicio['tipo_servicio'] = $servicio['tipo_servicio'] ?? 'Ida';
        $totalParadas = (int) ($servicio['total_paradas'] ?? 0);
        $servicio['paradas_legible'] = $totalParadas > 0 ? (string) $totalParadas : '—';
        // Un servicio finalizado queda bloqueado (solo Gerencia podrá cambiarlo en la fase 2).
        $servicio['bloqueado'] = ($servicio['estado'] ?? '') === 'Finalizado';

        return $servicio;
    }

    /**
     * Mensaje de confirmación para el conductor, con el formato de la empresa.
     */
    public static function mensajeConfirmacion(array $servicio, array $paradas = [])
    {
        $valor = static function ($texto) {
            $texto = trim((string) $texto);
            return $texto !== '' && $texto !== '—' ? $texto : '';
        };
        $fecha = DateTime::createFromFormat('!Y-m-d', (string) ($servicio['fecha_servicio'] ?? ''));
        $fechaHora = ($fecha ? $fecha->format('d/m/Y') : $valor($servicio['fecha_servicio'] ?? ''))
            . ' - ' . $valor($servicio['hora_salida'] ?? '');
        if ($valor($servicio['hora_llegada_legible'] ?? '') !== '') {
            $fechaHora .= ' (llegada ' . $servicio['hora_llegada_legible'] . ')';
        }

        $lineas = [
            'Servicio confirmado',
            '-Cliente: ' . $valor($servicio['cliente'] ?? ''),
            '-Nombre: ' . $valor($servicio['pasajero'] ?? ''),
            '-Telefono: ' . $valor($servicio['telefono'] ?? ''),
            '-Tipo de servicio: ' . $valor($servicio['tipo_servicio'] ?? ''),
            '-Ciudad de Origen: ' . $valor($servicio['ciudad_origen'] ?? ''),
            '-Direccion de Origen: ' . $valor($servicio['direccion_origen'] ?? ''),
        ];
        foreach (array_values($paradas) as $indice => $parada) {
            $lineas[] = '-Parada ' . ($indice + 1) . ': '
                . implode(' - ', array_filter([$valor($parada['ciudad'] ?? ''), $valor($parada['direccion'] ?? '')], 'strlen'));
        }
        $lineas = array_merge($lineas, [
            '-Ciudad de Destino: ' . $valor($servicio['ciudad_destino'] ?? ''),
            '-Direccion de Destino: ' . $valor($servicio['direccion_destino'] ?? ''),
            '-Fecha y Hora del Servicio: ' . $fechaHora,
            '-Ticket: ' . $valor($servicio['ticket'] ?? ''),
            '-Flete: ' . $valor($servicio['flete_legible'] ?? ''),
            '',
            '-Observaciones: ' . $valor($servicio['observaciones'] ?? ''),
            '',
            'Señor Conductor Recuerde.',
            '',
            '1) Comunicarse con el usuario para confirmar el servicio',
            '2) Presentarse de 10 o 15 minutos antes del servicio',
            '3) Reportar todas las novedades del servicio',
            '4) Diligenciar la planilla de servicio',
        ]);

        return implode("\n", $lineas);
    }

    /**
     * Número en formato internacional (solo dígitos). Los celulares colombianos
     * de 10 dígitos reciben el indicativo 57. Devuelve null si no es válido.
     */
    public static function telefonoInternacional($telefono)
    {
        $digitos = preg_replace('/\D+/', '', (string) $telefono);
        if (strlen($digitos) === 10 && $digitos[0] === '3') {
            return '57' . $digitos;
        }
        if (strlen($digitos) >= 10 && strlen($digitos) <= 15) {
            return $digitos;
        }

        return null;
    }

    public static function enlaceWhatsApp($telefono, $mensaje)
    {
        $numero = self::telefonoInternacional($telefono);

        return $numero !== null ? 'https://wa.me/' . $numero . '?text=' . rawurlencode($mensaje) : null;
    }

    public static function enlaceLlamada($telefono)
    {
        $numero = self::telefonoInternacional($telefono);

        return $numero !== null ? 'tel:+' . $numero : null;
    }

    public function obtenerTodos()
    {
        try {
            $consulta = $this->conexion->prepare($this->consultaBase() . ' ORDER BY servicios.id DESC');
            $consulta->execute();

            return array_map([$this, 'prepararParaVista'], $consulta->fetchAll(PDO::FETCH_ASSOC));
        } catch (PDOException $e) {
            error_log('Error al obtener los servicios: ' . $e->getMessage());
            return [];
        }
    }

    public function getById($id)
    {
        try {
            if ($id <= 0) {
                throw new Exception('El ID del servicio no es válido.');
            }

            $consulta = $this->conexion->prepare($this->consultaBase() . ' WHERE servicios.id = :id');
            $consulta->bindValue(':id', (int) $id, PDO::PARAM_INT);
            $consulta->execute();
            $servicio = $consulta->fetch(PDO::FETCH_ASSOC);

            if (!$servicio) {
                throw new Exception('Servicio no encontrado.');
            }

            return $this->prepararParaVista($servicio);
        } catch (Exception $e) {
            error_log('Error: ' . $e->getMessage());
            return null;
        }
    }
}
