USE ksitm_lost_found;

-- ==================================================
-- DATABASE TABLES
-- ==================================================





-- ==================================================
-- USERS TABLE
-- ==================================================

CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    phone VARCHAR(20) DEFAULT NULL,

    role ENUM('student', 'admin')
        NOT NULL DEFAULT 'student',

    status ENUM('active', 'inactive')
        NOT NULL DEFAULT 'active',

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_user_role (role),
    INDEX idx_user_status (status)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


-- ==================================================
-- CATEGORIES TABLE
-- ==================================================

CREATE TABLE IF NOT EXISTS categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


-- ==================================================
-- ITEMS TABLE
-- ==================================================

CREATE TABLE IF NOT EXISTS items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    user_id INT UNSIGNED NOT NULL,
    category_id INT UNSIGNED NOT NULL,

    title VARCHAR(150) NOT NULL,
    description TEXT NOT NULL,

    item_type ENUM('lost', 'found') NOT NULL,

    location VARCHAR(150) NOT NULL,
    item_date DATE NOT NULL,

    image VARCHAR(255) DEFAULT NULL,

    status ENUM('open', 'matched', 'returned', 'closed')
        NOT NULL DEFAULT 'open',

    is_pinned TINYINT(1) NOT NULL DEFAULT 0,

    archived_at TIMESTAMP NULL DEFAULT NULL,
    deleted_at TIMESTAMP NULL DEFAULT NULL,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT fk_items_user
        FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON DELETE RESTRICT,

    CONSTRAINT fk_items_category
        FOREIGN KEY (category_id)
        REFERENCES categories(id)
        ON DELETE RESTRICT,

    INDEX idx_item_type (item_type),
    INDEX idx_item_status (status),
    INDEX idx_item_date (item_date),
    INDEX idx_item_user (user_id),
    INDEX idx_item_category (category_id),
    INDEX idx_item_visibility (deleted_at, archived_at)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


-- ==================================================
-- CONVERSATIONS TABLE
-- ==================================================

CREATE TABLE IF NOT EXISTS conversations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    item_id INT UNSIGNED NOT NULL,

    owner_id INT UNSIGNED NOT NULL,
    participant_id INT UNSIGNED NOT NULL,

    status ENUM('active', 'closed')
        NOT NULL DEFAULT 'active',

    owner_confirmed_return_at TIMESTAMP NULL DEFAULT NULL,

    participant_confirmed_return_at TIMESTAMP NULL DEFAULT NULL,

    returned_at TIMESTAMP NULL DEFAULT NULL,

    last_message_at TIMESTAMP NULL DEFAULT NULL,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT fk_conversations_item
        FOREIGN KEY (item_id)
        REFERENCES items(id)
        ON DELETE CASCADE,

    CONSTRAINT fk_conversations_owner
        FOREIGN KEY (owner_id)
        REFERENCES users(id)
        ON DELETE RESTRICT,

    CONSTRAINT fk_conversations_participant
        FOREIGN KEY (participant_id)
        REFERENCES users(id)
        ON DELETE RESTRICT,

    UNIQUE KEY unique_item_participant (
        item_id,
        participant_id
    ),

    INDEX idx_conversation_owner (owner_id),
    INDEX idx_conversation_participant (participant_id),
    INDEX idx_conversation_status (status),
    INDEX idx_conversation_last_message (last_message_at)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


-- ==================================================
-- MESSAGES TABLE
-- ==================================================

CREATE TABLE IF NOT EXISTS messages (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    conversation_id INT UNSIGNED NOT NULL,

    sender_id INT UNSIGNED NOT NULL,

    message TEXT NOT NULL,

    read_at TIMESTAMP NULL DEFAULT NULL,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_messages_conversation
        FOREIGN KEY (conversation_id)
        REFERENCES conversations(id)
        ON DELETE CASCADE,

    CONSTRAINT fk_messages_sender
        FOREIGN KEY (sender_id)
        REFERENCES users(id)
        ON DELETE RESTRICT,

    INDEX idx_messages_conversation (conversation_id),
    INDEX idx_messages_sender (sender_id),
    INDEX idx_messages_created (created_at),
    INDEX idx_messages_unread (conversation_id, read_at)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


-- ==================================================
-- DEFAULT CATEGORIES
-- ==================================================

INSERT IGNORE INTO categories (name) VALUES
('Electronics'),
('Documents'),
('Bags'),
('Books'),
('Clothing'),
('Accessories'),
('Keys'),
('Others');

-- ==========================================
-- PASSWORD RESETS
-- ==========================================

CREATE TABLE IF NOT EXISTS password_resets (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL UNIQUE,
    expires_at DATETIME NOT NULL,
    used_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_password_resets_user
        FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON DELETE CASCADE,

    INDEX idx_password_reset_user (user_id),
    INDEX idx_password_reset_expiry (expires_at)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;
