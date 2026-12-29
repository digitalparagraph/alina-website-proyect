<?php
/**
 * Cuentas del panel. ADR 017.
 *
 * Aquí se reparten las llaves y aquí se ve quién las tiene. Dos ideas:
 *
 *  1. **Quien invita no crea la cuenta.** Genera un enlace de un solo uso con
 *     el correo fijado; la contraseña y el segundo factor los pone su dueño en
 *     `alta.php`. Nadie conoce la clave de otro ni ve su secreto.
 *  2. **Las cuentas se apagan, no se borran.** Borrarlas dejaría huérfano el
 *     rastro de quién invitó a quién. Solo se borra lo que nunca llegó a
 *     confirmar el segundo factor, que no es una cuenta sino un alta a medias.
 *
 * Todo es formulario y botón: la política de seguridad del panel no admite
 * scripts, así que no hay nada que se dispare al cambiar un desplegable.
 */
declare(strict_types=1);
require_once __DIR__ . '/lib_panel.php';

$yo    = panel_exigir_sesion();
$pdo   = panel_db();
$puedo = !empty($yo['puede_invitar']);
$aviso = '';
$error = '';

/* ------------------------------------------------------------ escritura -- */

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!panel_csrf_valido($_POST['csrf'] ?? null)) {
        $error = 'La sesión caducó. Vuelve a cargar la página.';
    } elseif (!$puedo) {
        $error = 'Tu cuenta no puede invitar ni cambiar otras cuentas.';
    } else {
        $accion = (string) ($_POST['accion'] ?? '');
        $id     = (int) ($_POST['id'] ?? 0);

        if ($accion === 'invitar') {
            $correo = mb_strtolower(trim((string) ($_POST['correo'] ?? '')));

            $st = $pdo->prepare('SELECT COUNT(*) FROM panel_usuarios WHERE correo = ?');
            $st->execute([$correo]);
            $yaEsta = (int) $st->fetchColumn() > 0;

            $st = $pdo->prepare(
                'SELECT COUNT(*) FROM panel_invitaciones
                  WHERE correo = ? AND usada_en IS NULL AND caduca_en > NOW()'
            );
            $st->execute([$correo]);
            $yaInvitado = (int) $st->fetchColumn() > 0;

            if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
                $error = 'Ese correo no es válido.';
            } elseif ($yaEsta) {
                $error = 'Ya hay una cuenta con ese correo.';
            } elseif ($yaInvitado) {
                $error = 'Ese correo ya tiene una invitación sin usar. Revócala antes de crear otra.';
            } elseif (panel_usuarios_cuenta() >= PANEL_USUARIOS_MAX) {
                $error = 'El panel ya tiene el máximo de cuentas (' . PANEL_USUARIOS_MAX . ').';
            } else {
                $token = panel_invitacion_crear(
                    $correo,
                    ($_POST['puede_invitar'] ?? '') === '1',
                    (string) $yo['correo']
                );
                panel_registrar((string) $yo['correo'], 'invitacion');
                // El enlace se enseña una sola vez, después de redirigir: así
                // recargar la página no crea una invitación de más.
                panel_sesion_iniciar();
                $_SESSION['panel_invitacion'] = ['correo' => $correo, 'token' => $token];
                header('Location: usuarios.php');
                exit;
            }
        } elseif ($accion === 'apagar' || $accion === 'encender') {
            $encender = $accion === 'encender';
            $st = $pdo->prepare('SELECT * FROM panel_usuarios WHERE id = ?');
            $st->execute([$id]);
            $otro = $st->fetch();

            // Quedarse sin nadie que pueda invitar deja el panel sin forma de
            // volver a abrirse, porque el token de arranque ya no sirve.
            $ultimoQuePuede = (int) $pdo->query(
                'SELECT COUNT(*) FROM panel_usuarios WHERE activo = 1 AND puede_invitar = 1 AND totp_activo = 1'
            )->fetchColumn() <= 1;

            if ($otro === false) {
                $error = 'Esa cuenta no existe.';
            } elseif ($id === (int) $yo['id']) {
                $error = 'No puedes apagar tu propia cuenta. Que lo haga alguien más.';
            } elseif (!$encender && !empty($otro['puede_invitar']) && !empty($otro['activo']) && $ultimoQuePuede) {
                $error = 'Es la única cuenta que puede invitar. Dale ese permiso a otra antes de apagarla.';
            } else {
                $st = $pdo->prepare('UPDATE panel_usuarios SET activo = ? WHERE id = ?');
                $st->execute([$encender ? 1 : 0, $id]);
                $aviso = $encender ? 'Cuenta encendida.' : 'Cuenta apagada. Si tenía sesión abierta, ya está fuera.';
            }
        } elseif ($accion === 'borrar_pendiente') {
            // Solo altas a medias: una cuenta que confirmó su segundo factor
            // se apaga, no se borra.
            $st = $pdo->prepare('DELETE FROM panel_usuarios WHERE id = ? AND totp_activo = 0');
            $st->execute([$id]);
            if ($st->rowCount() === 1) {
                $st = $pdo->prepare('DELETE FROM panel_invitaciones WHERE usuario_id = ? AND usada_en IS NULL');
                $st->execute([$id]);
                $aviso = 'Alta sin terminar borrada.';
            } else {
                $error = 'Esa alta ya está confirmada: apágala en vez de borrarla.';
            }
        } elseif ($accion === 'revocar') {
            $st = $pdo->prepare('DELETE FROM panel_invitaciones WHERE id = ? AND usada_en IS NULL');
            $st->execute([$id]);
            $aviso = $st->rowCount() === 1 ? 'Invitación revocada.' : 'Esa invitación ya no estaba.';
        } else {
            $error = 'Acción no reconocida.';
        }
    }
}

/* --------------------------------------------------------------- lectura -- */

panel_sesion_iniciar();
$reciente = $_SESSION['panel_invitacion'] ?? null;
unset($_SESSION['panel_invitacion']);

$cuentas = $pdo->query(
    'SELECT id, correo, totp_activo, activo, puede_invitar, invitado_por, ultimo_acceso, creado_en
       FROM panel_usuarios ORDER BY id'
)->fetchAll();

$invitaciones = $pdo->query(
    'SELECT id, correo, puede_invitar, invitado_por, caduca_en
       FROM panel_invitaciones
      WHERE usada_en IS NULL AND caduca_en > NOW() AND usuario_id IS NULL
      ORDER BY creado_en DESC'
)->fetchAll();

$base = defined('ORIGENES_PERMITIDOS') && !empty(ORIGENES_PERMITIDOS)
    ? ORIGENES_PERMITIDOS[0]
    : '';

panel_cabecera('Cuentas');
?>
<div class="barra">
  <strong>Cuentas · Alina Martínez</strong>
  <span><a href="index.php">Contactos</a> · <?= e($yo['correo']) ?> · <a href="salir.php">Salir</a></span>
</div>

<div class="contenedor">
  <?php if ($aviso !== ''): ?><p class="aviso"><?= e($aviso) ?></p><?php endif; ?>
  <?php if ($error !== ''): ?><p class="error"><?= e($error) ?></p><?php endif; ?>

  <?php if ($reciente !== null): ?>
    <h1>Invitación lista</h1>
    <p class="aviso">
      <strong>Este enlace se muestra una sola vez.</strong> Cópialo ahora y
      mándaselo a <?= e($reciente['correo']) ?> por un medio que ya uses con esa
      persona. Caduca en <?= PANEL_INVITACION_HORAS ?> horas y sirve una vez.
      Si se pierde, revoca la invitación y crea otra.
    </p>
    <p><code><?= e($base) ?>/panel/alta.php?token=<?= e($reciente['token']) ?></code></p>
    <hr style="border:0;border-top:1px solid #E6E6E6;margin:28px 0">
  <?php endif; ?>

  <h1>Quién entra a este panel</h1>
  <p class="aviso">
    Todas las cuentas ven los mismos contactos. No hay permisos por contacto ni
    vistas parciales: dar una cuenta es dar acceso a todo lo que hay aquí.
    Máximo <?= PANEL_USUARIOS_MAX ?> cuentas.
  </p>

  <table>
    <thead>
      <tr><th>Correo</th><th>Estado</th><th>Invitada por</th><th>Último acceso</th><th></th></tr>
    </thead>
    <tbody>
    <?php foreach ($cuentas as $c): ?>
      <tr>
        <td data-campo="Correo">
          <?= e($c['correo']) ?>
          <?php if ((int) $c['id'] === (int) $yo['id']): ?><span class="tenue"> · tú</span><?php endif; ?>
          <?php if (!empty($c['puede_invitar'])): ?><br><span class="tenue">Puede invitar</span><?php endif; ?>
        </td>
        <td data-campo="Estado">
          <?php if (empty($c['totp_activo'])): ?>
            Sin terminar el alta
          <?php elseif (empty($c['activo'])): ?>
            Apagada
          <?php else: ?>
            Activa
          <?php endif; ?>
        </td>
        <td data-campo="Invitada por"><?= $c['invitado_por'] === null ? '<span class="tenue">Cuenta de arranque</span>' : e($c['invitado_por']) ?></td>
        <td data-campo="Último acceso"><?= $c['ultimo_acceso'] === null ? '<span class="tenue">Nunca</span>' : e($c['ultimo_acceso']) ?></td>
        <td data-campo="">
          <?php if ($puedo && (int) $c['id'] !== (int) $yo['id']): ?>
            <form method="post" action="usuarios.php">
              <input type="hidden" name="csrf" value="<?= e(panel_csrf()) ?>">
              <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
              <?php if (empty($c['totp_activo'])): ?>
                <input type="hidden" name="accion" value="borrar_pendiente">
                <button type="submit">Borrar el alta</button>
              <?php elseif (empty($c['activo'])): ?>
                <input type="hidden" name="accion" value="encender">
                <button type="submit">Encender</button>
              <?php else: ?>
                <input type="hidden" name="accion" value="apagar">
                <button type="submit">Apagar</button>
              <?php endif; ?>
            </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>

  <?php if ($invitaciones !== []): ?>
    <h2 style="margin-top:32px">Invitaciones sin usar</h2>
    <table>
      <thead><tr><th>Correo</th><th>Invitada por</th><th>Caduca</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($invitaciones as $i): ?>
        <tr>
          <td data-campo="Correo">
            <?= e($i['correo']) ?>
            <?php if (!empty($i['puede_invitar'])): ?><br><span class="tenue">Podrá invitar</span><?php endif; ?>
          </td>
          <td data-campo="Invitada por"><?= e($i['invitado_por']) ?></td>
          <td data-campo="Caduca"><?= e($i['caduca_en']) ?></td>
          <td data-campo="">
            <?php if ($puedo): ?>
              <form method="post" action="usuarios.php">
                <input type="hidden" name="csrf" value="<?= e(panel_csrf()) ?>">
                <input type="hidden" name="accion" value="revocar">
                <input type="hidden" name="id" value="<?= (int) $i['id'] ?>">
                <button type="submit">Revocar</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>

  <?php if ($puedo): ?>
    <h2 style="margin-top:32px">Invitar a alguien</h2>
    <form class="caja" method="post" action="usuarios.php" autocomplete="off">
      <input type="hidden" name="csrf" value="<?= e(panel_csrf()) ?>">
      <input type="hidden" name="accion" value="invitar">
      <div>
        <label for="correo">Correo de la persona</label>
        <input id="correo" name="correo" type="email" required>
      </div>
      <div>
        <label style="font-weight:400;display:flex;gap:8px;align-items:flex-start">
          <input type="checkbox" name="puede_invitar" value="1" style="width:auto;margin-top:4px">
          <span>Que además pueda invitar a otras personas</span>
        </label>
      </div>
      <button type="submit">Crear la invitación</button>
    </form>
  <?php else: ?>
    <p class="aviso" style="margin-top:32px">
      Tu cuenta no reparte accesos. Si hace falta uno nuevo, pídeselo a alguien
      que aparezca arriba como «Puede invitar».
    </p>
  <?php endif; ?>

  <p class="pie">
    Apagar una cuenta la saca en la siguiente página que cargue, no cuando
    caduque su sesión. El registro de entradas y salidas vive en
    <code>panel_accesos</code> y se conserva 12 meses.
  </p>
</div>
<?php panel_pie();
