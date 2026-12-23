-- =====================================================================
-- HomeRock AI assistant: database and users. Run once as a MariaDB admin.
--
--   AI_APP_PASSWORD=... AI_RO_PASSWORD=... envsubst < 01_schema_and_users.sql | mariadb -u root -p
--
-- homerock_ai   The assistant's own database (conversations, audit log,
--               knowledge base, settings) plus the read-only views.
-- ai_app        Used by the AI service. Full rights on homerock_ai ONLY.
--               No rights on the RightAlly database.
-- ai_ro         Used for every data question. SELECT on the ai_v_* views
--               only (granted in 02_readonly_views.sql), 5-second statement
--               limit, 20 connections at most.
--
-- If the AI service runs on another Droplet, replace '%' with that
-- Droplet's private VPC address, e.g. 'ai_app'@'10.110.0.5'.
-- =====================================================================

CREATE DATABASE IF NOT EXISTS homerock_ai CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE USER IF NOT EXISTS 'ai_app'@'%' IDENTIFIED BY '${AI_APP_PASSWORD}';
GRANT ALL PRIVILEGES ON homerock_ai.* TO 'ai_app'@'%';

CREATE USER IF NOT EXISTS 'ai_ro'@'%' IDENTIFIED BY '${AI_RO_PASSWORD}'
    WITH MAX_USER_CONNECTIONS 20;
-- MariaDB per-user statement timeout (seconds) for every query ai_ro runs.
ALTER USER 'ai_ro'@'%' WITH MAX_STATEMENT_TIME 5;

FLUSH PRIVILEGES;
