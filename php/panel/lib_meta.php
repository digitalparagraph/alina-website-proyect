<?php
/**
 * Puente con los formularios nativos de Meta. ADR 016.
 *
 * Dos direcciones, con interruptores separados:
 *
 *  - Entrada: el lead llega por webhook, se guarda y se avisa a Alina. El cron
 *    recoge lo que el webhook haya perdido.
 *  - Salida: cuando Alina mueve el estado, la etapa se informa a Meta para que
 *    la campaña busque gente que contrata y no solo gente que llena formularios.
 *    Apagada mientras META_ENVIAR_ESTADOS no sea true.
 *
 * Lo que sale hacia Meta es el identificador que Meta mismo asignó y el nombre
 * de la etapa. Ni nombre, ni correo, ni teléfono, ni tema, ni notas. Los
 * contactos del formulario del sitio no salen nunca.
 *
 * Sintaxis de PHP 7.4, igual que lib_panel.php: el cron comparte este archivo.
 */
declare(strict_types=1);
require_once __DIR__ . '/lib_panel.php';

/* Margen para corregir un estado mal elegido: lo enviado no se puede retirar. */
const META_GRACIA_SEGUNDOS = 600;
/* Un evento más viejo que esto ya no le sirve a la campaña. */
const META_CADUCIDAD_SEGUNDOS = 604800;

/** Constante de config.php, o el valor por defecto si no está. */
function meta_config(string $nombre, $defecto = '')
{
    return defined($nombre) ? constant($nombre) : $defecto;
}

function meta_entrada_activa(): bool
{
    return meta_config('META_TOKEN_PAGINA') !== '' && meta_config('META_APP_SECRET') !== '';
}

function meta_salida_activa(): bool
{
    return meta_config('META_ENVIAR_ESTADOS', false) === true
        && meta_config('META_DATASET_ID') !== ''
        && meta_config('META_TOKEN_CONVERSIONES') !== '';
}

/* ---------------------------------------------------------------- red ----- */

/**
 * Petición a la Graph API. Devuelve [ok, respuesta, error].
 * El token va en cabecera y no en la URL, para que no acabe en ningún log.
 */
function meta_api(string $ruta, string $token, array $consulta = [], ?array $cuerpo = null): array
{
    $base = meta_config('META_API_BASE', 'https://graph.facebook.com');
    $url = $base . '/' . meta_config('META_API_VERSION', 'v25.0') . '/' . $ruta;
    if ($consulta) {
        $url .= '?' . http_build_query($consulta);
    }
    $cabeceras = ['Authorization: Bearer ' . $token];
    $opciones = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_TIMEOUT => 10,
    ];
    if ($cuerpo !== null) {
        $cabeceras[] = 'Content-Type: application/json';
        $opciones[CURLOPT_POST] = true;
        $opciones[CURLOPT_POSTFIELDS] = json_encode($cuerpo);
    }
    $opciones[CURLOPT_HTTPHEADER] = $cabeceras;

    $ch = curl_init($url);
    curl_setopt_array($ch, $opciones);
    $crudo = curl_exec($ch);
    $codigo = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $datos = is_string($crudo) ? json_decode($crudo, true) : null;
    $datos = is_array($datos) ? $datos : [];

    if ($codigo >= 200 && $codigo < 300 && !isset($datos['error'])) {
        return [true, $datos, ''];
    }
    $motivo = $datos['error']['message'] ?? ('sin respuesta válida, HTTP ' . $codigo);
    return [false, $datos, mb_substr((string) $motivo, 0, 250)];
}

/* ------------------------------------------------------------ limpieza ---- */

function meta_texto($v, int $max): string
{
    if (!is_string($v)) {
        return '';
    }
    // Un renglón siempre: este texto acaba en el asunto y el cuerpo de un correo.
    return mb_substr(trim((string) preg_replace('/\s+/u', ' ', strip_tags($v))), 0, $max);
}

/** Solo dígitos y con lada de país, o cadena vacía. Diez dígitos se leen como México. */
function meta_telefono(string $crudo): string
{
    $n = (string) preg_replace('/\D/', '', $crudo);
    if (strlen($n) === 10) {
        return '52' . $n;
    }
    // El 1 después del 52 es la marcación móvil anterior; WhatsApp ya no la usa.
    if (strlen($n) === 13 && strpos($n, '521') === 0) {
        return '52' . substr($n, 3);
    }
    return strlen($n) >= 11 && strlen($n) <= 15 ? $n : '';
}

/** Para comparar opciones sin que estorben acentos, mayúsculas ni guiones bajos. */
function meta_normalizar(string $t): string
{
    $t = strtr(mb_strtolower($t), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
    return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $t));
}

/**
 * El tema elegido, solo si es una de las opciones configuradas.
 *
 * Si la pregunta se publicara abierta, aquí llegaría lo que alguien cuenta con
 * sus palabras, y eso no se guarda (ADR 005). Lo que no coincide queda como
 * "Sin clasificar" y el texto se descarta.
 */
function meta_tema(string $crudo): ?string
{
    if ($crudo === '') {
        return null;
    }
    foreach ((array) meta_config('META_TEMAS', []) as $tema) {
        if (meta_normalizar($tema) === meta_normalizar($crudo)) {
            return $tema;
        }
    }
    return 'Sin clasificar';
}

/** Saca del lead lo que se guarda. Lo que no está aquí se ignora. */
function meta_leer_campos(array $lead): array
{
    $c = ['nombre' => '', 'correo' => '', 'telefono' => '', 'tema' => null];
    $nombre = $apellido = '';
    foreach ((array) ($lead['field_data'] ?? []) as $campo) {
        $clave = meta_normalizar((string) ($campo['name'] ?? ''));
        $valor = (string) ($campo['values'][0] ?? '');
        if (in_array($clave, ['full name', 'nombre', 'nombre completo'], true)) {
            $c['nombre'] = meta_texto($valor, 80);
        } elseif ($clave === 'first name') {
            $nombre = meta_texto($valor, 40);
        } elseif ($clave === 'last name') {
            $apellido = meta_texto($valor, 40);
        } elseif (in_array($clave, ['email', 'correo', 'correo electronico'], true)) {
            $correo = mb_strtolower(meta_texto($valor, 160));
            $c['correo'] = filter_var($correo, FILTER_VALIDATE_EMAIL) ? $correo : '';
        } elseif (in_array($clave, ['whatsapp number', 'whatsapp', 'numero de whatsapp'], true)) {
            $c['telefono'] = meta_telefono($valor) ?: $c['telefono'];
        } elseif (in_array($clave, ['phone number', 'phone', 'telefono', 'numero de telefono'], true)) {
            $c['telefono'] = $c['telefono'] ?: meta_telefono($valor);
        } elseif (in_array('tema', explode(' ', $clave), true)) {
            $c['tema'] = meta_tema($valor);
        }
    }
    if ($c['nombre'] === '') {
        $c['nombre'] = trim($nombre . ' ' . $apellido) ?: 'Sin nombre';
    }
    return $c;
}

/* ------------------------------------------------------------- entrada ---- */

/** Pide a Meta un lead por su id. */
function meta_descargar(string $leadId): array
{
    $token = (string) meta_config('META_TOKEN_PAGINA');
    $basicos = 'id,created_time,form_id,field_data';
    $r = meta_api($leadId, $token, ['fields' => $basicos . ',campaign_name,ad_name']);
    if (!$r[0]) {
        // Los nombres de campaña piden un permiso adicional. Sin él, el lead
        // entra igual y solo se pierde de qué anuncio vino.
        $r = meta_api($leadId, $token, ['fields' => $basicos]);
    }
    return $r;
}

/** Guarda el lead y avisa. Devuelve true si era nuevo. Repetirlo no duplica. */
function meta_guardar(array $lead): bool
{
    $leadId = (string) ($lead['id'] ?? '');
    if (preg_match('/^\d{5,32}$/', $leadId) !== 1) {
        return false;
    }
    $c = meta_leer_campos($lead);
    $id = bin2hex(random_bytes(16));
    $creado = strtotime((string) ($lead['created_time'] ?? '')) ?: time();

    $st = panel_db()->prepare(
        'INSERT INTO contactos
           (id, creado_en, canal, nombre, correo, telefono, tema, meta_lead_id,
            pagina_origen, utm_source, utm_medium, utm_campaign, utm_content,
            estado, estado_actualizado_en)
         VALUES (?, FROM_UNIXTIME(?), "meta", ?, ?, ?, ?, ?, "Formulario de Meta",
                 "meta", "formulario_nativo", ?, ?, "nuevo", NOW())
         ON DUPLICATE KEY UPDATE meta_lead_id = VALUES(meta_lead_id)'
    );
    $st->execute([
        $id, $creado, $c['nombre'], $c['correo'], $c['telefono'] ?: null, $c['tema'], $leadId,
        meta_texto($lead['campaign_name'] ?? '', 100) ?: null,
        meta_texto($lead['ad_name'] ?? '', 100) ?: null,
    ]);
    if ($st->rowCount() !== 1) {
        return false;
    }
    meta_encolar($id, 'nuevo');
    meta_avisar($id);
    return true;
}

/** Enlace que abre WhatsApp con un saludo ya escrito, que Alina puede editar. */
function meta_enlace_whatsapp(string $telefono, string $nombre): string
{
    $primero = explode(' ', trim($nombre))[0];
    $saludo = $nombre === 'Sin nombre' || $primero === '' ? 'Hola' : 'Hola, ' . $primero;
    $texto = $saludo . '. Soy Alina Martínez, recibí tu formulario. ¿Te parece si acordamos por aquí tu primera sesión?';
    return 'https://wa.me/' . $telefono . '?text=' . rawurlencode($texto);
}

/** Correo a Alina con lo necesario para responder desde el teléfono. */
function meta_avisar(string $id): bool
{
    $pdo = panel_db();
    $st = $pdo->prepare('SELECT * FROM contactos WHERE id = ?');
    $st->execute([$id]);
    $c = $st->fetch();
    if ($c === false) {
        return false;
    }
    $cuerpo = "Nuevo contacto desde un anuncio\n\n"
        . 'Nombre: ' . $c['nombre'] . "\n"
        . 'WhatsApp: ' . ($c['telefono'] ? '+' . $c['telefono'] : 'no lo dejó') . "\n"
        . 'Correo: ' . ($c['correo'] ?: 'no lo dejó') . "\n"
        . 'Tema: ' . ($c['tema'] ?: 'no lo indicó') . "\n\n";
    if ($c['telefono']) {
        $cuerpo .= "Si en 5 minutos no te ha escrito, escríbele tú:\n"
            . meta_enlace_whatsapp($c['telefono'], $c['nombre']) . "\n\n";
    }
    $cuerpo .= "Cuando le respondas, cambia su estado en el panel:\n"
        . meta_config('PANEL_URL', 'https://alinamartinez.mx/panel/') . "\n";

    $cabeceras = ['From: ' . CORREO_REMITENTE, 'Content-Type: text/plain; charset=utf-8'];
    if ($c['correo'] !== '') {
        $cabeceras[] = 'Reply-To: ' . $c['correo'];
    }
    $asunto = '=?UTF-8?B?' . base64_encode('Nuevo contacto: ' . $c['nombre']) . '?=';
    if (!mail(CORREO_DESTINO, $asunto, $cuerpo, implode("\r\n", $cabeceras))) {
        error_log('meta: no salió el aviso del contacto ' . $id);
        return false;
    }
    $pdo->prepare('UPDATE contactos SET avisado_en = NOW() WHERE id = ?')->execute([$id]);
    return true;
}

/* -------------------------------------------------------------- salida ---- */

/** Qué etapa ve Meta por cada estado. Lo que no está aquí no se informa. */
function meta_etapas(): array
{
    // `derivado` y `no_califica` faltan a propósito. Decirle a Meta que alguien
    // fue derivado a atención especializada es decirle algo sobre su salud.
    return [
        'nuevo' => 'nuevo',
        'contactado' => 'contactado',
        'agendado' => 'oportunidad',
        'en_proceso' => 'cliente',
    ];
}

/** Anota la etapa por informar. Solo para leads de Meta y con la salida activa. */
function meta_encolar(string $contactoId, string $estado): void
{
    if (!meta_salida_activa()) {
        return;
    }
    $pdo = panel_db();
    $etapas = array_values(meta_etapas());
    $etapa = meta_etapas()[$estado] ?? null;

    // Si el estado retrocede o sale del embudo, lo adelantado que aún no se
    // envió era un error y se retira de la cola.
    $hasta = $etapa === null ? 0 : (int) array_search($etapa, $etapas, true);
    $sobran = array_slice($etapas, $hasta + 1);
    if ($sobran) {
        $marcas = implode(',', array_fill(0, count($sobran), '?'));
        $pdo->prepare(
            "DELETE FROM meta_eventos WHERE contacto_id = ? AND enviado_en IS NULL AND etapa IN ($marcas)"
        )->execute(array_merge([$contactoId], $sobran));
    }
    if ($etapa !== null) {
        $pdo->prepare(
            'INSERT IGNORE INTO meta_eventos (contacto_id, etapa, ocurrio_en) VALUES (?, ?, ?)'
        )->execute([$contactoId, $etapa, time()]);
    }
}

/** Envía lo pendiente. Lo llama el cron. Devuelve [enviados, fallidos]. */
function meta_enviar_pendientes(): array
{
    if (!meta_salida_activa()) {
        return [0, 0];
    }
    $pdo = panel_db();
    $ahora = time();
    $st = $pdo->prepare(
        'SELECT e.id, e.etapa, e.ocurrio_en, e.contacto_id, c.meta_lead_id
           FROM meta_eventos e JOIN contactos c ON c.id = e.contacto_id
          WHERE e.enviado_en IS NULL AND c.canal = "meta" AND c.meta_lead_id IS NOT NULL
            AND e.ocurrio_en > ? AND (e.etapa = "nuevo" OR e.ocurrio_en <= ?)
          ORDER BY e.ocurrio_en LIMIT 100'
    );
    $st->execute([$ahora - META_CADUCIDAD_SEGUNDOS, $ahora - META_GRACIA_SEGUNDOS]);

    $enviados = $fallidos = 0;
    foreach ($st->fetchAll() as $e) {
        [$ok, , $error] = meta_api(
            meta_config('META_DATASET_ID') . '/events',
            (string) meta_config('META_TOKEN_CONVERSIONES'),
            [],
            meta_carga($e)
        );
        if ($ok) {
            $pdo->prepare(
                'UPDATE meta_eventos SET enviado_en = NOW(), intentos = intentos + 1, ultimo_error = NULL WHERE id = ?'
            )->execute([(int) $e['id']]);
            $enviados++;
        } else {
            $pdo->prepare(
                'UPDATE meta_eventos SET intentos = intentos + 1, ultimo_error = ? WHERE id = ?'
            )->execute([$error, (int) $e['id']]);
            $fallidos++;
        }
    }
    return [$enviados, $fallidos];
}

/** Todo lo que sale hacia Meta por un cambio de estado. */
function meta_carga(array $e): array
{
    $carga = ['data' => [[
        'event_name' => $e['etapa'],
        'event_time' => (int) $e['ocurrio_en'],
        'event_id' => $e['contacto_id'] . '-' . $e['etapa'],
        'action_source' => 'system_generated',
        'user_data' => ['lead_id' => (int) $e['meta_lead_id']],
        'custom_data' => ['event_source' => 'crm', 'lead_event_source' => 'CRM propio'],
    ]]];
    if (meta_config('META_CODIGO_PRUEBA') !== '') {
        $carga['test_event_code'] = meta_config('META_CODIGO_PRUEBA');
    }
    return $carga;
}
