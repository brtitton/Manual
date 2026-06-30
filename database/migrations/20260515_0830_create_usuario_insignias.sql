CREATE TABLE IF NOT EXISTS `usuario_insignias` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `usuario_id` int unsigned NOT NULL,
  `insignia` varchar(80) NOT NULL,
  `criado_por` int unsigned DEFAULT NULL,
  `criado_em` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_usuario_insignia` (`usuario_id`,`insignia`),
  KEY `idx_usuario_insignias_usuario` (`usuario_id`),
  KEY `idx_usuario_insignias_insignia` (`insignia`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
