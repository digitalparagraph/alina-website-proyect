<?php
/**
 * Mantenimiento del puente con Meta, cada 5 minutos. ADR 016.
 *
 *  1. Recoge los leads que el webhook no haya entregado.
 *  2. Reintenta los avisos a Alina que no salieron.
 *  3. Informa a Meta los cambios de estado pendientes.
 *
 * Cron:
 *   /opt/alt/php83/usr/bin/php /home/u842740011/domains/alinamartinez.mx/public_html/cron/meta.php
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../panel/lib_meta.php';

// Si la corrida anterior sigue viva, esta no empieza.
$candado = fopen(sys_get_temp_dir() . '/alina_meta_' . md5(__DIR__) . '.lock', 'c');
if ($candado === false || !flock($candado, LOCK_EX | LOCK_NB)) {
    exit;
}

$nuevos = $avisos = 0;
$errores = [];

if (meta_entrada_activa()) {
    $desde = json_encode([['field' => 'time_created', 'operator' => 'GREATER_THAN', 'value' => time() - 172800]]);
    foreach ((array) meta_config('META_FORMULARIOS', []) as $formulario) {
        $consulta = ['fields' => 'id', 'filtering' => $desde, 'limit' => 100];
        do {
            [$ok, $r, $error] = meta_api($formulario . '/leads', (string) META_TOKEN_PAGINA, $consulta);
            if (!$ok) {
                $errores[] = 'formulario ' . $formulario . ': ' . $error;
                break;
            }
            foreach ((array) ($r['data'] ?? []) as $fila) {
                $leadId = (string) ($fila['id'] ?? '');
                $st = panel_db()->prepare('SELECT 1 FROM contactos WHERE meta_lead_id = ?');
                $st->execute([$leadId]);
                if ($st->fetchColumn() !== false) {
                    continue;
                }
                [$ok, $lead, $error] = meta_descargar($leadId);
                if (!$ok) {
                    $errores[] = 'lead: ' . $error;
                } elseif (meta_guardar($lead)) {
                    $nuevos++;
                }
            }
            $sigue = isset($r['paging']['next']) ? ($r['paging']['cursors']['after'] ?? '') : '';
            $consulta['after'] = $sigue;
        } while ($sigue !== '');
    }

    $pendientes = panel_db()->query(
        'SELECT id FROM contactos WHERE canal = "meta" AND avisado_en IS NULL
            AND creado_en > DATE_SUB(NOW(), INTERVAL 3 DAY) LIMIT 20'
    )->fetchAll(PDO::FETCH_COLUMN);
    foreach ($pendientes as $id) {
        $avisos += meta_avisar($id) ? 1 : 0;
    }
}

[$enviados, $fallidos] = meta_enviar_pendientes();

// Callado cuando no hay nada que contar: corre 288 veces al día.
if ($nuevos || $avisos || $enviados || $fallidos || $errores) {
    printf(
        "[%s] meta: %d lead(s) recogidos, %d aviso(s) reenviados, %d etapa(s) informadas, %d fallidas.%s\n",
        date('Y-m-d H:i:s'), $nuevos, $avisos, $enviados, $fallidos,
        $errores ? ' Errores: ' . implode(' | ', array_unique($errores)) : ''
    );
}
