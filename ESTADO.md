# Estado del proyecto

estatus: activo
actualizado: 2026-12-28
siguiente paso: Que Alina complete el alta del panel con alinamtzherrera@gmail.com y confirme su segundo factor

El sitio está en producción en alinamartinez.mx y abierto a los buscadores. El código del CRM con los leads de Meta (ADR 016) está desplegado y ya versionado en la rama `etapa/05-aplicar-kit-web`, con la entrada inactiva: `config.php` todavía no tiene constantes `META_*`, así que el webhook responde 404.

El panel no tiene ninguna cuenta: `panel_usuarios` está vacía y `/panel/alta.php?token=…` vuelve a pedir correo y contraseña. El token de alta sigue en `config.php` y deja de servir en cuanto el segundo factor quede activo.

## Espera tu respuesta
- Que Alina complete el alta en /panel/alta.php con `alinamtzherrera@gmail.com`; el secreto del segundo factor solo se puede ver mientras no esté confirmado
- Si Damian también necesita entrar al panel: hoy no cabe, porque el panel admite una sola cuenta por diseño (ADR 011). El camino limpio es que la primera cuenta se cree por `alta.php` y las siguientes desde dentro del panel por alguien ya autenticado, sin dejar un alta pública abierta. Reabre el ADR 011
- Conectar la aplicación de Meta y el webhook: docs/puesta-en-marcha-crm.md. Publicar el aviso de privacidad con `PUBLIC_META_LEADS=true` **antes** de suscribir el webhook, no después, para que ningún lead llegue sin estar declarado
- Borrar el contacto de prueba de octubre antes de entregarle el panel a Alina; hoy es la única fila de la base
- Decidir cuándo se enciende el envío de estados a Meta, después de la revisión legal

## Esperando a terceros
- Gabriela comparte las opciones finales de «¿Qué tema buscas resolver?» y el id del formulario
- Alina revisa el copy de las 18 páginas (etapa 6)
- Alina define la tarifa y la promoción; hoy se ven como «Pendiente» en /preguntas-frecuentes/ y /terminos-y-condiciones/
- Revisión legal del aviso de privacidad y términos: responsable, domicilio, correo para derechos ARCO y plazo de conservación
- Alina confirma los colores del logo (los hexadecimales actuales están inferidos)
