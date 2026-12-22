CREATE TABLE IF NOT EXISTS admin_roles (
    code VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    name VARCHAR(80) NOT NULL,
    description VARCHAR(255) NOT NULL DEFAULT '',
    permissions JSON NOT NULL,
    PRIMARY KEY (code),
    UNIQUE KEY (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO admin_roles (code, name, description, permissions) VALUES
    ('superadmin', 'Superadministrador', 'Administra el panel, las cuentas y los roles.', JSON_ARRAY()),
    ('admin', 'Administrador', 'Gestiona la operación del panel.', JSON_ARRAY('dashboard', 'tickets.read', 'tickets.write', 'clients', 'reports', 'settings')),
    ('agent', 'Agente de soporte', 'Atiende solicitudes y consulta los módulos operativos.', JSON_ARRAY('dashboard', 'tickets.read', 'tickets.write', 'clients', 'reports', 'settings'));

UPDATE users_admin SET role = 'agent' WHERE role IS NULL OR role = '';
SET @users_roles_sql = IF(
    EXISTS(SELECT 1 FROM information_schema.table_constraints
           WHERE constraint_schema = DATABASE() AND table_name = 'users_admin' AND constraint_name = 'fk_users_admin_role'),
    'DO 0',
    'ALTER TABLE users_admin
        MODIFY role VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT ''agent'',
        ADD COLUMN deleted_at DATETIME DEFAULT NULL,
        ADD CONSTRAINT fk_users_admin_role FOREIGN KEY (role) REFERENCES admin_roles(code) ON DELETE RESTRICT'
);
PREPARE users_roles_stmt FROM @users_roles_sql;
EXECUTE users_roles_stmt;
DEALLOCATE PREPARE users_roles_stmt;

SET @account_roles_sql = IF(
    EXISTS(SELECT 1 FROM information_schema.table_constraints
           WHERE constraint_schema = DATABASE() AND table_name = 'admin_account_links' AND constraint_name = 'fk_admin_links_role'),
    'DO 0',
    'ALTER TABLE admin_account_links
        MODIFY role VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
        ADD CONSTRAINT fk_admin_links_role FOREIGN KEY (role) REFERENCES admin_roles(code) ON DELETE RESTRICT'
);
PREPARE account_roles_stmt FROM @account_roles_sql;
EXECUTE account_roles_stmt;
DEALLOCATE PREPARE account_roles_stmt;
