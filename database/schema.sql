-- Sistema de Caja (POS) con Pago QR Cuenta Corriente BBVA sin Pasarela
-- Motor: MySQL 8+ / InnoDB / utf8mb4

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS settings (
    `key` VARCHAR(100) PRIMARY KEY,
    `value` TEXT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    username VARCHAR(60) NOT NULL UNIQUE,
    email VARCHAR(160) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('admin', 'supervisor', 'cajero', 'gerente') NOT NULL DEFAULT 'cajero',
    supervisor_pin_hash VARCHAR(255) NULL,
    max_discount_pct DECIMAL(5,2) NOT NULL DEFAULT 5.00,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cash_registers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(30) NOT NULL UNIQUE,
    name VARCHAR(100) NOT NULL,
    branch_name VARCHAR(120) NOT NULL DEFAULT 'Sede Principal',
    ticket_series VARCHAR(10) NOT NULL DEFAULT 'T001',
    last_ticket_number INT UNSIGNED NOT NULL DEFAULT 0,
    display_state_json LONGTEXT NULL,
    display_updated_at TIMESTAMP NULL DEFAULT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bank_accounts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    bank_name VARCHAR(80) NOT NULL DEFAULT 'BBVA',
    account_type VARCHAR(60) NOT NULL DEFAULT 'Cuenta Corriente',
    account_number VARCHAR(60) NOT NULL,
    cci VARCHAR(60) NULL,
    holder_name VARCHAR(150) NOT NULL,
    currency_code VARCHAR(10) NOT NULL DEFAULT 'PEN',
    qr_mode ENUM('emvco_dynamic', 'emvco_static', 'transfer') NOT NULL DEFAULT 'emvco_dynamic',
    base_emv_payload TEXT NULL,
    static_qr_image VARCHAR(255) NULL,
    qr_timeout_seconds INT UNSIGNED NOT NULL DEFAULT 300,
    require_operation_number TINYINT(1) NOT NULL DEFAULT 1,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE,
    description VARCHAR(255) NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS suppliers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    tax_id VARCHAR(30) NULL,
    phone VARCHAR(40) NULL,
    email VARCHAR(160) NULL,
    address VARCHAR(255) NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS products (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id INT UNSIGNED NULL,
    supplier_id INT UNSIGNED NULL,
    sku VARCHAR(50) NOT NULL UNIQUE,
    barcode VARCHAR(64) NULL UNIQUE,
    name VARCHAR(180) NOT NULL,
    unit VARCHAR(20) NOT NULL DEFAULT 'UND',
    cost_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    sale_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    wholesale_price DECIMAL(12,2) NULL,
    tax_rate DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    is_service TINYINT(1) NOT NULL DEFAULT 1,
    stock DECIMAL(12,3) NOT NULL DEFAULT 0.000,
    min_stock DECIMAL(12,3) NOT NULL DEFAULT 5.000,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_products_name (name),
    CONSTRAINT fk_products_category FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL,
    CONSTRAINT fk_products_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS study_programs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(20) NOT NULL UNIQUE,
    name VARCHAR(150) NOT NULL UNIQUE,
    semesters TINYINT UNSIGNED NOT NULL DEFAULT 6,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    document_type ENUM('DNI', 'RUC', 'CE', 'PASAPORTE') NOT NULL DEFAULT 'DNI',
    document_number VARCHAR(30) NULL UNIQUE,
    name VARCHAR(160) NOT NULL,
    student_code VARCHAR(40) NULL,
    program_name VARCHAR(140) NULL,
    semester VARCHAR(30) NULL,
    shift VARCHAR(30) NULL,
    phone VARCHAR(40) NULL,
    email VARCHAR(160) NULL,
    address VARCHAR(255) NULL,
    credit_limit DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    credit_balance DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cash_sessions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    cash_register_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    closed_by INT UNSIGNED NULL,
    opening_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    opening_denominations_json TEXT NULL,
    expected_cash DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    counted_cash DECIMAL(12,2) NULL,
    counted_denominations_json TEXT NULL,
    difference_amount DECIMAL(12,2) NULL,
    total_sales_cash DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    total_sales_qr_bbva DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    total_sales_transfer DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    total_sales_card DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    total_sales_credit DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    status ENUM('open', 'closed') NOT NULL DEFAULT 'open',
    closing_notes TEXT NULL,
    deposit_voucher VARCHAR(80) NULL,
    opened_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    closed_at TIMESTAMP NULL DEFAULT NULL,
    INDEX idx_cash_sessions_status (status, cash_register_id),
    CONSTRAINT fk_sessions_register FOREIGN KEY (cash_register_id) REFERENCES cash_registers(id),
    CONSTRAINT fk_sessions_user FOREIGN KEY (user_id) REFERENCES users(id),
    CONSTRAINT fk_sessions_closed_by FOREIGN KEY (closed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cash_movements (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    cash_session_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    type ENUM('in', 'out', 'sangria') NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    reason VARCHAR(255) NOT NULL,
    reference VARCHAR(80) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_movements_session FOREIGN KEY (cash_session_id) REFERENCES cash_sessions(id),
    CONSTRAINT fk_movements_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sales (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ticket_number VARCHAR(30) NOT NULL UNIQUE,
    cash_session_id INT UNSIGNED NOT NULL,
    cash_register_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    customer_id INT UNSIGNED NULL,
    payer_name VARCHAR(160) NULL,
    payer_doc VARCHAR(30) NULL,
    academic_period VARCHAR(20) NULL,
    status ENUM('completed', 'pending_qr', 'voided', 'refunded') NOT NULL DEFAULT 'completed',
    subtotal DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    discount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    tax DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    notes VARCHAR(255) NULL,
    voided_by INT UNSIGNED NULL,
    void_reason VARCHAR(255) NULL,
    voided_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_sales_created (created_at),
    INDEX idx_sales_status (status),
    INDEX idx_sales_status_created (status, created_at),
    INDEX idx_sales_payer_doc (payer_doc),
    INDEX idx_sales_period (academic_period),
    CONSTRAINT fk_sales_session FOREIGN KEY (cash_session_id) REFERENCES cash_sessions(id),
    CONSTRAINT fk_sales_register FOREIGN KEY (cash_register_id) REFERENCES cash_registers(id),
    CONSTRAINT fk_sales_user FOREIGN KEY (user_id) REFERENCES users(id),
    CONSTRAINT fk_sales_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
    CONSTRAINT fk_sales_voided_by FOREIGN KEY (voided_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sale_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    sale_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    product_name VARCHAR(180) NOT NULL,
    quantity DECIMAL(12,3) NOT NULL,
    unit_price DECIMAL(12,2) NOT NULL,
    discount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    tax_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    subtotal DECIMAL(12,2) NOT NULL,
    CONSTRAINT fk_sale_items_sale FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE CASCADE,
    CONSTRAINT fk_sale_items_product FOREIGN KEY (product_id) REFERENCES products(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    sale_id INT UNSIGNED NOT NULL,
    cash_session_id INT UNSIGNED NOT NULL,
    bank_account_id INT UNSIGNED NULL,
    method ENUM('cash', 'qr_bbva', 'transfer_bbva', 'card_pos', 'credit') NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    received_amount DECIMAL(12,2) NULL,
    change_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    status ENUM('confirmed', 'pending', 'voided') NOT NULL DEFAULT 'confirmed',
    qr_reference VARCHAR(40) NULL,
    operation_number VARCHAR(60) NULL,
    payment_date DATE NOT NULL,
    payer_name VARCHAR(120) NULL,
    evidence_path VARCHAR(255) NULL,
    reconciled TINYINT(1) NOT NULL DEFAULT 0,
    verified_by INT UNSIGNED NULL,
    verified_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_payment_bank_op (bank_account_id, operation_number),
    INDEX idx_payments_op_num (operation_number),
    INDEX idx_payments_qr_reconcile (method, status, reconciled, payment_date),
    CONSTRAINT fk_payments_sale FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE CASCADE,
    CONSTRAINT fk_payments_session FOREIGN KEY (cash_session_id) REFERENCES cash_sessions(id),
    CONSTRAINT fk_payments_bank FOREIGN KEY (bank_account_id) REFERENCES bank_accounts(id) ON DELETE SET NULL,
    CONSTRAINT fk_payments_verified_by FOREIGN KEY (verified_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inventory_movements (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    type ENUM('sale', 'purchase', 'adjustment', 'return', 'void') NOT NULL,
    quantity_delta DECIMAL(12,3) NOT NULL,
    stock_before DECIMAL(12,3) NOT NULL,
    stock_after DECIMAL(12,3) NOT NULL,
    unit_cost DECIMAL(12,2) NULL,
    reference VARCHAR(120) NULL,
    notes VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_inv_product_date (product_id, created_at),
    CONSTRAINT fk_inv_product FOREIGN KEY (product_id) REFERENCES products(id),
    CONSTRAINT fk_inv_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customer_credit_payments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id INT UNSIGNED NOT NULL,
    cash_session_id INT UNSIGNED NULL,
    user_id INT UNSIGNED NOT NULL,
    method ENUM('cash', 'qr_bbva', 'transfer_bbva') NOT NULL DEFAULT 'cash',
    amount DECIMAL(12,2) NOT NULL,
    operation_number VARCHAR(60) NULL,
    notes VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_ccp_customer FOREIGN KEY (customer_id) REFERENCES customers(id),
    CONSTRAINT fk_ccp_session FOREIGN KEY (cash_session_id) REFERENCES cash_sessions(id) ON DELETE SET NULL,
    CONSTRAINT fk_ccp_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bank_statement_entries (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    bank_account_id INT UNSIGNED NOT NULL,
    import_batch_id VARCHAR(40) NOT NULL,
    bank_date DATE NOT NULL,
    bank_time VARCHAR(20) NULL,
    amount DECIMAL(12,2) NOT NULL,
    operation_code VARCHAR(60) NULL,
    description VARCHAR(255) NULL,
    match_status ENUM('matched', 'unmatched_bank', 'discrepancy') NOT NULL DEFAULT 'unmatched_bank',
    payment_id INT UNSIGNED NULL,
    matched_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_bse_batch (import_batch_id),
    INDEX idx_bse_date_amount (bank_date, amount),
    CONSTRAINT fk_bse_bank FOREIGN KEY (bank_account_id) REFERENCES bank_accounts(id),
    CONSTRAINT fk_bse_payment FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS held_sales (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    cash_register_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    label VARCHAR(120) NOT NULL,
    cart_json LONGTEXT NOT NULL,
    total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_held_register FOREIGN KEY (cash_register_id) REFERENCES cash_registers(id),
    CONSTRAINT fk_held_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS audit_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NULL,
    action VARCHAR(80) NOT NULL,
    entity VARCHAR(60) NOT NULL,
    entity_id VARCHAR(60) NULL,
    details_json TEXT NULL,
    ip_address VARCHAR(45) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_audit_created (created_at),
    INDEX idx_audit_action (action),
    CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
