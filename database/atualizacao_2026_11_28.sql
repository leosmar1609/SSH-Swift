-- =====================================================================
-- TechIA Panel — atualização de 28/11/2026
--   1. connections.key_passphrase   (senha da chave SSH)
--   2. log_environments             (ambientes da Análise de Log: "shared" e perfis)
--      users.profile                (perfil do usuário)
--      users.is_client / client_*   (conta de cliente: Consulta de JSONs)
--   3. tabulation_settings          (banco do Monitor de Tabulações)
--   4. registra as migrations (para o "artisan migrate" não rodar de novo)
--
-- Pode rodar mais de uma vez: o que já existe é pulado.
-- Rode conectado no banco do painel (ex.: USE leopanel;).
-- =====================================================================

-- ── 1. connections.key_passphrase (só cria se ainda não existir) ──────
SET @tem_coluna := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'connections' AND COLUMN_NAME = 'key_passphrase'
);
SET @sql := IF(@tem_coluna = 0,
    'ALTER TABLE `connections` ADD COLUMN `key_passphrase` text NULL AFTER `ssh_key_path`',
    'SELECT ''key_passphrase já existe'' AS aviso');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- ── 2. log_environments ───────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `log_environments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `connection_id` bigint unsigned NOT NULL,
  `name` varchar(60) NOT NULL,
  `path_pattern` varchar(500) NOT NULL,
  `shared` tinyint(1) NOT NULL DEFAULT '0',
  `allowed_profiles` text NULL,
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `log_environments_connection_id_foreign` (`connection_id`),
  CONSTRAINT `log_environments_connection_id_foreign` FOREIGN KEY (`connection_id`) REFERENCES `connections` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 2b. log_environments.shared (se a tabela já existia sem a coluna) ──
SET @tem_shared := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'log_environments' AND COLUMN_NAME = 'shared'
);
SET @sql := IF(@tem_shared = 0,
    'ALTER TABLE `log_environments` ADD COLUMN `shared` tinyint(1) NOT NULL DEFAULT ''0'' AFTER `path_pattern`',
    'SELECT ''shared já existe'' AS aviso');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- ── 2c. log_environments.allowed_profiles (perfis que podem usar) ─────
SET @tem_perfis := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'log_environments' AND COLUMN_NAME = 'allowed_profiles'
);
SET @sql := IF(@tem_perfis = 0,
    'ALTER TABLE `log_environments` ADD COLUMN `allowed_profiles` text NULL AFTER `shared`',
    'SELECT ''allowed_profiles já existe'' AS aviso');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- ── 2d. users.profile (Projetos, Desenvolvimento API, Suporte, Desenvolvimento AGV) ──
SET @tem_profile := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'profile'
);
SET @sql := IF(@tem_profile = 0,
    'ALTER TABLE `users` ADD COLUMN `profile` varchar(40) NULL AFTER `is_admin`',
    'SELECT ''profile já existe'' AS aviso');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- ── 2e. users: conta de cliente (Consulta de JSONs) ───────────────────
-- Uma coluna por instrução: o MySQL 8 não aceita "AFTER" de uma coluna
-- criada na mesma instrução.
SET @tem_col := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'is_client'
);
SET @sql := IF(@tem_col = 0,
    'ALTER TABLE `users` ADD COLUMN `is_client` tinyint(1) NOT NULL DEFAULT ''0'' AFTER `profile`',
    'SELECT ''is_client já existe'' AS aviso');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @tem_col := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'client_crms'
);
SET @sql := IF(@tem_col = 0,
    'ALTER TABLE `users` ADD COLUMN `client_crms` varchar(255) NULL AFTER `is_client`',
    'SELECT ''client_crms já existe'' AS aviso');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @tem_col := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'client_environments'
);
SET @sql := IF(@tem_col = 0,
    'ALTER TABLE `users` ADD COLUMN `client_environments` text NULL AFTER `client_crms`',
    'SELECT ''client_environments já existe'' AS aviso');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- ── 3. tabulation_settings ────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `tabulation_settings` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `connection_id` bigint unsigned NOT NULL,
  `db_host` varchar(255) NOT NULL,
  `db_port` int unsigned NOT NULL DEFAULT '3306',
  `db_database` varchar(100) NOT NULL,
  `db_username` varchar(100) NOT NULL,
  `db_password` text NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `tabulation_settings_connection_id_unique` (`connection_id`),
  CONSTRAINT `tabulation_settings_connection_id_foreign` FOREIGN KEY (`connection_id`) REFERENCES `connections` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 4. Registra as migrations (sem duplicar) ──────────────────────────
SET @lote := (SELECT COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`);

INSERT INTO `migrations` (`migration`, `batch`)
SELECT m.nome, @lote FROM (
    SELECT '2026_11_18_000000_add_key_passphrase_to_connections_table' AS nome
    UNION ALL SELECT '2026_11_28_000000_create_log_environments_table'
    UNION ALL SELECT '2026_11_28_000001_create_tabulation_settings_table'
    UNION ALL SELECT '2026_11_30_000000_add_shared_to_log_environments_table'
    UNION ALL SELECT '2026_11_30_000001_add_profiles_to_users_and_log_environments'
    UNION ALL SELECT '2026_12_02_000000_add_client_fields_to_users_table'
) AS m
WHERE NOT EXISTS (SELECT 1 FROM `migrations` x WHERE x.`migration` = m.nome);

-- ── Conferência ───────────────────────────────────────────────────────
SELECT TABLE_NAME AS tabela FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('log_environments', 'tabulation_settings');
SELECT `migration`, `batch` FROM `migrations` WHERE `migration` LIKE '2026_1%' ORDER BY `id`;
SHOW COLUMNS FROM `log_environments` LIKE 'shared';
SHOW COLUMNS FROM `users` WHERE `Field` IN ('profile', 'is_client', 'client_crms', 'client_environments');
