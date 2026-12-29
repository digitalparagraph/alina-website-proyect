# ADR 017 — El panel admite varias cuentas, repartidas por invitación

**Fecha:** 2026-12-28
**Estado:** aceptada
**Etapa:** 5
**Decide:** Damian
**Revisa:** la última consecuencia del ADR 011, *"una segunda cuenta es una decisión, no un trámite"*

## Contexto

El ADR 011 construyó el panel para una sola persona y lo dijo sin ambigüedad: el `id` de `panel_usuarios` es `TINYINT` a propósito y una segunda cuenta tenía que pensarse antes de existir.

Al dar de alta la primera cuenta quedó claro que una no alcanza. Alina responde los contactos, pero la agencia necesita entrar para resolver problemas del panel, comprobar que los leads de Meta aterrizan donde deben y revisar el registro de accesos. Hoy esa necesidad se cubría de la peor manera posible: consultando la base por SSH, que es más acceso del que hace falta y no deja rastro en `panel_accesos`.

La vía que el ADR 011 dejaba abierta —borrar la fila y repetir el alta— convierte el acceso en un turno: para que entre una persona tiene que salir la otra.

## El problema que había que no crear

Ampliar a varias cuentas tiene una trampa evidente: dejar `alta.php` abierto de forma permanente. Eso convertiría el token de `config.php` en una llave maestra indefinida, que es exactamente lo que el ADR 011 quiso evitar al cerrar esa pantalla en cuanto se confirmara el segundo factor.

La segunda trampa es que quien crea la cuenta elija la contraseña del otro. Una contraseña que dos personas conocen no identifica a ninguna, y el registro de accesos deja de servir para lo que el ADR 005 lo pedía.

## Alternativas evaluadas

| Opción | A favor | En contra |
|---|---|---|
| Seguir con una cuenta | Cero superficie nueva | El acceso de la agencia se queda por SSH: más permiso del necesario y sin registro |
| Una cuenta compartida entre Alina y la agencia | No hay nada que construir | Dos personas con la misma contraseña y el mismo segundo factor. `panel_accesos` deja de decir quién entró |
| Dejar `alta.php` abierto con el token de `config.php` | Trivial | Una puerta pública permanente protegida por un secreto que vive en un archivo y viaja en una URL |
| **Primera cuenta por token, siguientes por invitación** | La puerta pública se cierra tras la primera; cada cuenta tiene su contraseña y su segundo factor | Hay que escribir el flujo de invitación y la pantalla que lo opera |

## Decisión

El panel admite hasta **cinco** cuentas. Las cuentas nacen de dos sitios y solo de esos dos:

- **La primera, del token de `config.php`.** Es la llave de arranque y existe porque todavía no hay nadie dentro que pueda abrir. Deja de funcionar en cuanto hay una cuenta con el segundo factor confirmado, y a partir de ahí devuelve 410.
- **Las siguientes, de una invitación.** La crea alguien que ya está dentro y que tiene el permiso de invitar.

### Qué es una invitación

Un enlace de un solo uso a la misma pantalla de alta, con el correo fijado y 72 horas de vigencia.

**Quien invita no crea la cuenta: abre la puerta.** La contraseña y el segundo factor los pone su dueño al abrir el enlace. Nadie conoce la clave de otro ni ve su secreto TOTP, y el flujo de dos pasos del ADR 011 se usa tal cual, sin una segunda implementación que mantener.

En la base se guarda el **hash SHA-256 del token**, no el token. Quien lea `panel_invitaciones` no puede usar una invitación pendiente, por el mismo motivo por el que no puede usar una contraseña leyendo `clave_hash`. Va sin sal ni coste de cómputo porque no es un secreto que alguien elija ni que se repita: son 32 bytes aleatorios.

La invitación se gasta al **confirmar el segundo factor**, no al crear la fila. Si se gastara antes, un alta interrumpida dejaría al invitado sin poder volver, que es el mismo razonamiento por el que el ADR 011 cierra el alta en el segundo paso y no en el primero.

### Quién puede invitar

Un permiso, `puede_invitar`, no un sistema de roles. La cuenta de arranque lo tiene; las invitadas, solo si quien las invita lo marca.

No hay roles porque no habría nada que separar: **todas las cuentas ven los mismos contactos**. Un rol que solo limitara el repartir llaves y no el ver datos sería decorado. Lo que sí importa es que la llave de repartir llaves empiece en la cuenta de Alina, que es la dueña de los datos, y que ampliarla sea un acto suyo.

### Qué pasa cuando alguien deja de entrar

Las cuentas se **apagan**, no se borran: borrarlas dejaría huérfano el rastro de a quién invitaron. Una cuenta apagada no entra, y si tenía sesión abierta queda fuera en la siguiente página que cargue, porque `activo` se comprueba en cada petición y no solo al autenticarse.

Solo se borra lo que nunca llegó a confirmar el segundo factor, que no es una cuenta sino un alta a medias.

Dos candados impiden dejar el panel sin puerta: nadie puede apagarse a sí mismo, y no se puede apagar la última cuenta activa que pueda invitar. Sin ellos el panel quedaría cerrado para siempre, porque el token de arranque ya no sirve.

## Motivo

La objeción del ADR 011 era que una segunda cuenta no fuera un trámite. Sigue sin serlo: hace falta que alguien de dentro la invite, el correo viene fijado, la invitación caduca y el tope son cinco.

Lo que cambió es que el coste de **no** tenerla resultó mayor que el de tenerla. El acceso por SSH para operar el CRM es más permiso del necesario, no deja rastro revisable y contradice lo que el ADR 005 pedía: que el acceso al panel quedara registrado.

El tope de cinco y el `TINYINT` del `id` se quedan. El freno del ADR 011 nunca fue el tipo de la columna sino que ampliar se pensara, y eso se conserva: pasar de cinco es otra decisión, no un número que se cambia de paso.

## Consecuencias

- **El token de `config.php` se vuelve de un solo uso real.** Hasta ahora caducaba al confirmar el segundo factor de la única cuenta; ahora además deja de abrir en cuanto existe cualquier cuenta confirmada. Puede borrarse de `config.php` después del arranque.
- **Hay una pantalla más que proteger:** `/panel/usuarios.php`. Exige sesión como las demás y toda escritura lleva CSRF.
- **El token de invitación viaja en la URL.** Es el mismo compromiso que ya tenía el token de arranque y por eso caduca en 72 horas, sirve una vez y lleva el correo fijado. El panel manda `Referrer-Policy: no-referrer`, así que no se filtra al navegar.
- **Las invitaciones sin usar las limpia el cron de retención** cuando caducan. Las que sí crearon cuenta se borran junto con esa alta desde la pantalla de cuentas.
- **La migración es obligatoria antes de subir el código.** Sin las columnas `activo` y `puede_invitar` nadie entra, porque la sesión las exige. `scripts/desplegar.mjs` migra antes de subir, en ese orden, y aborta sin tocar el sitio si la migración falla.
- **El ADR 011 sigue vigente en todo lo demás.** Contraseña más TOTP obligatorio, bloqueo por intentos, error único, registro de accesos y retención no se tocan.
