SET FOREIGN_KEY_CHECKS=0;
CREATE TABLE `contenido_articulos` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(150) NOT NULL,
  `version` int(10) unsigned NOT NULL DEFAULT 1,
  `visible` tinyint(1) NOT NULL DEFAULT 1,
  `titulo` varchar(255) NOT NULL,
  `resumen` text NOT NULL,
  `markdown` longtext NOT NULL,
  `imagen_principal` varchar(255) DEFAULT NULL,
  `creado_en` datetime NOT NULL DEFAULT current_timestamp(),
  `actualizado_en` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_contenido_articulos_slug` (`slug`),
  KEY `idx_contenido_articulos_visible` (`visible`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `contenido_articulos_palabras_clave` (
  `articulo_id` bigint(20) unsigned NOT NULL,
  `palabra_clave` varchar(150) NOT NULL,
  `orden` int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`articulo_id`,`palabra_clave`),
  KEY `idx_palabras_clave_texto` (`palabra_clave`),
  CONSTRAINT `fk_palabras_clave_articulo` FOREIGN KEY (`articulo_id`) REFERENCES `contenido_articulos` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `contenido_articulos_relaciones` (
  `articulo_id` bigint(20) unsigned NOT NULL,
  `slug_relacionado` varchar(150) NOT NULL,
  `orden` int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`articulo_id`,`slug_relacionado`),
  KEY `idx_relaciones_slug` (`slug_relacionado`),
  CONSTRAINT `fk_relaciones_articulo` FOREIGN KEY (`articulo_id`) REFERENCES `contenido_articulos` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `contenido_trivias` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `articulo_id` bigint(20) unsigned NOT NULL,
  `codigo` varchar(100) NOT NULL,
  `pregunta` text NOT NULL,
  `imagen` varchar(255) DEFAULT NULL,
  `visible` tinyint(1) NOT NULL DEFAULT 1,
  `orden` int(10) unsigned NOT NULL DEFAULT 0,
  `creado_en` datetime NOT NULL DEFAULT current_timestamp(),
  `actualizado_en` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_trivia_articulo_codigo` (`articulo_id`,`codigo`),
  KEY `idx_trivia_articulo_visible` (`articulo_id`,`visible`,`orden`),
  CONSTRAINT `fk_trivia_articulo` FOREIGN KEY (`articulo_id`) REFERENCES `contenido_articulos` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `contenido_trivia_opciones` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `trivia_id` bigint(20) unsigned NOT NULL,
  `texto` text NOT NULL,
  `correcta` tinyint(1) NOT NULL DEFAULT 0,
  `explicacion` text DEFAULT NULL,
  `orden` int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_opciones_trivia_orden` (`trivia_id`,`orden`),
  CONSTRAINT `fk_opcion_trivia` FOREIGN KEY (`trivia_id`) REFERENCES `contenido_trivias` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `contenido_sabias_que` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `articulo_id` bigint(20) unsigned NOT NULL,
  `codigo` varchar(100) NOT NULL,
  `frase` text NOT NULL,
  `detalle` text NOT NULL,
  `imagen` varchar(255) DEFAULT NULL,
  `visible` tinyint(1) NOT NULL DEFAULT 1,
  `orden` int(10) unsigned NOT NULL DEFAULT 0,
  `creado_en` datetime NOT NULL DEFAULT current_timestamp(),
  `actualizado_en` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_sabias_articulo_codigo` (`articulo_id`,`codigo`),
  KEY `idx_sabias_articulo_visible` (`articulo_id`,`visible`,`orden`),
  CONSTRAINT `fk_sabias_articulo` FOREIGN KEY (`articulo_id`) REFERENCES `contenido_articulos` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `contenido_articulos_topics` (
  `articulo_id` bigint(20) unsigned NOT NULL,
  `topic_id` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  PRIMARY KEY (`articulo_id`,`topic_id`),
  KEY `idx_content_topic` (`topic_id`,`articulo_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET FOREIGN_KEY_CHECKS=1;
