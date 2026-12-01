<link rel="stylesheet" href="<?= htmlspecialchars(app_url('/css/app.css'), ENT_QUOTES, 'UTF-8') ?>">
<main class="crud-page">
<h2>Editar servicio #<?= (int) $servicio['id'] ?></h2>

<?php if (!empty($aviso['texto'])): ?>
    <p class="auth-message" role="status" data-type="<?= $aviso['error'] ? 'error' : 'success' ?>"><?= htmlspecialchars($aviso['texto'], ENT_QUOTES, 'UTF-8') ?></p>
<?php endif; ?>

<form class="crud-form" method="post" action="<?= htmlspecialchars(app_url('/servicio/actualizar'), ENT_QUOTES, 'UTF-8') ?>" data-servicio>
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int) $servicio['id'] ?>">

    <?php require __DIR__ . '/_campos.php'; ?>

    <button type="submit">Guardar cambios</button>
    <a href="<?= htmlspecialchars(app_url('/servicio/ver?id=' . (int) $servicio['id']), ENT_QUOTES, 'UTF-8') ?>">Cancelar</a>
</form>
</main>
<script src="<?= htmlspecialchars(app_url('/js/app.js'), ENT_QUOTES, 'UTF-8') ?>" defer></script>
