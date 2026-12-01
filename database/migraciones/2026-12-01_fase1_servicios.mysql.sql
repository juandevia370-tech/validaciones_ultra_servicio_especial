-- Migración 2026-12-01 (MySQL / MariaDB de XAMPP) — Fase 1: operación de servicios
-- - Estados fijos: Pendiente, Asignado, Confirmado, Finalizado, Cancelado
-- - Tipo de servicio: Ida, Vuelta, Entrada al aeropuerto, Salida del aeropuerto, Disponibilidad
-- - Conductor y placa opcionales mientras el servicio está Pendiente o Cancelado
-- - Ticket automático (ULT-AAAA-NNNNN) para los servicios que no lo tienen
-- - Paradas adicionales y novedades del servicio (tablas nuevas)
-- - Tipos de vehículo: Automóvil, Camioneta, Campero, Minivan, Van, Microbús, Bus
-- No elimina tablas ni registros. Se puede ejecutar más de una vez.

SET NAMES utf8mb4;

-- 1. Estados del servicio
UPDATE servicios SET estado = 'Asignado'
WHERE LOWER(TRIM(estado)) IN ('programado', 'asignado');
UPDATE servicios SET estado = 'Finalizado'
WHERE LOWER(TRIM(estado)) IN ('finalizado', 'completado', 'terminado', 'realizado');
UPDATE servicios SET estado = 'Confirmado'
WHERE LOWER(TRIM(estado)) IN ('confirmado', 'en curso');
UPDATE servicios SET estado = 'Cancelado'
WHERE LOWER(TRIM(estado)) IN ('cancelado', 'anulado');
UPDATE servicios SET estado = 'Pendiente'
WHERE estado NOT IN ('Pendiente', 'Asignado', 'Confirmado', 'Finalizado', 'Cancelado');

ALTER TABLE servicios MODIFY estado VARCHAR(30) NOT NULL DEFAULT 'Pendiente';
ALTER TABLE servicios DROP CONSTRAINT IF EXISTS chk_servicios_estado;
ALTER TABLE servicios ADD CONSTRAINT chk_servicios_estado
    CHECK (estado IN ('Pendiente', 'Asignado', 'Confirmado', 'Finalizado', 'Cancelado'));

-- 2. Tipo de servicio
ALTER TABLE servicios
    ADD COLUMN IF NOT EXISTS tipo_servicio VARCHAR(30) NOT NULL DEFAULT 'Ida' AFTER destino_id;
ALTER TABLE servicios DROP CONSTRAINT IF EXISTS chk_servicios_tipo;
ALTER TABLE servicios ADD CONSTRAINT chk_servicios_tipo
    CHECK (tipo_servicio IN ('Ida', 'Vuelta', 'Entrada al aeropuerto', 'Salida del aeropuerto', 'Disponibilidad'));

-- 3. Conductor y placa se pueden dejar sin asignar (servicio Pendiente)
ALTER TABLE servicios MODIFY conductor_id INT(11) NULL, MODIFY vehiculo_id INT(11) NULL;

-- 4. Ticket automático para los servicios que no lo tienen
UPDATE servicios
SET ticket = CONCAT('ULT-', YEAR(fecha_servicio), '-', LPAD(id, 5, '0'))
WHERE ticket IS NULL OR TRIM(ticket) = '';

-- 5. Paradas adicionales
CREATE TABLE IF NOT EXISTS servicio_paradas (
    id          INT(11) NOT NULL AUTO_INCREMENT,
    servicio_id INT(11) NOT NULL,
    orden       SMALLINT NOT NULL DEFAULT 1,
    ciudad      VARCHAR(100) NULL,
    direccion   VARCHAR(150) NOT NULL,
    PRIMARY KEY (id),
    KEY idx_paradas_servicio (servicio_id),
    CONSTRAINT fk_parada_servicio FOREIGN KEY (servicio_id)
        REFERENCES servicios (id) ON UPDATE RESTRICT ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- 6. Novedades del servicio (con fecha y quién la reporta)
CREATE TABLE IF NOT EXISTS servicio_novedades (
    id             INT(11) NOT NULL AUTO_INCREMENT,
    servicio_id    INT(11) NOT NULL,
    reportado_por  VARCHAR(100) NOT NULL,
    descripcion    TEXT NOT NULL,
    registrado_por VARCHAR(254) NULL,
    creado_en      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_novedades_servicio (servicio_id),
    CONSTRAINT fk_novedad_servicio FOREIGN KEY (servicio_id)
        REFERENCES servicios (id) ON UPDATE RESTRICT ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- 7. Tipos de vehículo de la empresa
ALTER TABLE vehiculos DROP CONSTRAINT IF EXISTS chk_vehiculos_tipo;
UPDATE vehiculos SET tipo = 'Microbús' WHERE tipo = 'Buseta';
UPDATE vehiculos SET tipo = 'Minivan' WHERE tipo = 'Van' AND capacidad <= 8;
ALTER TABLE vehiculos ADD CONSTRAINT chk_vehiculos_tipo
    CHECK (tipo IN ('Automóvil', 'Camioneta', 'Campero', 'Minivan', 'Van', 'Microbús', 'Bus'));
