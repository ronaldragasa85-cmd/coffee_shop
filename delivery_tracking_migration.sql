
USE coffee_shop;

-- Add rider_id only if it does not exist
SET @column_exists = (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'orders'
      AND COLUMN_NAME = 'rider_id'
);

SET @sql = IF(
    @column_exists = 0,
    'ALTER TABLE orders ADD COLUMN rider_id INT NULL',
    'SELECT "rider_id already exists"'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Create delivery tracking table
CREATE TABLE IF NOT EXISTS delivery_tracking (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    delivery_status VARCHAR(50) NOT NULL DEFAULT 'Order Placed',
    delivery_address TEXT DEFAULT NULL,
    rider_name VARCHAR(100) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_order_id (order_id),
    INDEX idx_delivery_status (delivery_status)
) ENGINE=InnoDB;

-- Create delivery riders table if missing
CREATE TABLE IF NOT EXISTS delivery_riders (
    id INT(11) AUTO_INCREMENT PRIMARY KEY,
    fullname VARCHAR(100) NOT NULL,
    phone VARCHAR(20) NOT NULL,
    status ENUM('Available', 'On Delivery', 'Inactive')
        DEFAULT 'Available',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
