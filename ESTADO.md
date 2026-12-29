# Estado del proyecto

estatus: activo
actualizado: 2026-12-28
siguiente paso: Damian toma la cuenta de arranque en /panel/alta.php con el token de config.php y desde /panel/usuarios.php invita a Alina marcando que ella también pueda invitar

El sitio está en producción en alinamartinez.mx y abierto a los buscadores. El código del CRM con los leads de Meta (ADR 016) está desplegado y versionado, con la entrada inactiva: `config.php` todavía no tiene constantes `META_*`, así que el webhook responde 404.

El panel admite hasta cinco cuentas (ADR 017), desplegado y con la migración aplicada. La primera nace del token de `config.php` y las siguientes de una invitación que reparte alguien ya dentro desde `/panel/usuarios.php`. `panel_usuarios` está vacía: hoy no entra nadie y el token de arranque sigue abierto.

La cuenta de arranque la toma la agencia, no la clienta. Así se comprueba el tramo que no se puede probar sin credenciales —crear la cuenta, confirmar el segundo factor e invitar desde dentro— antes de que Alina lo toque, y ella recibe un panel que ya se sabe que funciona. Su invitación lleva marcado el permiso de invitar, para que no dependa de la agencia para repartir accesos.

## Espera tu respuesta
- Que Damian complete el alta de arranque. El secreto del segundo factor solo se puede ver mientras no esté confirmado, así que hay que guardarlo en el gestor de contraseñas antes de escribir el código
- Invitar después a Alina con `alinamtzherrera@gmail.com` desde `/panel/usuarios.php`, con la casilla «Que además pueda invitar a otras personas». El enlace caduca en 72 horas, se muestra una sola vez y hay que mandárselo por un medio que ya usen entre ustedes
- Quitar `PANEL_TOKEN_ALTA` de `config.php` cuando las dos cuentas estén confirmadas: ya no sirve para nada y es una llave menos que cuidar
- Conectar la aplicación de Meta y el webhook: docs/puesta-en-marcha-crm.md. Publicar el aviso de privacidad con `PUBLIC_META_LEADS=true` **antes** de suscribir el webhook, no después, para que ningún lead llegue sin estar declarado
- Borrar el contacto de prueba de octubre antes de entregarle el panel a Alina; hoy es la única fila de la base
- Decidir cuándo se enciende el envío de estados a Meta, después de la revisión legal

## Esperando a terceros
- Gabriela comparte las opciones finales de «¿Qué tema buscas resolver?» y el id del formulario
- Alina revisa el copy de las 18 páginas (etapa 6)
- Alina define la tarifa y la promoción; hoy se ven como «Pendiente» en /preguntas-frecuentes/ y /terminos-y-condiciones/
- Revisión legal del aviso de privacidad y términos: responsable, domicilio, correo para derechos ARCO, plazo de conservación y si hay que declarar a Paragraph como encargado del tratamiento, ahora que la agencia puede tener cuenta en el panel
- Alina confirma los colores del logo (los hexadecimales actuales están inferidos)
