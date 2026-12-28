# Estado del proyecto

estatus: activo
actualizado: 2026-12-28
siguiente paso: Subir a GitHub los cambios del CRM y dar de alta el acceso de Alina al panel

El sitio está en producción en alinamartinez.mx y abierto a los buscadores. El código del CRM con los leads de Meta (ADR 016) también está desplegado, con la entrada inactiva: `config.php` todavía no tiene constantes `META_*`, así que el webhook responde 404.

## Espera tu respuesta
- Subir a GitHub los cambios del CRM (leads de Meta, ADR 016): están en producción y no existen en git, así que un despliegue hecho desde otra copia los borraría del servidor
- Alta del acceso al panel para Alina en /panel/alta.php; no hay ningún acceso activo
- Conectar la aplicación de Meta y el webhook: docs/puesta-en-marcha-crm.md. Publicar el aviso de privacidad con `PUBLIC_META_LEADS=true` **antes** de suscribir el webhook, no después, para que ningún lead llegue sin estar declarado
- Borrar el contacto de prueba de octubre antes de entregarle el panel a Alina; hoy es la única fila de la base
- Decidir cuándo se enciende el envío de estados a Meta, después de la revisión legal

## Esperando a terceros
- Gabriela comparte las opciones finales de «¿Qué tema buscas resolver?» y el id del formulario
- Alina revisa el copy de las 18 páginas (etapa 6)
- Alina define la tarifa y la promoción; hoy se ven como «Pendiente» en /preguntas-frecuentes/ y /terminos-y-condiciones/
- Revisión legal del aviso de privacidad y términos: responsable, domicilio, correo para derechos ARCO y plazo de conservación
- Alina confirma los colores del logo (los hexadecimales actuales están inferidos)
