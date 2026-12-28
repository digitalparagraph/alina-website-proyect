<?php
/**
 * Copiar como config.php en el servidor y llenar. config.php NO se versiona:
 * lleva credenciales.
 *
 * Va UN NIVEL ARRIBA del docroot, no dentro. En Hostinger eso es
 * ~/domains/<dominio>/config.php, con el sitio en <dominio>/public_html.
 * Dentro del docroot quedaría en el árbol público y, peor, cada despliegue con
 * `--reemplazar` lo borraría junto con el resto.
 */
declare(strict_types=1);

const DSN        = 'mysql:host=localhost;dbname=CAMBIAR;charset=utf8mb4';
const DB_USUARIO = 'CAMBIAR';
const DB_CLAVE   = 'CAMBIAR';

const CORREO_DESTINO   = 'CAMBIAR';               // buzón de Alina
const CORREO_REMITENTE = 'sitio@CAMBIAR';         // del propio dominio, para no caer en spam

const ORIGENES_PERMITIDOS = [
    'https://CAMBIAR',
    'https://www.CAMBIAR',
];

// Alta del panel (ADR 011). Un valor largo y aleatorio.
const PANEL_TOKEN_ALTA = '';

// --- Formularios nativos de Meta (ADR 016) ---
// Pasos para obtener cada valor: docs/conexion-meta-leads.md
//
// Entrada de leads. Con META_TOKEN_PAGINA o META_APP_SECRET vacíos, el webhook
// responde 404 y el cron no pide nada.
const META_API_VERSION        = 'v25.0';
const META_PAGINA_ID          = '';
const META_APP_SECRET         = '';
const META_TOKEN_VERIFICACION = '';   // lo inventas tú; se repite en el alta del webhook
const META_TOKEN_PAGINA       = '';
const META_FORMULARIOS        = [];   // ids entre comillas, para que el cron recoja lo perdido

// Opciones de "¿Qué tema buscas resolver?", escritas igual que en el
// formulario. Lo que no coincida se guarda como "Sin clasificar".
const META_TEMAS = ['Relaciones', 'Crecimiento personal', 'Trabajo'];

// Salida: informar a Meta los cambios de estado. En false no se envía ni se
// acumula nada. No se enciende antes de lo que pide el ADR 016.
const META_ENVIAR_ESTADOS     = false;
const META_DATASET_ID         = '';
const META_TOKEN_CONVERSIONES = '';
const META_CODIGO_PRUEBA      = '';   // solo al probar, desde Administrador de eventos
