-- Leads de los formularios nativos de Meta. ADR 016.
--
-- Se corre una sola vez, despues de schema.mysql.sql y migracion-panel.sql.
-- No toca las filas existentes: todo lo del sitio queda con canal 'sitio'.

ALTER TABLE contactos
  ADD COLUMN canal         ENUM('sitio','meta') NOT NULL DEFAULT 'sitio' AFTER creado_en,
  -- Solo digitos, con lada de pais: es el formato que pide wa.me.
  ADD COLUMN telefono      VARCHAR(20)  NULL AFTER correo,
  -- Una de las opciones cerradas del formulario, nunca texto libre. El ADR 005
  -- sigue en pie: lo que alguien cuenta con sus palabras no entra a esta base.
  ADD COLUMN tema          VARCHAR(80)  NULL AFTER telefono,
  -- Identificador que Meta le da al lead. Es lo unico que viaja de regreso.
  ADD COLUMN meta_lead_id  VARCHAR(32)  NULL AFTER tema,
  -- Cuando salio el aviso a Alina. NULL en un lead de Meta es aviso pendiente.
  ADD COLUMN avisado_en    DATETIME     NULL AFTER meta_lead_id,
  ADD UNIQUE KEY uniq_meta_lead (meta_lead_id);

-- Cola de cambios de estado por informar a Meta. Una etapa se informa una sola
-- vez por contacto. Se borra con el contacto.
CREATE TABLE IF NOT EXISTS meta_eventos (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  contacto_id   CHAR(32)     NOT NULL,
  etapa         ENUM('nuevo','contactado','oportunidad','cliente') NOT NULL,
  -- Segundos Unix, no DATETIME: es lo que Meta espera y no depende de la zona
  -- horaria de MySQL.
  ocurrio_en    INT UNSIGNED NOT NULL,
  enviado_en    DATETIME     NULL,
  intentos      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  ultimo_error  VARCHAR(250) NULL,
  UNIQUE KEY uniq_contacto_etapa (contacto_id, etapa),
  INDEX idx_pendientes (enviado_en, ocurrio_en),
  CONSTRAINT fk_meta_contacto FOREIGN KEY (contacto_id)
    REFERENCES contactos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
