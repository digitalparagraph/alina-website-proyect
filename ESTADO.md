# Estado del proyecto

estatus: activo
actualizado: 2026-12-30
siguiente paso: Revisar las dos invitaciones del panel —el correo de Alina y el permiso de invitar— y seguir con la fase 3 de docs/puesta-en-marcha-crm.md. Para entregarle el proyecto a alguien más, mandarle docs/prompt-de-arranque.md y avisarle que la rama es etapa/05-aplicar-kit-web

El sitio está en producción en alinamartinez.mx y abierto a los buscadores. El CRM, el panel y la base están desplegados y funcionando. La entrada de los leads de Meta (ADR 016) está desplegada pero apagada: `config.php` todavía no tiene constantes `META_*`, así que `/meta-leads.php` responde 404 a propósito.

`docs/puesta-en-marcha-crm.md` es el punto de entrada de quien continúe la implementación: dice qué está en pie, qué falta, el mensaje para pegar en Code y las fases pendientes, de la 3 a la 8.

El panel admite hasta cinco cuentas (ADR 017). La cuenta de arranque está confirmada y con permiso de invitar; el token de `config.php` ya se cerró solo y esa pantalla devuelve 410. Hay dos invitaciones repartidas y sin usar, que caducan el 1 de enero.

Quien retome el proyecto entra por `ESTADO.md`, `docs/como-retomar-el-proyecto.md` y `docs/prompt-de-arranque.md`, y por `docs/puesta-en-marcha-crm.md` si le toca el CRM. Los cuatro describen el estado vigente.

## Espera tu respuesta
- **`main` se quedó 29 commits atrás** y es la rama que se abre por defecto al clonar. Quien descargue el repositorio sin saberlo verá una foto vieja: el sitio en `dev.paragraph.mx`, sin CRM y sin instructivos. Mientras no se baje el trabajo a `main` con un PR, hay que avisar a mano que la rama es `etapa/05-aplicar-kit-web`
- **Las aprobaciones de las etapas 2, 3, 5 y 6 no están registradas** en `docs/aprobaciones/`, aunque las cuatro se ejecutaron y están publicadas. El marco pide un visto bueno escrito por etapa; hoy solo están la 0, la 1 y la 4. Decidir si se registran con fecha de hoy o se dan por cerradas de otra forma
- **La invitación de Alina salió a `alina@paragraph.mx`.** El correo acordado es `alinamtzherrera@gmail.com`, y el correo va fijado en la invitación: si la usa, su cuenta queda con el buzón de la agencia y corregirlo después obliga a borrarla. Revocarla y crear otra toma un minuto
- **Ninguna de las dos invitaciones lleva el permiso de invitar.** Para Alina eso significa depender de la agencia cada vez que haga falta un acceso, que es lo contrario de lo acordado
- Las dos invitaciones caducan el 1 de enero a las 18:23. Después hay que crearlas de nuevo
- Quitar `PANEL_TOKEN_ALTA` de `config.php` cuando ya no falte nadie por entrar
- Confirmar en hPanel que las dos tareas programadas existen: `cron/meta.php` cada 5 minutos y `cron/retencion.php` a las 10:00. No se ven por SSH ni dejan log, así que es la única forma de saberlo
- Conectar la aplicación de Meta y el webhook: fases 4 a 7. Publicar el aviso de privacidad con `PUBLIC_META_LEADS=true` **antes** de suscribir el webhook, no después, para que ningún lead llegue sin estar declarado
- Borrar el contacto de prueba de octubre antes de entregarle el panel a Alina; hoy es la única fila de la base
- Decidir cuándo se enciende el envío de estados a Meta, después de la revisión legal

## Esperando a terceros
- Gabriela comparte las opciones finales de «¿Qué tema buscas resolver?» y el id del formulario
- Alina revisa el copy de las 18 páginas (etapa 6)
- Alina define la tarifa y la promoción; hoy se ven como «Pendiente» en /preguntas-frecuentes/ y /terminos-y-condiciones/
- Revisión legal del aviso de privacidad y términos: responsable, domicilio, correo para derechos ARCO, plazo de conservación y si hay que declarar a Paragraph como encargado del tratamiento, ahora que la agencia tiene cuenta en el panel
- Alina confirma los colores del logo (los hexadecimales actuales están inferidos)
