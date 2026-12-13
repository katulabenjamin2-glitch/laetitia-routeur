CREATE DATABASE IF NOT EXISTS laetitia_mikrotik_manager
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE laetitia_mikrotik_manager;

CREATE TABLE IF NOT EXISTS administrators (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(80) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  full_name VARCHAR(120) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS routers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  api_port SMALLINT NOT NULL DEFAULT 8728,
  use_tls TINYINT(1) NOT NULL DEFAULT 0,
  username VARCHAR(80) NOT NULL,
  password_enc TEXT NOT NULL,
  model VARCHAR(120) NULL,
  ros_version VARCHAR(80) NULL,
  serial_number VARCHAR(120) NULL,
  architecture VARCHAR(80) NULL,
  identity_name VARCHAR(120) NULL,
  last_seen DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_router_api (ip_address, api_port)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS router_interfaces (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  router_id INT UNSIGNED NOT NULL,
  interface_name VARCHAR(120) NOT NULL,
  interface_type VARCHAR(80) NULL,
  mac_address VARCHAR(40) NULL,
  running TINYINT(1) NOT NULL DEFAULT 0,
  KEY idx_interfaces_router (router_id),
  CONSTRAINT fk_interfaces_router FOREIGN KEY (router_id) REFERENCES routers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS router_snapshots (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  router_id INT UNSIGNED NOT NULL,
  cpu_load INT NULL,
  free_memory BIGINT NULL,
  total_memory BIGINT NULL,
  uptime VARCHAR(80) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_snapshots_router (router_id),
  CONSTRAINT fk_snapshots_router FOREIGN KEY (router_id) REFERENCES routers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS hotspot_profiles (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  router_id INT UNSIGNED NOT NULL,
  name VARCHAR(80) NOT NULL,
  validity VARCHAR(40) NOT NULL DEFAULT '1d',
  rate_limit VARCHAR(80) NULL,
  shared_users INT NOT NULL DEFAULT 1,
  price DECIMAL(10,2) NOT NULL DEFAULT 0,
  currency CHAR(3) NOT NULL DEFAULT 'USD',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_profile_router_name (router_id,name),
  CONSTRAINT fk_profiles_router FOREIGN KEY (router_id) REFERENCES routers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS tickets (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  router_id INT UNSIGNED NOT NULL,
  profile_id INT UNSIGNED NULL,
  code VARCHAR(48) NOT NULL UNIQUE,
  password VARCHAR(80) NOT NULL,
  profile_name VARCHAR(80) NOT NULL,
  duration VARCHAR(40) NOT NULL,
  price DECIMAL(10,2) NOT NULL DEFAULT 0,
  currency CHAR(3) NOT NULL DEFAULT 'USD',
  status ENUM('created','sold','used','disabled') NOT NULL DEFAULT 'created',
  router_user_id VARCHAR(32) NULL,
  provisioned_at DATETIME NULL,
  disabled_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  sold_at DATETIME NULL,
  KEY idx_tickets_router (router_id),
  CONSTRAINT fk_tickets_router FOREIGN KEY (router_id) REFERENCES routers(id) ON DELETE CASCADE,
  CONSTRAINT fk_tickets_profile FOREIGN KEY (profile_id) REFERENCES hotspot_profiles(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS sales (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ticket_id BIGINT UNSIGNED NOT NULL,
  customer_name VARCHAR(120) NULL,
  amount DECIMAL(10,2) NOT NULL,
  currency CHAR(3) NOT NULL DEFAULT 'USD',
  sold_by INT UNSIGNED NULL,
  sold_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_sales_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS audit_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  admin_id INT UNSIGNED NULL,
  action VARCHAR(100) NOT NULL,
  details TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
