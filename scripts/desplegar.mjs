/**
 * Despliegue completo a producción: compila, respalda, sube, migra la base y
 * comprueba. Se corre con doble clic en `desplegar.cmd` o con
 * `node scripts/desplegar.mjs`.
 *
 * Sube encima de lo que hay, sin vaciar el destino: no hay un momento con el
 * sitio caído ni se pierde un archivo que solo exista en el servidor. Si la
 * comprobación final falla, restaura el respaldo.
 *
 * Usa las mismas variables y la misma clave que `subir-por-ssh.mjs`. No pide ni
 * muestra contraseñas: la migración lee el config.php en el propio servidor.
 *
 * Deja lo ocurrido en desplegar.log. Ahí solo hay conteos, ningún dato personal.
 */
import { spawnSync } from 'node:child_process';
import { appendFileSync, existsSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { homedir } from 'node:os';
import { join } from 'node:path';
import { loadEnv } from 'vite';

const ENV = loadEnv(process.env.NODE_ENV ?? '', process.cwd(), '');
const cfg = (n, d) => process.env[n]?.trim() || ENV[n]?.trim() || d;
const HOST = cfg('SSH_HOST');
const USUARIO = cfg('SSH_USER');
const PUERTO = cfg('SSH_PORT', '22');
const CLAVE = cfg('SSH_CLAVE', join(homedir(), '.ssh', 'paragraph_hostinger'));
const DESTINO = cfg('SSH_DESTINO');
const URL_SITIO = (cfg('DESPLIEGUE_URL') || cfg('PUBLIC_SITE_URL', '')).replace(/\/$/, '');
const REGISTRO = 'desplegar.log';
const PAQUETE = 'sitio-alina.tgz';

writeFileSync(REGISTRO, '');
const decir = (t) => {
  console.log(t);
  appendFileSync(REGISTRO, `${t}\n`);
};
const terminar = (t) => {
  rmSync(PAQUETE, { force: true });
  decir(`\nERROR: ${t}`);
  process.exit(1);
};

if (!HOST || !USUARIO || !DESTINO || !URL_SITIO) terminar('Faltan variables en .env.');
if (!/^\/home\/[\w./-]+\/public_html$/.test(DESTINO)) terminar(`Destino inesperado: ${DESTINO}`);
if (!existsSync(CLAVE)) terminar(`No existe la clave ${CLAVE}.`);

function correr(programa, args, opciones = {}) {
  const r = spawnSync(programa, args, { encoding: 'utf8', maxBuffer: 1 << 26, ...opciones });
  if (r.error) terminar(`No se pudo ejecutar ${programa}: ${r.error.message}`);
  return r;
}
const OPC = ['-o', 'BatchMode=yes', '-o', 'StrictHostKeyChecking=accept-new', '-i', CLAVE];
const remoto = (orden, input) =>
  correr('ssh', ['-p', PUERTO, ...OPC, `${USUARIO}@${HOST}`, orden], { input: input ?? '' });
const exigir = (r, paso) => {
  if (r.status !== 0) terminar(`${paso}\n${(r.stderr || r.stdout || '').trim().slice(-1500)}`);
  return (r.stdout || '').trim();
};

decir(`Despliegue a ${URL_SITIO} · ${new Date().toISOString()}`);

// --- 1. Compilar ---
decir('1/6 Compilando y verificando…');
exigir(correr('npm run verificar', [], { shell: true }), 'La compilación no pasó.');
exigir(correr('npm run preparar -- --con-php', [], { shell: true }), 'No se pudo preparar dist/.');
for (const f of ['index.html', 'contacto.php', 'meta-leads.php', 'panel/index.php', 'cron/meta.php']) {
  if (!existsSync(join('dist', f))) terminar(`Falta dist/${f}.`);
}

// --- 2. Mirar el servidor ---
decir('2/6 Revisando el servidor…');
const BASE = DESTINO.replace(/\/public_html$/, '');
exigir(
  remoto(`test -f '${DESTINO}/index.html' && test -f '${BASE}/config.php'`),
  'No hay conexión por SSH, o en el destino no están el sitio y su config.php.'
);
const php = exigir(
  remoto('for p in /opt/alt/php83/usr/bin/php php; do command -v $p >/dev/null 2>&1 && { echo $p; exit 0; }; done; exit 1'),
  'No se encontró PHP en el servidor.'
);

// --- 3. Respaldar ---
decir('3/6 Respaldando el sitio actual…');
const sello = new Date().toISOString().replace(/\D/g, '').slice(0, 14);
const RESPALDO = `${BASE}/respaldos/public_html-${sello}.tgz`;
exigir(
  remoto(`umask 077 && mkdir -p '${BASE}/respaldos' && tar czf '${RESPALDO}' -C '${DESTINO}' . && tar tzf '${RESPALDO}' >/dev/null`),
  'No se pudo respaldar. No se cambió nada.'
);
decir(`    ${RESPALDO}`);

// --- 4. Migrar la base ---
// Antes de subir. Solo agrega columnas y una tabla, así que el código que está
// en producción sigue funcionando igual. Repetirla no hace nada.
decir('4/6 Migrando la base…');
const sql = Buffer.from(readFileSync('db/migracion-meta.sql', 'utf8')).toString('base64');
const sqlUsuarios = Buffer.from(readFileSync('db/migracion-usuarios.sql', 'utf8')).toString('base64');
const migrar = `<?php
require '${BASE}/config.php';
$partir = function ($b64) {
  $limpio = preg_replace('/^\\s*--.*$/m', '', base64_decode($b64));
  return array_values(array_filter(array_map('trim', explode(';', $limpio))));
};
try {
  $p = new PDO(DSN, DB_USUARIO, DB_CLAVE, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
  $columnas = $p->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'contactos' AND COLUMN_NAME IN ('canal','telefono','tema','meta_lead_id','avisado_en')")->fetchColumn();
  $sentencias = $partir('${sql}');
  if ((int) $columnas === 0) { $p->exec($sentencias[0]); echo "columnas agregadas\\n"; }
  elseif ((int) $columnas === 5) { echo "columnas ya estaban\\n"; }
  else { fwrite(STDERR, "columnas a medias: $columnas de 5\\n"); exit(1); }
  $p->exec($sentencias[1]);
  $p->query('SELECT 1 FROM meta_eventos LIMIT 1');

  // Cuentas del panel (ADR 017). Misma forma: la primera sentencia agrega
  // columnas y no se puede repetir, las otras tres sí.
  $cuentas = $p->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'panel_usuarios' AND COLUMN_NAME IN ('activo','puede_invitar','invitado_por')")->fetchColumn();
  $su = $partir('${sqlUsuarios}');
  if ((int) $cuentas === 0) { $p->exec($su[0]); echo "columnas de cuentas agregadas\\n"; }
  elseif ((int) $cuentas === 3) { echo "columnas de cuentas ya estaban\\n"; }
  else { fwrite(STDERR, "columnas de cuentas a medias: $cuentas de 3\\n"); exit(1); }
  $p->exec($su[1]);
  $p->exec($su[2]);
  $p->exec($su[3]);
  $p->query('SELECT 1 FROM panel_invitaciones LIMIT 1');

  echo 'contactos en la base: ', $p->query('SELECT COUNT(*) FROM contactos')->fetchColumn(), "\\n";
  echo 'accesos al panel activos: ', $p->query('SELECT COUNT(*) FROM panel_usuarios WHERE totp_activo = 1 AND activo = 1')->fetchColumn(), "\\n";
} catch (Throwable $e) { fwrite(STDERR, get_class($e) . ': ' . $e->getMessage() . "\\n"); exit(1); }
`;
for (const l of exigir(remoto(php, migrar), 'La migración falló. El sitio no se tocó.').split('\n')) decir(`    ${l}`);

// --- 5. Subir ---
decir('5/6 Subiendo…');
rmSync(PAQUETE, { force: true });
exigir(correr('tar', ['czf', PAQUETE, '-C', 'dist', '.']), 'No se pudo empaquetar dist/.');
exigir(correr('scp', ['-P', PUERTO, ...OPC, PAQUETE, `${USUARIO}@${HOST}:${PAQUETE}`]), 'No se pudo copiar el paquete.');
rmSync(PAQUETE, { force: true });
exigir(
  remoto(`tar tzf '${PAQUETE}' >/dev/null && tar xzf '${PAQUETE}' -C '${DESTINO}' --no-same-owner; e=$?; rm -f '${PAQUETE}'; exit $e`),
  `Falló la extracción. El respaldo está en ${RESPALDO}.`
);

// --- 6. Comprobar ---
decir('6/6 Comprobando en vivo…');
const pruebas = [
  ['/', 200, 'Alina'],
  ['/agendar/', 200, 'contacto'],
  ['/panel/entrar.php', 200, 'Panel de contactos'],
  ['/panel/lib_meta.php', 403, ''],
  ['/contacto.php', 405, ''],
  // 404 sin credenciales de Meta, 403 cuando ya están: las dos son sanas.
  ['/meta-leads.php', [404, 403], ''],
  ['/cron/meta.php', 404, ''],
];
const fallas = [];
for (const [ruta, esperado, texto] of pruebas) {
  let codigo = 0;
  let cuerpo = '';
  try {
    const r = await fetch(`${URL_SITIO}${ruta}?v=${sello}`, { redirect: 'manual' });
    codigo = r.status;
    cuerpo = await r.text();
  } catch (e) {
    cuerpo = String(e);
  }
  const bien = [esperado].flat().includes(codigo) && cuerpo.includes(texto);
  decir(`    ${bien ? 'bien ' : 'FALLA'} ${ruta} → ${codigo}`);
  if (!bien) fallas.push(ruta);
}
if (fallas.length) {
  const r = remoto(`tar xzf '${RESPALDO}' -C '${DESTINO}' --no-same-owner`);
  terminar(
    r.status === 0
      ? `Fallaron ${fallas.join(', ')}. Se restauró el sitio anterior.`
      : `Fallaron ${fallas.join(', ')} y no se pudo restaurar. Respaldo: ${RESPALDO}`
  );
}

// El cron se da de alta en hPanel. Aquí solo se mira si el servidor lo enseña.
const cron = remoto('crontab -l 2>/dev/null | grep -c alinamartinez.mx');
decir(`    tareas programadas visibles por SSH: ${(cron.stdout || '').trim() || 'no se pueden consultar'}`);
decir('\nLISTO. El CRM está en producción.');
