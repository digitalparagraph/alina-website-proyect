# Puesta en marcha del CRM de Alina con Claude Code

Para el equipo de implementación. El código, la base y la tarea de cada 5 minutos están en producción, y el repositorio está al día. Falta repartir los accesos al panel y conectar con Meta. **De las fases 2 y 3 solo faltan las altas del panel y comprobar que los avisos lleguen a la bandeja de Alina.**

- **Repositorio:** `digitalparagraph/alina-website-proyect`, rama `etapa/05-aplicar-kit-web`
- **Carpeta:** `C:\Users\damia\Documents\02 Claude Projects\Alina\Alina Website`
- **Sitio y panel:** `https://alinamartinez.mx` y `https://alinamartinez.mx/panel/`
- **Por qué está hecho así:** `docs/decisiones/016-leads-de-meta-en-el-crm.md`
- **Pasos de Meta en detalle:** `docs/conexion-meta-leads.md`

## Antes de abrir Code

1. **El repositorio tiene que ser privado.** GitHub → Settings → General → Danger Zone → Change visibility.
2. **Los cambios del CRM tienen que estar en la rama.** Quien no trabaje en la computadora de Damian solo los verá después de la fase 1.
3. **Accesos a la mano:** cuenta de GitHub `digitalparagraph`, clave SSH `paragraph_hostinger` en `~/.ssh`, hPanel de Hostinger, y administrador del portafolio comercial y de la página de Alina en Meta.
4. **Fuera de la computadora de Damian** hace falta además el `.env` de producción, que no está en el repositorio. Se pide a Damian por un canal seguro.

## Mensaje para pegar en Code

Abre Claude Code en la carpeta del proyecto y pega esto:

```
Vas a terminar la puesta en marcha del CRM de Alina.

Lee primero, en este orden: CLAUDE.md, docs/puesta-en-marcha-crm.md,
docs/decisiones/016-leads-de-meta-en-el-crm.md y docs/conexion-meta-leads.md.

Sigue las fases de docs/puesta-en-marcha-crm.md en orden, de la 1 a la 7.
Al terminar cada una, enséñame la comprobación que pide y espera mi visto
bueno antes de pasar a la siguiente.

Reglas:
- No me pidas claves, tokens ni contraseñas por este chat. No los imprimas, no
  los escribas en archivos del repositorio y no muestres el contenido de
  config.php. Cuando haga falta uno, dime dónde lo pego yo.
- Usa scripts/desplegar.mjs para subir. No uses `npm run subir -- --reemplazar`.
- No pongas META_ENVIAR_ESTADOS en true ni PUBLIC_META_ESTADOS en true. Eso es
  la fase 8 y la autoriza Damian.
- No borres contactos, ni siquiera los de prueba, sin enseñarme cuáles son.
- Si una comprobación falla, detente y dime qué viste. No sigas con la
  siguiente fase.

Empieza por decirme en qué fase estamos, revisando el estado real de git, del
sitio y del servidor.
```

## Fases

### 1. Subir los cambios a GitHub — Code

- `gh auth status` tiene que mostrar activa la cuenta `digitalparagraph`.
- Confirmar que el repositorio es privado: `gh repo view --json visibility`.
- Revisar `git status`, confirmar que no hay secretos en lo que se va a subir, hacer commit en `etapa/05-aplicar-kit-web` con la identidad `Paragraph <digital@paragraph.mx>` y empujar.

**Comprobación:** `git status` limpio y la rama local igual a `origin`.

### 2. Desplegar — Code

- Correr `node scripts/desplegar.mjs`. Hace el respaldo, la migración de la base, la subida y las pruebas en vivo. Si las pruebas fallan, restaura los archivos anteriores.

**Comprobación:** `desplegar.log` termina en `LISTO`. Anotar los conteos de contactos y de accesos al panel. Si los accesos activos son 0, falta la cuenta de arranque en `/panel/alta.php`, con el valor de `PANEL_TOKEN_ALTA` del `config.php`.

La cuenta de arranque la toma la agencia, no la clienta: así el tramo que solo se puede probar con credenciales —contraseña, segundo factor e invitación— queda comprobado antes de que Alina entre. Desde esa cuenta se invita a Alina marcando «Que además pueda invitar a otras personas», para que ella no dependa de la agencia para repartir accesos. Cuando las dos cuentas estén confirmadas, se quita `PANEL_TOKEN_ALTA` de `config.php`: ya no sirve de nada y es una llave menos que cuidar.

El token de `config.php` crea **la primera cuenta y ninguna más**: en cuanto esa cuenta confirma su segundo factor, esa pantalla devuelve 410. Las demás cuentas, hasta cinco, se reparten desde `/panel/usuarios.php` (ADR 017): quien tenga el permiso de invitar genera un enlace con el correo fijado, válido 72 horas y de un solo uso, y la persona invitada pone ahí su propia contraseña y su propio segundo factor. El enlace se muestra una sola vez; si se pierde, se revoca la invitación y se crea otra.

### 3. Buzón y tarea programada — una persona, en hPanel

- El buzón `sitio@alinamartinez.mx` existe y es el remitente de los avisos.
- La tarea de cada 5 minutos es:

```
/opt/alt/php83/usr/bin/php /home/u842740011/domains/alinamartinez.mx/public_html/cron/meta.php
```

- La tarea diaria de `cron/retencion.php` corre a las 10:00.

**Comprobación:** las dos tareas aparecen en hPanel, y un envío de prueba en `/agendar/` llega a la bandeja de entrada de Alina y no a spam.

### 4. Aplicación de Meta — una persona, en Meta

Seguir la sección 3 de `docs/conexion-meta-leads.md`: aplicación, usuario del sistema, permisos y token de la página. Meta puede pedir revisión de la aplicación, y eso toma días.

**Comprobación:** se tienen el id de la página, la clave secreta de la aplicación y el token de la página. No se pegan en Code.

### 5. Configuración del servidor — Code prepara, una persona pega

- **Code:** por SSH, respaldar `config.php` en su misma carpeta con permisos 600 y agregarle al final las constantes `META_*` de `php/config.example.php` que falten, vacías y con `META_ENVIAR_ESTADOS` en `false`. No duplicar ninguna ni mostrar las existentes. Validar con `php -l`.
- **Persona:** abrir ese `config.php` en el administrador de archivos de hPanel y llenar `META_PAGINA_ID`, `META_APP_SECRET`, `META_TOKEN_VERIFICACION`, `META_TOKEN_PAGINA`, `META_FORMULARIOS` y `META_TEMAS`. El archivo está un nivel arriba de `public_html`.
- **Code:** validar otra vez con `php -l` y decir solo qué constantes están llenas y cuáles vacías, sin sus valores.

`META_TEMAS` tiene que decir lo mismo que las opciones del formulario. Lo que no coincida se guarda como "Sin clasificar".

**Comprobación:** `https://alinamartinez.mx/meta-leads.php` pasa de responder 404 a responder 403, y el panel sigue abriendo.

### 6. Formulario, webhook y aviso de privacidad

- **Gabriela:** formulario con nombre, correo, número de WhatsApp y "¿Qué tema buscas resolver?" de **opción múltiple**. Incluye el texto de que no es consulta psicológica y el enlace al aviso de privacidad.
- **Persona:** dar de alta el webhook y suscribir la página, según la sección 4 de `docs/conexion-meta-leads.md`.
- **Damian:** dar por bueno el texto del aviso de privacidad para los formularios de Meta. Está en `src/pages/aviso-de-privacidad.astro` y necesita revisión legal.
- **Code:** con ese visto bueno, poner `PUBLIC_META_LEADS=true` en `.env` y volver a correr `node scripts/desplegar.mjs`.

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

Al terminar, actualizar `ESTADO.md` y `docs/decisiones-abiertas.md` con el estado vigente, y subir los cambios.

### 8. Devolver los estados a Meta — solo con autorización de Damian

Requiere tres cosas: revisión legal, el aviso de privacidad publicado con este tratamiento y la categoría del conjunto de datos revisada por Esteban en el Administrador de eventos. Los pasos están en la sección 9 de `docs/conexion-meta-leads.md`.

**Comprobación:** un lead de prueba movido a Oportunidad aparece en el Administrador de eventos entre 10 y 15 minutos después, y el pie del panel no muestra errores.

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

Los respaldos del sitio están en `/home/u842740011/domains/alinamartinez.mx/respaldos/`.

## Quién hace qué

| Responsable | Pendiente |
|---|---|
| Damian | Repositorio privado, aviso de privacidad y autorización de la fase 8 |
| Implementación | Fases 1 a 5 y 7, y alta del webhook |
| Gabriela | Formulario, sus opciones finales y su id |
| Esteban | Categoría del conjunto de datos en Meta |
| Alina | Acceso al panel y mover el estado de cada contacto |
