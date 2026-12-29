-- Varias cuentas en el panel. ADR 017.
--
-- Amplía el panel de una cuenta a varias sin aflojar la puerta: la primera
-- sigue naciendo del token de `config.php` y las siguientes de una invitación
-- que crea alguien ya autenticado. El `id` sigue siendo TINYINT; el freno del
-- ADR 011 nunca fue el tipo de la columna sino que ampliar se pensara.
--
-- Cuatro sentencias, en este orden, separadas por punto y coma. La primera no
-- se puede repetir y por eso `scripts/desplegar.mjs` mira antes si las
-- columnas ya están; las otras tres se pueden correr las veces que haga falta.

-- 1. Las tres columnas nuevas de `panel_usuarios`.
--    `activo`: una cuenta que ya no debe entrar se apaga, no se borra. Borrarla
--    dejaría huérfano el rastro de a quién invitó.
--    `puede_invitar`: el permiso de repartir llaves se queda con la dueña de
--    los datos. La cuenta de arranque lo recibe; las invitadas solo si se marca.
--    `invitado_por`: en texto y sin clave foránea a propósito, para que el
--    rastro sobreviva a que esa cuenta desaparezca.
ALTER TABLE panel_usuarios
  ADD COLUMN activo        TINYINT(1)   NOT NULL DEFAULT 1 AFTER totp_activo,
  ADD COLUMN puede_invitar TINYINT(1)   NOT NULL DEFAULT 0 AFTER activo,
  ADD COLUMN invitado_por  VARCHAR(160) NULL              AFTER puede_invitar;

-- 2. Invitaciones. Se guarda el hash del token, nunca el token: quien lea esta
--    tabla no debe poder usar una invitación pendiente, igual que no puede
--    usar una contraseña por leer `clave_hash`.
CREATE TABLE IF NOT EXISTS panel_invitaciones (
  id            SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  token_hash    CHAR(64)     NOT NULL,
  correo        VARCHAR(160) NOT NULL,
  puede_invitar TINYINT(1)   NOT NULL DEFAULT 0,
  invitado_por  VARCHAR(160) NOT NULL,
  usuario_id    TINYINT UNSIGNED NULL,
  creado_en     DATETIME     NOT NULL,
  caduca_en     DATETIME     NOT NULL,
  usada_en      DATETIME     NULL,
  UNIQUE KEY uniq_token (token_hash),
  INDEX idx_correo (correo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Dos resultados nuevos en el registro de accesos: la invitación que se
--    crea y el intento de entrar con una cuenta apagada.
ALTER TABLE panel_accesos
  MODIFY resultado ENUM('ok','clave_mal','totp_mal','bloqueado','alta','invitacion','inactivo') NOT NULL;

-- 4. Si ya había una cuenta antes de esta migración, es la fundadora y se
--    queda con el permiso de invitar. La condición de que nadie lo tenga ya
--    hace que repetir esto no le devuelva el permiso a quien se lo quitaron.
UPDATE panel_usuarios SET puede_invitar = 1
 WHERE id = (SELECT * FROM (SELECT MIN(id) FROM panel_usuarios) AS primera)
   AND (SELECT * FROM (SELECT COUNT(*) FROM panel_usuarios WHERE puede_invitar = 1) AS cuantas) = 0;
