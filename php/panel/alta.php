<?php
/**
 * Alta de una cuenta del panel. ADR 011 y 017.
 *
 * Atiende dos orígenes con el mismo flujo de dos pasos:
 *
 *  - **Arranque.** El token de `config.php`, que solo sirve mientras no exista
 *    ninguna cuenta confirmada. Es la primera llave y nace fuera del panel
 *    porque todavía no hay nadie dentro que pueda abrir la puerta.
 *  - **Invitación.** Un token de un solo uso que crea alguien ya autenticado,
 *    con el correo fijado. Quien invita abre la puerta y nada más: la
 *    contraseña y el segundo factor los pone su dueño, aquí.
 *
 * El alta se cierra al confirmar el segundo factor, no al crear el usuario; si
 * se cerrara antes, el propio segundo paso se quedaría fuera y la cuenta
 * inservible. Mientras no se confirme, el enlace retoma donde se quedó.
 *
 * El secreto solo se ve mientras el segundo factor no esté confirmado. Una vez
 * activo no hay forma de volver a verlo: se borra la cuenta y se repite el alta.
 */
declare(strict_types=1);
require_once __DIR__ . '/lib_panel.php';

$pdo   = panel_db();
$token = (string) ($_GET['token'] ?? $_POST['token'] ?? '');

/* --------------------------------------------------- quién está dando de alta */

$inv        = panel_invitacion_por_token($token);
$pendiente  = null;
$correoFijo = null;

if ($inv !== null) {
    $modo       = 'invitacion';
    $correoFijo = (string) $inv['correo'];
    if ($inv['usuario_id'] !== null) {
        // El paso 1 ya corrió con esta invitación: se retoma esa misma fila.
        $st = $pdo->prepare('SELECT * FROM panel_usuarios WHERE id = ? AND totp_activo = 0');
        $st->execute([(int) $inv['usuario_id']]);
        $fila = $st->fetch();
        $pendiente = $fila === false ? null : $fila;
    }
} elseif (defined('PANEL_TOKEN_ALTA') && PANEL_TOKEN_ALTA !== '' && hash_equals(PANEL_TOKEN_ALTA, $token)) {
    $modo = 'arranque';
    // En cuanto hay una cuenta confirmada, esta llave deja de abrir: a partir
    // de ahí las cuentas nuevas salen de una invitación, no de config.php.
    if (panel_usuarios_confirmados() > 0) {
        http_response_code(410);
        panel_cabecera('Alta cerrada');
        echo '<div class="contenedor"><h1>El alta de arranque ya se usó</h1>'
           . '<p class="aviso">Este token solo sirve mientras el panel no tiene ninguna cuenta. '
           . 'Las cuentas nuevas se crean desde <code>/panel/usuarios.php</code>, '
           . 'con la sesión de alguien que ya pueda invitar.</p>'
           . '<p><a href="entrar.php">Ir a entrar</a></p></div>';
        panel_pie();
        exit;
    }
    $fila = $pdo->query(
        'SELECT * FROM panel_usuarios WHERE totp_activo = 0 ORDER BY id LIMIT 1'
    )->fetch();
    $pendiente = $fila === false ? null : $fila;
} else {
    // Un token inválido, caducado o ya gastado se responden igual: nada que
    // permita distinguir cuál de los tres fue.
    http_response_code(403);
    exit('Token inválido o caducado.');
}

$error  = '';
$esPost = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
$paso   = (string) ($_POST['paso'] ?? '');

/* Si ya hay cuenta sin confirmar, el flujo sigue en el segundo paso. */
$listo = $pendiente === null
    ? null
    : ['correo' => (string) $pendiente['correo'], 'secreto' => (string) $pendiente['totp_secreto']];

if ($esPost && !panel_csrf_valido($_POST['csrf'] ?? null)) {
    $error = 'La sesión caducó. Vuelve a intentar.';
} elseif ($esPost && $paso === 'confirmar' && $pendiente !== null) {
    /* ------------------------------------- paso 2: confirmar el segundo factor */
    $aceptado = panel_totp_verificar(
        (string) $pendiente['totp_secreto'],
        (string) ($_POST['codigo'] ?? ''),
        null
    );
    if ($aceptado === null) {
        $error = 'Ese código no coincide. Revisa la hora del teléfono y vuelve a intentar.';
    } else {
        $st = $pdo->prepare('UPDATE panel_usuarios SET totp_activo = 1, totp_ultimo_paso = ? WHERE id = ?');
        $st->execute([$aceptado, (int) $pendiente['id']]);
        if ($modo === 'invitacion') {
            // La invitación se gasta aquí, no al crear la fila: si se gastara
            // antes, un alta interrumpida dejaría al invitado sin poder volver.
            $st = $pdo->prepare('UPDATE panel_invitaciones SET usada_en = NOW() WHERE id = ?');
            $st->execute([(int) $inv['id']]);
        }
        panel_registrar((string) $pendiente['correo'], 'alta');
        header('Location: entrar.php');
        exit;
    }
} elseif ($esPost && $paso === '' && $pendiente === null) {
    /* ------------------------------------------------- paso 1: crear la cuenta */
    $correo = $correoFijo !== null
        ? $correoFijo
        : mb_strtolower(trim((string) ($_POST['correo'] ?? '')));
    $clave  = (string) ($_POST['clave'] ?? '');
    $clave2 = (string) ($_POST['clave2'] ?? '');

    $st = $pdo->prepare('SELECT COUNT(*) FROM panel_usuarios WHERE correo = ?');
    $st->execute([$correo]);
    $repetido = (int) $st->fetchColumn() > 0;

    if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        $error = 'Ese correo no es válido.';
    } elseif ($repetido) {
        $error = 'Ya hay una cuenta con ese correo.';
    } elseif (panel_usuarios_cuenta($inv === null ? null : (int) $inv['id']) >= PANEL_USUARIOS_MAX) {
        $error = 'El panel ya tiene el máximo de cuentas (' . PANEL_USUARIOS_MAX . ').';
    } elseif (mb_strlen($clave) < 12) {
        $error = 'La contraseña necesita al menos 12 caracteres.';
    } elseif ($clave !== $clave2) {
        $error = 'Las dos contraseñas no coinciden.';
    } else {
        $secreto = panel_totp_secreto();
        // La cuenta de arranque es la fundadora y se queda con el permiso de
        // invitar; las invitadas lo reciben solo si quien invitó lo marcó.
        $puedeInvitar = $modo === 'arranque' ? 1 : (int) $inv['puede_invitar'];
        $invitadoPor  = $modo === 'arranque' ? null : (string) $inv['invitado_por'];

        $st = $pdo->prepare(
            'INSERT INTO panel_usuarios
                (correo, clave_hash, totp_secreto, totp_activo, activo, puede_invitar, invitado_por, creado_en)
             VALUES (?, ?, ?, 0, 1, ?, ?, NOW())'
        );
        $st->execute([$correo, password_hash($clave, PASSWORD_DEFAULT), $secreto, $puedeInvitar, $invitadoPor]);

        if ($modo === 'invitacion') {
            $st = $pdo->prepare('UPDATE panel_invitaciones SET usuario_id = ? WHERE id = ?');
            $st->execute([(int) $pdo->lastInsertId(), (int) $inv['id']]);
        }
        $listo = ['correo' => $correo, 'secreto' => $secreto];
    }
}

panel_cabecera('Alta del panel');
?>
<div class="contenedor">
<?php if ($listo === null): ?>
  <h1>Alta del panel</h1>
  <p class="aviso">
    Este enlace se usa una sola vez. Al confirmar el segundo factor deja de funcionar.
    <?php if ($modo === 'invitacion'): ?>
      La contraseña y el segundo factor los pones tú: quien te invitó no los ve.
    <?php endif; ?>
  </p>
  <?php if ($error !== ''): ?><p class="error"><?= e($error) ?></p><?php endif; ?>

  <form class="caja" method="post" action="alta.php" autocomplete="off">
    <input type="hidden" name="csrf" value="<?= e(panel_csrf()) ?>">
    <input type="hidden" name="token" value="<?= e($token) ?>">
    <div>
      <label for="correo">Correo</label>
      <?php if ($correoFijo !== null): ?>
        <input id="correo" type="email" value="<?= e($correoFijo) ?>" readonly>
        <p class="tenue" style="font-size:13px;margin:6px 0 0">
          Viene fijado en la invitación. Si no es el correo que esperabas, no sigas.
        </p>
      <?php else: ?>
        <input id="correo" name="correo" type="email" required>
      <?php endif; ?>
    </div>
    <div>
      <label for="clave">Contraseña, mínimo 12 caracteres</label>
      <input id="clave" name="clave" type="password" minlength="12" required autocomplete="new-password">
    </div>
    <div>
      <label for="clave2">Repítela</label>
      <input id="clave2" name="clave2" type="password" minlength="12" required autocomplete="new-password">
    </div>
    <button type="submit">Crear el acceso</button>
  </form>
<?php else: ?>
  <h1>Falta confirmar el segundo factor</h1>
  <p class="aviso">
    Da de alta este secreto en tu aplicación de autenticación y escribe el
    código que te muestre. Mientras no lo confirmes, la cuenta no entra: la
    contraseña sola no abre este panel.
  </p>
  <?php if ($error !== ''): ?><p class="error"><?= e($error) ?></p><?php endif; ?>

  <p>Secreto: <code><?= e($listo['secreto']) ?></code></p>
  <p style="font-size:14px;color:#6E6E71">
    O usa este enlace desde el teléfono:<br>
    <code>otpauth://totp/<?= rawurlencode('Alina Martinez Panel') ?>:<?= rawurlencode($listo['correo']) ?>?secret=<?= e($listo['secreto']) ?>&amp;issuer=<?= rawurlencode('Alina Martinez') ?></code>
  </p>

  <form class="caja" method="post" action="alta.php" autocomplete="off">
    <input type="hidden" name="csrf" value="<?= e(panel_csrf()) ?>">
    <input type="hidden" name="token" value="<?= e($token) ?>">
    <input type="hidden" name="paso" value="confirmar">
    <div>
      <label for="codigo">Código de seis dígitos</label>
      <input id="codigo" name="codigo" type="text" inputmode="numeric" pattern="[0-9]{6}"
             maxlength="6" required autocomplete="one-time-code">
    </div>
    <button type="submit">Confirmar y terminar</button>
  </form>
<?php endif; ?>
</div>
<?php panel_pie();
