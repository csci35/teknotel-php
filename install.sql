-- TEKNOTEL Multi-Store Servis Paneli
-- install.sql — Tek seferlik kurulum

SET NAMES utf8mb4;
SET foreign_key_checks = 0;

-- ── GLOBAL TABLOLAR ──────────────────────────────────────

CREATE TABLE IF NOT EXISTS nx_stores (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100) NOT NULL,
    slug        VARCHAR(50)  NOT NULL UNIQUE,   -- URL: /izmir/
    phone       VARCHAR(20)  DEFAULT '',
    address     TEXT,
    city        VARCHAR(50)  DEFAULT '',
    email       VARCHAR(100) DEFAULT '',
    logo        VARCHAR(255) DEFAULT '',
    color       VARCHAR(7)   DEFAULT '#0071e3', -- Mağaza rengi
    sms_username    VARCHAR(100) DEFAULT '',
    sms_password    VARCHAR(100) DEFAULT '',
    sms_originator  VARCHAR(20)  DEFAULT '',
    is_active   TINYINT(1)   DEFAULT 1,
    created_at  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS nx_users (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    store_id    INT          DEFAULT NULL,       -- NULL = super admin
    name        VARCHAR(100) NOT NULL,
    username    VARCHAR(50)  NOT NULL UNIQUE,
    password    VARCHAR(255) NOT NULL,
    role        ENUM('superadmin','manager','technician','cashier') DEFAULT 'manager',
    phone       VARCHAR(20)  DEFAULT '',
    color       VARCHAR(7)   DEFAULT '#0071e3',  -- Teknisyen rengi
    is_active   TINYINT(1)   DEFAULT 1,
    last_login  TIMESTAMP    NULL,
    created_at  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_store (store_id),
    INDEX idx_role  (role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── MAĞAZA TABLOLARI (store_id zorunlu) ──────────────────

CREATE TABLE IF NOT EXISTS nx_customers (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    store_id        INT NOT NULL,
    name            VARCHAR(100) NOT NULL,
    phone           VARCHAR(20)  DEFAULT '',
    phone2          VARCHAR(20)  DEFAULT '',
    email           VARCHAR(100) DEFAULT '',
    tc_no           VARCHAR(11)  DEFAULT '',
    birth_date      DATE         DEFAULT NULL,
    address         TEXT,
    city            VARCHAR(50)  DEFAULT '',
    tags            VARCHAR(255) DEFAULT '',     -- VIP,Kurumsal,...
    notes           TEXT,
    total_services  INT          DEFAULT 0,
    total_spent     DECIMAL(10,2) DEFAULT 0,
    is_blacklisted  TINYINT(1)   DEFAULT 0,
    blacklist_reason TEXT,
    created_at      TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_store  (store_id),
    INDEX idx_phone  (phone),
    INDEX idx_name   (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS nx_devices (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    store_id    INT NOT NULL,
    customer_id INT DEFAULT NULL,
    model       VARCHAR(100) DEFAULT '',
    brand       VARCHAR(50)  DEFAULT 'Apple',
    imei        VARCHAR(20)  DEFAULT '',
    imei2       VARCHAR(20)  DEFAULT '',
    serial_no   VARCHAR(50)  DEFAULT '',
    color       VARCHAR(30)  DEFAULT '',
    storage     VARCHAR(20)  DEFAULT '',
    created_at  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_store    (store_id),
    INDEX idx_customer (customer_id),
    INDEX idx_imei     (imei)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS nx_work_orders (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    store_id            INT NOT NULL,
    tracking_code       VARCHAR(20) NOT NULL,
    customer_id         INT DEFAULT NULL,
    customer_name       VARCHAR(100) NOT NULL,
    customer_phone      VARCHAR(20)  DEFAULT '',
    customer_tc         VARCHAR(11)  DEFAULT '',
    device_id           INT DEFAULT NULL,
    device_model        VARCHAR(100) DEFAULT '',
    device_imei         VARCHAR(20)  DEFAULT '',
    device_serial       VARCHAR(50)  DEFAULT '',
    device_color        VARCHAR(30)  DEFAULT '',
    device_storage      VARCHAR(20)  DEFAULT '',
    device_password     VARCHAR(100) DEFAULT '',
    complaint           TEXT,
    device_condition    VARCHAR(50)  DEFAULT 'iyi',
    battery_level       INT          DEFAULT 0,
    accessories         TEXT,
    damage_data         TEXT,                    -- JSON hasar noktaları
    technician_id       INT DEFAULT NULL,
    technician_name     VARCHAR(100) DEFAULT '',
    estimated_cost      DECIMAL(10,2) DEFAULT 0,
    estimated_days      INT          DEFAULT 1,
    service_fee         DECIMAL(10,2) DEFAULT 0,
    payment_method      VARCHAR(30)  DEFAULT '',
    payment_status      ENUM('pending','paid','partial') DEFAULT 'pending',
    status              ENUM('received','diagnosis','repair','ready','delivered','cancelled') DEFAULT 'received',
    intake_notes        TEXT,
    technician_notes    TEXT,
    warranty_days       INT          DEFAULT 30,
    warranty_until      DATE         DEFAULT NULL,
    intake_date         DATE         DEFAULT NULL,
    delivery_date       TIMESTAMP    NULL,
    customer_consent    TINYINT(1)   DEFAULT 0,
    created_at          TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE  idx_code    (store_id, tracking_code),
    INDEX   idx_store   (store_id),
    INDEX   idx_status  (status),
    INDEX   idx_customer(customer_id),
    INDEX   idx_phone   (customer_phone)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS nx_parts (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    store_id    INT NOT NULL,
    name        VARCHAR(150) NOT NULL,
    category    VARCHAR(60)  DEFAULT '',
    brand       VARCHAR(60)  DEFAULT '',
    sku         VARCHAR(50)  DEFAULT '',
    stock       INT          DEFAULT 0,
    min_stock   INT          DEFAULT 3,
    cost_price  DECIMAL(10,2) DEFAULT 0,
    sell_price  DECIMAL(10,2) DEFAULT 0,
    notes       TEXT,
    is_active   TINYINT(1)   DEFAULT 1,
    created_at  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_store (store_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS nx_order_parts (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    store_id    INT NOT NULL,
    order_id    INT NOT NULL,
    part_id     INT DEFAULT NULL,
    part_name   VARCHAR(150) NOT NULL,
    quantity    INT          DEFAULT 1,
    unit_price  DECIMAL(10,2) DEFAULT 0,
    created_at  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_order (order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS nx_wa_templates (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    store_id    INT NOT NULL,
    name        VARCHAR(100) NOT NULL,
    icon        VARCHAR(10)  DEFAULT '💬',
    message     TEXT NOT NULL,
    category    VARCHAR(50)  DEFAULT 'genel',
    sort_order  INT          DEFAULT 0,
    is_active   TINYINT(1)   DEFAULT 1,
    created_at  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_store (store_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS nx_activity_log (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    store_id    INT          DEFAULT NULL,
    user_id     INT          DEFAULT 0,
    user_name   VARCHAR(100) DEFAULT '',
    action      VARCHAR(100) NOT NULL,
    module      VARCHAR(60)  DEFAULT '',
    record_id   INT          DEFAULT 0,
    detail      TEXT,
    ip          VARCHAR(45)  DEFAULT '',
    created_at  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_store   (store_id),
    INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS nx_settings (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    store_id    INT NOT NULL,
    setting_key VARCHAR(60)  NOT NULL,
    setting_val TEXT,
    UNIQUE KEY  uq_store_key (store_id, setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── VARSAYILAN VERİLER ────────────────────────────────────

-- Super admin kullanıcısı
-- Şifre: teknotel2025
-- Hash aşağıda PHP ile üretilmiş: password_hash('teknotel2025', PASSWORD_DEFAULT)
INSERT IGNORE INTO nx_users (store_id, name, username, password, role)
VALUES (NULL, 'Süper Admin', 'superadmin',
    '$2y$10$8K1p/a0dR1xqM4PvtFmMuOuFDwRlMJ3b5FxNmKvHx3ZbJcDl3HYaW',
    'superadmin');

SET foreign_key_checks = 1;
