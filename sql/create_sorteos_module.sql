-- Módulo de premiaciones / sorteos por torneo
-- Ejecutar una vez: mysql -u root mistorneos < sql/create_sorteos_module.sql

CREATE TABLE IF NOT EXISTS sorteos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_torneo INT NOT NULL,
  estatus TINYINT NOT NULL DEFAULT 1 COMMENT '0=inactivo, 1=activo, 2=cerrado',
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_sorteos_torneo (id_torneo),
  CONSTRAINT fk_sorteos_torneo FOREIGN KEY (id_torneo) REFERENCES tournaments(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sorteo_premios (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  sorteo_id INT UNSIGNED NOT NULL,
  descripcion VARCHAR(500) NOT NULL,
  imagen VARCHAR(255) NULL COMMENT 'Foto del premio/regalo',
  orden INT NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY idx_premios_sorteo (sorteo_id),
  CONSTRAINT fk_premios_sorteo FOREIGN KEY (sorteo_id) REFERENCES sorteos(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sorteo_ganadores (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  usuario_id INT NOT NULL,
  id_premio INT UNSIGNED NOT NULL,
  imagen VARCHAR(255) NULL COMMENT 'Foto del momento de entrega',
  entregado TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_ganador_premio (id_premio),
  KEY idx_ganador_usuario (usuario_id),
  CONSTRAINT fk_ganador_premio FOREIGN KEY (id_premio) REFERENCES sorteo_premios(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
