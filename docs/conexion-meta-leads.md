# Conectar los formularios de Meta con el CRM

Lo que hay que configurar fuera del código. La razón de cada cosa está en el ADR 016.

Los valores van en el `config.php` del servidor, que vive un nivel arriba de `public_html`. Son secretos: no se comparten por chat ni se versionan.

## 1 y 2. Base de datos y despliegue

Desde Windows, doble clic en `desplegar.cmd`. Compila, respalda el sitio, corre `db/migracion-meta.sql`, sube encima de lo que hay y comprueba en vivo. Si la comprobación falla, restaura el respaldo. El resultado queda en `desplegar.log`.

El panel funciona aunque falten los pasos siguientes.

## 3. Aplicación de Meta

Con una cuenta administradora del negocio y de la página de Alina:

1. En developers.facebook.com, crea una aplicación de tipo negocio ligada al portafolio de Alina.
2. En el Administrador comercial, crea un usuario del sistema con acceso a la página y a la aplicación.
3. Genera su token con permisos para leer leads y administrar la página (`leads_retrieval`, `pages_show_list`, `pages_read_engagement`, `pages_manage_metadata`; `ads_management` o `ads_read` para ver el nombre de la campaña). Meta puede pedir revisión de la aplicación.
4. Con ese token obtén el **token de la página**. Es el que va en el `config.php`.
5. Si la página tiene activado el acceso a leads por persona, autoriza ahí a la aplicación.

| Constante | De dónde sale |
|---|---|
| `META_PAGINA_ID` | Información de la página |
| `META_APP_SECRET` | Configuración básica de la aplicación |
| `META_TOKEN_VERIFICACION` | Lo inventas: largo y aleatorio |
| `META_TOKEN_PAGINA` | Paso 4 |
| `META_FORMULARIOS` | Id de cada formulario publicado |
| `META_TEMAS` | Las opciones de la pregunta, escritas igual que en el formulario |

## 4. Webhook

En la aplicación, producto Webhooks, objeto **Page**:

- URL: `https://alinamartinez.mx/meta-leads.php`
- Token: el de `META_TOKEN_VERIFICACION`
- Campo: `leadgen`

Después suscribe la página a la aplicación (`POST /{id-de-página}/subscribed_apps` con `subscribed_fields=leadgen`). Sin este paso el webhook queda dado de alta y no llega nada.

## 5. Cron

En hPanel, cada 5 minutos:

```
/opt/alt/php83/usr/bin/php /home/u842740011/domains/alinamartinez.mx/public_html/cron/meta.php
```

## 6. Formulario

- Nombre completo, correo y número de WhatsApp.
- "¿Qué tema buscas resolver?", **de opción múltiple**. Si se publica abierta, el CRM descarta la respuesta.
- Enlace al aviso de privacidad: `https://alinamartinez.mx/aviso-de-privacidad/`

## 7. Prueba

Con la herramienta de prueba de anuncios de clientes potenciales de Meta, envía un lead. Tiene que llegar el correo a Alina y aparecer en `/panel/`. Si no aparece por el webhook, el cron lo recoge en 5 minutos.

## 8. Aviso de privacidad

`PUBLIC_META_LEADS=true` en el `.env` publica la descripción de los formularios de Meta. Se enciende al activar la entrada de leads. El texto necesita revisión legal.

## 9. Envío de estados a Meta

Solo con las tres condiciones del ADR 016 cumplidas:

1. En el Administrador de eventos, crea o elige el conjunto de datos para el CRM y genera su token de la API de conversiones.
2. Revisa en su configuración la categoría que Meta le asignó.
3. Llena `META_DATASET_ID` y `META_TOKEN_CONVERSIONES`, y pon `PUBLIC_META_ESTADOS=true` en el `.env` para que el aviso lo declare.
4. Con `META_CODIGO_PRUEBA` puesto, cambia `META_ENVIAR_ESTADOS` a `true` y mueve un lead de prueba. La etapa sale entre 10 y 15 minutos después.
5. Vacía `META_CODIGO_PRUEBA`.

El pie del panel muestra cuántos cambios se informaron, cuántos esperan y el último error.
