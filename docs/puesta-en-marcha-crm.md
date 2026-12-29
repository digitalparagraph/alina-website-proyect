# Puesta en marcha del CRM de Alina

Para quien continúa la implementación. El sitio, el CRM, el panel y la base están en producción y funcionando. **Lo que falta es conectar los leads de Meta y terminar de repartir los accesos del panel.**

- **Repositorio:** `digitalparagraph/alina-website-proyect`, rama `etapa/05-aplicar-kit-web`
- **Sitio y panel:** `https://alinamartinez.mx` y `https://alinamartinez.mx/panel/`
- **Por qué está hecho así:** ADR [016](decisiones/016-leads-de-meta-en-el-crm.md) y [017](decisiones/017-varias-cuentas-en-el-panel.md)
- **Pasos de Meta en detalle:** [`conexion-meta-leads.md`](conexion-meta-leads.md)

## Lo que ya está en pie

No hay que rehacerlo. Si algo de esto no responde, es una falla, no una tarea pendiente.

| Qué | Dónde se comprueba |
|---|---|
| Sitio en producción, abierto a buscadores | `https://alinamartinez.mx` responde 200 |
| Formulario de `/agendar/` guardando y avisando | Un envío de prueba llega al buzón de Alina |
| Base del CRM con su migración aplicada | `node scripts/desplegar.mjs` termina en `LISTO` |
| Panel con segundo factor y varias cuentas | `https://alinamartinez.mx/panel/entrar.php` responde 200 |
| Código al día en GitHub | `git status` limpio y la rama igual a `origin` |
| Buzón remitente `sitio@alinamartinez.mx` | hPanel → Correos |

La entrada de Meta está **desplegada pero apagada**: `config.php` todavía no tiene las constantes `META_*`, así que `/meta-leads.php` responde 404 a propósito. Eso es lo que destraba la fase 5.

## Lo que falta

| # | Qué | Quién |
|---|---|---|
| 3 | Confirmar las dos tareas programadas en hPanel | Implementación |
| 4 | Aplicación de Meta, usuario del sistema y token | Implementación, en Meta |
| 5 | Llenar las constantes `META_*` en `config.php` | Code prepara, una persona pega |
| 6 | Formulario, webhook y aviso de privacidad | Gabriela, implementación y Damian |
| 7 | Prueba completa de punta a punta | Implementación y Alina |
| 8 | Devolver los estados a Meta | Solo con autorización de Damian |

Fuera de esta lista quedan dos cosas que no son del CRM y tienen su propio camino: la revisión del copy por Alina (etapa 6) y los tres huecos legales del sitio —tarifa, política de cancelación y datos del responsable en el aviso de privacidad—. Están en [`decisiones-abiertas.md`](decisiones-abiertas.md).

## Antes de abrir Code

1. **Accesos a la mano:** cuenta de GitHub `digitalparagraph`, clave SSH `paragraph_hostinger` en `~/.ssh`, hPanel de Hostinger, y administrador del portafolio comercial y de la página de Alina en Meta.
2. **El `.env` de producción no está en el repositorio.** Se pide a Damian por un canal seguro.
3. **Tu cuenta del panel.** Se reparte por invitación desde `/panel/usuarios.php`; el enlace caduca en 72 horas y sirve una sola vez. Si el tuyo venció, pídele otro a quien aparezca como «Puede invitar». El token de arranque de `config.php` ya no sirve: se cerró al confirmarse la primera cuenta y esa pantalla devuelve 410.
4. **Una app de códigos** (Google Authenticator, 1Password, Authy) para el segundo factor, y el gestor de contraseñas abierto: el secreto del 2FA solo se ve mientras no esté confirmado.

## Mensaje para pegar en Code

Abre Claude Code en la carpeta del proyecto y pega esto:

```
Vas a terminar la puesta en marcha del CRM de Alina.

Lee primero, en este orden: CLAUDE.md, docs/puesta-en-marcha-crm.md,
docs/decisiones/016-leads-de-meta-en-el-crm.md,
docs/decisiones/017-varias-cuentas-en-el-panel.md y
docs/conexion-meta-leads.md.

El sitio, el CRM y el panel ya están en producción. Sigue las fases
pendientes de docs/puesta-en-marcha-crm.md, de la 3 a la 7. Al terminar
cada una, enseñame la comprobación que pide y espera mi visto bueno antes
de pasar a la siguiente.

Reglas:
- No me pidas claves, tokens ni contraseñas por este chat. No los imprimas,
  no los escribas en archivos del repositorio y no muestres el contenido de
  config.php. Cuando haga falta uno, dime dónde lo pego yo.
- Usa scripts/desplegar.mjs para subir. No uses `npm run subir -- --reemplazar`.
- No pongas META_ENVIAR_ESTADOS en true ni PUBLIC_META_ESTADOS en true. Eso
  es la fase 8 y la autoriza Damian.
- No borres contactos, ni siquiera los de prueba, sin enseñarme cuáles son.
- No crees, apagues ni borres cuentas del panel por SQL. Las cuentas se
  reparten por invitación desde /panel/usuarios.php, y la contraseña y el
  segundo factor los pone su dueño.
- Si una comprobación falla, detente y dime qué viste. No sigas con la
  siguiente fase.

Empieza por decirme en qué fase estamos, revisando el estado real de git,
del sitio y del servidor.
```

## Las fases pendientes

### 3. Tareas programadas — una persona, en hPanel

**Las tareas de Hostinger no se ven por SSH ni dejan log propio.** `crontab -l` no existe en este plan y no hay archivo que revisar: la única forma de comprobarlas es abrirlas en hPanel → Avanzado → Trabajos cron. Que el sitio funcione no dice nada sobre si corren.

Tienen que estar las dos:

```
*/5 * * * *  /opt/alt/php83/usr/bin/php /home/u842740011/domains/alinamartinez.mx/public_html/cron/meta.php
0 10 * * *   /opt/alt/php83/usr/bin/php /home/u842740011/domains/alinamartinez.mx/public_html/cron/retencion.php
```

La primera recoge los leads que el webhook no haya entregado. La segunda borra lo que pasó su plazo de conservación y las invitaciones vencidas.

**Comprobación:** las dos aparecen en hPanel con la ruta exacta y el intérprete de PHP 8.3. `cron/retencion.php` se puede correr a mano por SSH para ver que no truena; imprime cuántas filas borró.

### 4. Aplicación de Meta — una persona, en Meta

Seguir la sección 3 de `conexion-meta-leads.md`: aplicación, usuario del sistema, permisos y token de la página. Meta puede pedir revisión de la aplicación, y eso toma días: conviene arrancarlo antes que el resto.

**Comprobación:** se tienen el id de la página, la clave secreta de la aplicación y el token de la página. No se pegan en Code.

### 5. Configuración del servidor — Code prepara, una persona pega

- **Code:** por SSH, respaldar `config.php` en su misma carpeta con permisos 600 y agregarle al final las constantes `META_*` de `php/config.example.php` que falten, vacías y con `META_ENVIAR_ESTADOS` en `false`. No duplicar ninguna ni mostrar las existentes. Validar con `php -l`.
- **Persona:** abrir ese `config.php` en el administrador de archivos de hPanel y llenar `META_PAGINA_ID`, `META_APP_SECRET`, `META_TOKEN_VERIFICACION`, `META_TOKEN_PAGINA`, `META_FORMULARIOS` y `META_TEMAS`. El archivo está un nivel arriba de `public_html`.
- **Code:** validar otra vez con `php -l` y decir solo qué constantes están llenas y cuáles vacías, sin sus valores.

`META_TEMAS` tiene que decir lo mismo que las opciones del formulario. Lo que no coincida se guarda como "Sin clasificar".

**Comprobación:** `https://alinamartinez.mx/meta-leads.php` pasa de responder 404 a responder 403, y el panel sigue abriendo.

### 6. Formulario, webhook y aviso de privacidad

- **Gabriela:** formulario con nombre, correo, número de WhatsApp y "¿Qué tema buscas resolver?" de **opción múltiple**. Incluye el texto de que no es consulta psicológica y el enlace al aviso de privacidad.
- **Persona:** dar de alta el webhook y suscribir la página, según la sección 4 de `conexion-meta-leads.md`.
- **Damian:** dar por bueno el texto del aviso de privacidad para los formularios de Meta. Está en `src/pages/aviso-de-privacidad.astro` y necesita revisión legal.
- **Code:** con ese visto bueno, poner `PUBLIC_META_LEADS=true` en `.env` y volver a correr `node scripts/desplegar.mjs`.

El orden importa: **el aviso se publica antes de suscribir el webhook**, no después, para que ningún lead llegue sin estar declarado.

**Comprobación:** Meta muestra el webhook verificado, la página aparece suscrita a `leadgen` y el aviso publicado menciona los formularios de Facebook e Instagram.

### 7. Prueba completa — Code y Alina

Enviar un lead con la herramienta de prueba de formularios de Meta y revisar:

- [ ] Alina recibe el correo en uno o dos minutos.
- [ ] El enlace del correo abre WhatsApp con el saludo escrito.
- [ ] El contacto aparece en el panel con nombre, WhatsApp, correo y tema.
- [ ] Cambiar el estado y presionar Guardar lo conserva al recargar.
- [ ] El panel se usa bien desde el teléfono de Alina.
- [ ] El formulario de `/agendar/` sigue funcionando.

Los leads de la herramienta de Meta traen datos ficticios: el teléfono puede llegar vacío y el tema como "Sin clasificar". Para probar WhatsApp y el tema, llenar el formulario real desde un teléfono.

Al terminar, actualizar `ESTADO.md` y `decisiones-abiertas.md` con el estado vigente, y subir los cambios.

### 8. Devolver los estados a Meta — solo con autorización de Damian

Requiere tres cosas: revisión legal, el aviso de privacidad publicado con este tratamiento y la categoría del conjunto de datos revisada por Esteban en el Administrador de eventos. Los pasos están en la sección 9 de `conexion-meta-leads.md`.

**Comprobación:** un lead de prueba movido a Oportunidad aparece en el Administrador de eventos entre 10 y 15 minutos después, y el pie del panel no muestra errores.

## Las cuentas del panel

Caben cinco. La primera nació del token de `config.php` y las demás salen de `/panel/usuarios.php`: quien tenga el permiso de invitar genera un enlace con el correo ya fijado, válido 72 horas y de un solo uso, y la persona invitada pone ahí su propia contraseña y su propio segundo factor. Nadie conoce la clave de otro.

Tres cosas que ahorran un susto:

- **El correo va fijado en la invitación y no se puede cambiar al usarla.** Si te equivocaste al escribirlo, revoca la invitación y crea otra: corregirlo después obliga a borrar la cuenta.
- **El enlace se muestra una sola vez.** Si se pierde, se revoca y se crea otro.
- **Las cuentas se apagan, no se borran.** Solo se borra un alta que nunca confirmó su segundo factor, que no es una cuenta sino un trámite a medias.

Cuando ya no falte nadie por entrar, se quita `PANEL_TOKEN_ALTA` de `config.php`. Ya no sirve de nada y es una llave menos que cuidar.

## Si algo falla

| Qué pasa | Dónde mirar |
|---|---|
| El panel o el formulario dan error 500 | Error de sintaxis en `config.php`. Restaurar el respaldo de la fase 5 |
| Meta no verifica el webhook | `META_TOKEN_VERIFICACION` distinto en los dos lados, o falta `META_APP_SECRET` o `META_TOKEN_PAGINA` |
| Webhook verificado, pero no llegan leads | La página no está suscrita, o `META_PAGINA_ID` no coincide |
| Llegan tarde, cada 5 minutos | Los recoge la tarea programada y no el webhook. Revisar la suscripción |
| El lead aparece y el correo no | El buzón remitente no existe, o cayó en spam |
| Todos los temas dicen "Sin clasificar" | `META_TEMAS` no coincide con las opciones del formulario |
| El contacto no dice de qué campaña viene | Falta `ads_read` o `ads_management` en el token |
| No puedes entrar al panel y la clave es correcta | La cuenta puede estar apagada: el error es el mismo a propósito. Pregunta a quien pueda invitar |
| `/panel/alta.php` responde 410 | Ese token de arranque ya se usó. Necesitas una invitación, no el token |

Los respaldos del sitio están en `/home/u842740011/domains/alinamartinez.mx/respaldos/`, y el desplegador crea uno nuevo en cada subida.

## Quién hace qué

| Responsable | Pendiente |
|---|---|
| Damian | Aviso de privacidad, revisión legal y autorización de la fase 8 |
| Implementación | Fases 3 a 5 y 7, y alta del webhook |
| Gabriela | Formulario, sus opciones finales y su id |
| Esteban | Categoría del conjunto de datos en Meta |
| Alina | Revisar el copy, definir la tarifa y mover el estado de cada contacto |
