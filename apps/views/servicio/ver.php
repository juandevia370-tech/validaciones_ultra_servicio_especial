<?php
// Detalle del servicio: datos, paradas, mensaje para el conductor (WhatsApp),
// botones para llamar y novedades. Variables: $servicio, $paradas, $novedades,
// $mensajeConductor, $enlaceWhatsApp, $llamarPasajero, $llamarConductor, $aviso.
$h = static function ($valor): string {
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
};
$bloqueado = !empty($servicio['bloqueado']);
$fecha = DateTime::createFromFormat('!Y-m-d', (string) ($servicio['fecha_servicio'] ?? ''));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Servicio <?= $h($servicio['ticket_legible']) ?> · ULTRA</title>
    <link rel="stylesheet" href="<?= $h(app_url('/css/app.css')) ?>">
</head>
<body>
<main class="crud-page servicio-detalle">
    <a href="<?= $h(app_url('/?tabla=servicios')) ?>">← Volver a servicios</a>

    <header class="detalle-encabezado">
        <div>
            <p class="detalle-ticket"><?= $h($servicio['ticket_legible']) ?></p>
            <h2>Servicio #<?= (int) $servicio['id'] ?> · <?= $h($servicio['tipo_servicio']) ?></h2>
        </div>
        <span class="estado-badge estado-<?= $h(strtolower((string) $servicio['estado'])) ?>"><?= $h($servicio['estado']) ?></span>
    </header>

    <?php if ($aviso['texto'] !== ''): ?>
        <p class="auth-message" role="status" data-type="<?= $aviso['error'] ? 'error' : 'success' ?>"><?= $h($aviso['texto']) ?></p>
    <?php endif; ?>

    <?php if ($bloqueado): ?>
        <div class="aviso-bloqueado">
            Servicio finalizado: queda bloqueado y no se puede editar ni eliminar.
            Cuando estén los permisos por área (fase 2), solo Gerencia podrá modificarlo.
        </div>
    <?php endif; ?>

    <section class="detalle-bloque">
        <h3>Datos del servicio</h3>
        <dl class="detalle-datos">
            <div><dt>Cliente</dt><dd><?= $h($servicio['cliente']) ?></dd></div>
            <div><dt>Pasajero</dt><dd><?= $h($servicio['pasajero']) ?></dd></div>
            <div><dt>Teléfono</dt><dd><?= $h($servicio['telefono']) ?></dd></div>
            <div><dt>Fecha</dt><dd><?= $h($fecha ? $fecha->format('d/m/Y') : $servicio['fecha_servicio']) ?></dd></div>
            <div><dt>Hora de salida</dt><dd><?= $h($servicio['hora_salida']) ?></dd></div>
            <div><dt>Hora de llegada</dt><dd><?= $h($servicio['hora_llegada_legible']) ?></dd></div>
            <div><dt>Origen</dt><dd><?= $h($servicio['origen']) ?></dd></div>
            <div><dt>Destino</dt><dd><?= $h($servicio['destino_completo']) ?></dd></div>
            <div><dt>Conductor</dt><dd><?= $h($servicio['conductor_legible']) ?></dd></div>
            <div><dt>Vehículo</dt><dd><?= $h($servicio['tipo_capacidad']) ?> · <?= $h($servicio['placa_legible']) ?></dd></div>
            <div><dt>Flete</dt><dd><?= $h($servicio['flete_legible']) ?></dd></div>
            <div><dt>Observaciones</dt><dd><?= $h(trim((string) $servicio['observaciones']) !== '' ? $servicio['observaciones'] : '—') ?></dd></div>
        </dl>

        <?php if ($paradas !== []): ?>
            <h4>Paradas adicionales</h4>
            <ol class="detalle-paradas">
                <?php foreach ($paradas as $parada): ?>
                    <li><?= $h(implode(' — ', array_filter([trim((string) $parada['ciudad']), trim((string) $parada['direccion'])], 'strlen'))) ?></li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>

        <div class="detalle-acciones">
            <?php if (!$bloqueado): ?>
                <a class="button button-primary" href="<?= $h(app_url('/servicio/editar?id=' . (int) $servicio['id'])) ?>">Editar servicio</a>
            <?php endif; ?>
            <?php if ($llamarPasajero !== null): ?>
                <a class="button" href="<?= $h($llamarPasajero) ?>">Llamar al pasajero</a>
            <?php endif; ?>
            <?php if ($llamarConductor !== null): ?>
                <a class="button" href="<?= $h($llamarConductor) ?>">Llamar al conductor</a>
            <?php endif; ?>
        </div>
    </section>

    <section class="detalle-bloque">
        <h3>Confirmación para el conductor</h3>
        <textarea id="mensaje_conductor" class="mensaje-conductor" rows="18" readonly><?= $h($mensajeConductor) ?></textarea>
        <div class="detalle-acciones">
            <?php if ($enlaceWhatsApp !== null): ?>
                <a class="button button-whatsapp" href="<?= $h($enlaceWhatsApp) ?>" target="_blank" rel="noopener noreferrer">Enviar por WhatsApp a <?= $h($servicio['conductor_legible']) ?></a>
            <?php else: ?>
                <span class="form-hint">Asigna un conductor con celular registrado para enviar el mensaje por WhatsApp.</span>
            <?php endif; ?>
            <button type="button" class="button" data-copiar="mensaje_conductor">Copiar mensaje</button>
        </div>
    </section>

    <section class="detalle-bloque" id="novedades">
        <h3>Novedades del servicio</h3>
        <?php if ($novedades === []): ?>
            <p class="form-hint">Todavía no hay novedades registradas.</p>
        <?php else: ?>
            <ul class="novedades-lista">
                <?php foreach ($novedades as $novedad): ?>
                    <li>
                        <div class="novedad-meta">
                            <strong><?= $h($novedad['reportado_por']) ?></strong>
                            <span><?= $h($novedad['fecha_legible']) ?></span>
                            <?php if (!empty($novedad['registrado_por'])): ?>
                                <span>· registró <?= $h($novedad['registrado_por']) ?></span>
                            <?php endif; ?>
                        </div>
                        <p><?= nl2br($h($novedad['descripcion'])) ?></p>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <?php if (!$bloqueado): ?>
            <form class="crud-form novedad-form" method="post" action="<?= $h(app_url('/servicio/novedad')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="servicio_id" value="<?= (int) $servicio['id'] ?>">
                <label for="reportado_por">¿Quién reporta?</label>
                <select id="reportado_por" name="reportado_por" required>
                    <?php foreach (Servicio::REPORTANTES as $reportante): ?>
                        <option value="<?= $h($reportante) ?>"><?= $h($reportante) ?></option>
                    <?php endforeach; ?>
                </select>
                <label for="descripcion">Novedad</label>
                <textarea id="descripcion" name="descripcion" rows="3" maxlength="1000" placeholder="Retraso, cambio de dirección, incidente, comentario del pasajero..." required></textarea>
                <button type="submit">Registrar novedad</button>
            </form>
        <?php endif; ?>
    </section>
</main>
<script src="<?= $h(app_url('/js/app.js')) ?>" defer></script>
</body>
</html>
