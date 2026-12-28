<?php
/**
 * Webhook de los formularios nativos de Meta. ADR 016.
 *
 * Meta avisa aquí cada vez que alguien llena un formulario. El aviso solo trae
 * un identificador: los datos se piden aparte, con el token de la página.
 *
 * Nada de lo que llega se escribe en logs.
 */
declare(strict_types=1);
require_once __DIR__ . '/panel/lib_meta.php';

header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

if (!meta_entrada_activa()) {
    http_response_code(404);
    exit;
}

$metodo = $_SERVER['REQUEST_METHOD'] ?? '';

// Alta del webhook: Meta manda el token acordado y espera de vuelta su reto.
if ($metodo === 'GET') {
    $acordado = (string) meta_config('META_TOKEN_VERIFICACION');
    $enviado = $_GET['hub_verify_token'] ?? '';
    $reto = $_GET['hub_challenge'] ?? '';
    if ($acordado !== '' && is_string($enviado) && is_string($reto) && hash_equals($acordado, $enviado)) {
        exit(preg_replace('/[^A-Za-z0-9_-]/', '', $reto));
    }
    http_response_code(403);
    exit;
}

if ($metodo !== 'POST') {
    http_response_code(405);
    exit;
}

// La firma demuestra que el aviso es de Meta. Sin ella no se lee el contenido.
$crudo = (string) file_get_contents('php://input');
$firma = (string) ($_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '');
if (!hash_equals('sha256=' . hash_hmac('sha256', $crudo, (string) meta_config('META_APP_SECRET')), $firma)) {
    http_response_code(403);
    exit;
}

$aviso = json_decode($crudo, true);
$fallo = false;
foreach ((array) ($aviso['entry'] ?? []) as $entrada) {
    foreach ((array) ($entrada['changes'] ?? []) as $cambio) {
        $v = $cambio['value'] ?? [];
        $leadId = (string) ($v['leadgen_id'] ?? '');
        if (($cambio['field'] ?? '') !== 'leadgen' || preg_match('/^\d{5,32}$/', $leadId) !== 1) {
            continue;
        }
        if ((string) ($v['page_id'] ?? '') !== (string) meta_config('META_PAGINA_ID')) {
            continue;
        }
        try {
            [$ok, $lead, $error] = meta_descargar($leadId);
            if ($ok) {
                meta_guardar($lead);
            } else {
                $fallo = true;
                error_log('meta: no se pudo descargar un lead: ' . $error);
            }
        } catch (Throwable $e) {
            $fallo = true;
            error_log('meta: fallo al guardar un lead (' . get_class($e) . ')');
        }
    }
}

// Con 500 Meta reintenta. Repetir un lead ya guardado no lo duplica.
http_response_code($fallo ? 500 : 200);
echo $fallo ? 'reintentar' : 'ok';
