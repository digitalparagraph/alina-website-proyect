# ADR 016 — Los leads de Meta entran al CRM y su avance se informa a Meta

**Fecha:** 2026-12-28
**Estado:** aceptada; el envío de estados a Meta está apagado hasta cumplir sus condiciones
**Etapa:** 5
**Decide:** Damian, con lo acordado con Alina y el equipo en la sesión de resultados del 11 de diciembre de 2026
**Reabre:** el ADR 006, en lo que toca al destino publicitario

## Contexto

La pauta de Meta trae mensajes y no trae clientes: en noviembre el cierre fue cero. Meta optimiza hacia quien da clic, porque es lo único que ve.

Se acordó pasar a formularios nativos con nombre, correo, WhatsApp y una pregunta cerrada, "¿Qué tema buscas resolver?". Para que funcione, el CRM tiene que cubrir tres cosas: avisar a Alina casi en tiempo real, permitirle escribir de inmediato a quien no la haya buscado, y devolver a Meta qué contactos avanzaron.

El ADR 006 dejó cerrado el envío a Meta porque un evento `Lead` del sitio le revelaría que una persona contactó un servicio cercano a la salud mental. Pide reabrirse, y revisión legal, antes de habilitarlo.

## Alternativas evaluadas

| Opción | A favor | En contra |
|---|---|---|
| Consultar los leads en Meta | Nada que construir | Sin aviso inmediato, sin seguimiento y sin retorno a la campaña |
| Un conector de terceros | Rápido de montar | Los datos de contacto pasan por otra empresa, contra el ADR 003 |
| Informar a Meta todos los contactos, también los del sitio | Más volumen para optimizar | Le revela contactos que Meta no conoce. Es justo lo que el ADR 006 protege |
| **Webhook propio, e informar solo los leads que Meta ya tiene** | Nadie intermedia; Meta recibe una etapa sobre una persona que llenó un formulario suyo | Requiere una app de Meta con sus permisos y un cron más |

## Decisión

**Entrada.** `meta-leads.php` recibe el aviso de Meta, verifica su firma, pide el lead, lo guarda y manda un correo a Alina con un enlace que abre WhatsApp. Un cron cada 5 minutos recoge lo que el webhook pierda.

**Tema.** Se guarda solo si coincide con una opción configurada. Cualquier otro texto se descarta: el ADR 005 sigue en pie y lo que alguien cuenta con sus palabras no entra a la base.

**Estados.** Son los del ADR 005, con el nombre que se usó en la reunión:

| En la base | En el panel | Meta recibe |
|---|---|---|
| `nuevo` | Nuevo | `nuevo` |
| `contactado` | Contactado | `contactado` |
| `agendado` | Oportunidad | `oportunidad` |
| `en_proceso` | Cliente | `cliente` |
| `no_califica` | No califica | nada |
| `derivado` | Derivado | nada |

**Salida.** Viajan el identificador que Meta asignó al lead, la etapa y la hora. Nombre, correo, teléfono, tema y notas no salen. Los contactos del sitio no salen nunca.

**Margen de 10 minutos.** Un cambio de estado espera antes de enviarse, porque lo enviado no se puede retirar.

## Motivo

La persona llenó un formulario dentro de Meta, así que Meta ya sabe que contactó. Lo que se añade es hasta dónde llegó, y eso acota el riesgo que describió el ADR 006 sin eliminarlo.

`derivado` no se informa porque diría algo sobre la salud de alguien. `no_califica` tampoco: no aporta lo suficiente para justificarlo.

## Consecuencias

- **`META_ENVIAR_ESTADOS` no pasa a `true` sin tres condiciones:** revisión legal, aviso de privacidad publicado con este tratamiento y el conjunto de datos revisado en el Administrador de eventos. Si Meta lo clasifica como salud y bienestar puede restringir estos eventos.
- **Apagado no acumula.** Encenderlo no envía lo ocurrido antes.
- **La recepción de leads no depende del envío.** Puede operar desde el primer día, con el aviso de privacidad actualizado.
- **Alina tiene que mover los estados.** Sin eso, Meta no aprende nada.
- **El aviso depende del correo.** Si el remitente no existe como buzón, puede caer en spam.
- **Quien escribe por mensaje directo o por el botón de WhatsApp del sitio no entra al CRM.** Solo entra quien llena un formulario.
- Signal conserva lo que dice el ADR 006: su destino de Meta sigue cerrado.

*Esto no es asesoría legal.*
