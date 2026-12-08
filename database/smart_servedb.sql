CREATE DATABASE IF NOT EXISTS smart_servedb CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE smart_servedb;


-- Tracks reward points automatically by Customer Email 
CREATE TABLE IF NOT EXISTS customer_rewards (
    id INT AUTO_INCREMENT PRIMARY KEY,
    customer_name VARCHAR(100) NOT NULL,
    email VARCHAR(120) NOT NULL UNIQUE,
    rewards_points INT NOT NULL DEFAULT 0,
    session_version INT NOT NULL DEFAULT 0, -- goes up when the password changes
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Admin logins. Add one with: php tools/create_admin.php
CREATE TABLE IF NOT EXISTS admins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(60) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    session_version INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Mobile app logins. Only a hash of each token is stored
CREATE TABLE IF NOT EXISTS api_tokens (
    id INT AUTO_INCREMENT PRIMARY KEY,
    customer_id INT NOT NULL,
    token_hash CHAR(64) NOT NULL UNIQUE,
    session_version INT NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (customer_id) REFERENCES customer_rewards(id) ON DELETE CASCADE
);

-- Recent failed logins, used to slow down password guessing
CREATE TABLE IF NOT EXISTS login_attempts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    scope VARCHAR(20) NOT NULL,
    account VARCHAR(120) NOT NULL,
    ip VARCHAR(45) NOT NULL,
    attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX (ip, attempted_at),
    INDEX (attempted_at)
);

CREATE TABLE IF NOT EXISTS categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(60) NOT NULL UNIQUE
);

CREATE TABLE IF NOT EXISTS pickup_slots (
    id INT AUTO_INCREMENT PRIMARY KEY,
    slot_label VARCHAR(60) NOT NULL,
    capacity INT NOT NULL DEFAULT 10,
    is_active TINYINT(1) NOT NULL DEFAULT 1
);


CREATE TABLE IF NOT EXISTS food_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    category_id INT NULL,
    name VARCHAR(100) NOT NULL,
    description VARCHAR(255) DEFAULT '',
    price DECIMAL(10,2) NOT NULL DEFAULT 0,
    stock_qty INT NOT NULL DEFAULT 0,
    image_url VARCHAR(500) DEFAULT '',
    is_available TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
);


CREATE TABLE IF NOT EXISTS customer_orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    customer_reward_id INT NULL, -- Links to customer_rewards via Email lookup
    customer_name VARCHAR(100) NOT NULL,
    customer_email VARCHAR(120) NOT NULL,
    token_code VARCHAR(20) NOT NULL UNIQUE,
    pickup_slot_id INT NULL,
    total_amount DECIMAL(10,2) NOT NULL DEFAULT 0, -- after discount
    discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
    points_used INT NOT NULL DEFAULT 0,
    points_earned INT NOT NULL DEFAULT 0,
    points_legacy TINYINT(1) NOT NULL DEFAULT 0, -- got its points when placed, before points_earned existed
    payment_method ENUM('Cash','Online') NOT NULL DEFAULT 'Cash',
    payment_status ENUM('Pending','Paid','Failed') NOT NULL DEFAULT 'Pending',
    order_status ENUM('Pending','Preparing','Ready','Completed','Cancelled') NOT NULL DEFAULT 'Pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    -- Foreign Keys
    FOREIGN KEY (customer_reward_id) REFERENCES customer_rewards(id) ON DELETE SET NULL,
    FOREIGN KEY (pickup_slot_id) REFERENCES pickup_slots(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS order_details (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    food_item_id INT NULL,
    item_name VARCHAR(100) NOT NULL,
    quantity INT NOT NULL,
    unit_price DECIMAL(10,2) NOT NULL,
    subtotal DECIMAL(10,2) NOT NULL,
    
    -- Foreign Keys
    FOREIGN KEY (order_id) REFERENCES customer_orders(id) ON DELETE CASCADE,
    FOREIGN KEY (food_item_id) REFERENCES food_items(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS feedback (
    id INT AUTO_INCREMENT PRIMARY KEY,
    customer_id INT NULL,
    order_id INT NULL UNIQUE,
    customer_name VARCHAR(100) NOT NULL,
    rating TINYINT NOT NULL,
    comments VARCHAR(500) DEFAULT '',
    likes INT NOT NULL DEFAULT 0,
    dislikes INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (customer_id) REFERENCES customer_rewards(id) ON DELETE SET NULL,
    FOREIGN KEY (order_id) REFERENCES customer_orders(id) ON DELETE SET NULL
);
-- Food Waste Records Table
CREATE TABLE IF NOT EXISTS food_waste (
    waste_id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NULL,
    food_item_id INT NULL,
    quantity INT NOT NULL,
    reason ENUM('Uncollected', 'Spoiled') NOT NULL,
    waste_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    recorded_by VARCHAR(100) DEFAULT 'Admin/Staff',
    FOREIGN KEY (order_id) REFERENCES customer_orders(id) ON DELETE SET NULL,
    FOREIGN KEY (food_item_id) REFERENCES food_items(id) ON DELETE SET NULL
);

CREATE TABLE `payments` (
  `id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `order_id` int(11) NOT NULL,
  `account_id` int(11) DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `transaction_ref` varchar(30) NOT NULL,
  `proof_path` varchar(255) NOT NULL,
  `status` enum('Submitted','Verified','Rejected') NOT NULL DEFAULT 'Submitted',
  `reject_reason` varchar(255) DEFAULT NULL,
  `submitted_at` timestamp NULL DEFAULT current_timestamp(),
  `verified_at` datetime DEFAULT NULL,
  `verified_by` varchar(100) DEFAULT NULL
) ;

CREATE TABLE `payment_accounts` (
  `id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `provider_name` varchar(60) NOT NULL,
  `account_title` varchar(100) NOT NULL,
  `account_number` varchar(40) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1
) ;

-- Ensure customer_orders supports 'Uncollected' status if ENUM is used
ALTER TABLE customer_orders 
MODIFY COLUMN order_status ENUM('Pending','Preparing','Ready','Completed','Cancelled','Uncollected') NOT NULL DEFAULT 'Pending';

ALTER TABLE customer_rewards 
ADD COLUMN password VARCHAR(255) NULL AFTER email;


INSERT IGNORE INTO categories (id, name) VALUES
(1,'Burgers'),(2,'Pizza'),(3,'Snacks'),(4,'Drinks'),(5,'Meals');

INSERT INTO food_items (category_id,name,description,price,stock_qty,image_url,is_available)
SELECT 1,'Classic Smash Burger','Juicy grilled patty, cheddar and house sauce',550,18,'https://images.unsplash.com/photo-1568901346375-23c9450c58cd?auto=format&fit=crop&w=900&q=85',1
WHERE NOT EXISTS (SELECT 1 FROM food_items WHERE name='Classic Smash Burger');

INSERT INTO food_items (category_id,name,description,price,stock_qty,image_url,is_available)
SELECT 2,'Pepperoni Pizza','Stone-baked pizza with mozzarella',850,12,'https://images.unsplash.com/photo-1513104890138-7c749659a591?auto=format&fit=crop&w=900&q=85',1
WHERE NOT EXISTS (SELECT 1 FROM food_items WHERE name='Pepperoni Pizza');

INSERT INTO food_items (category_id,name,description,price,stock_qty,image_url,is_available)
SELECT 3,'Crispy Loaded Fries','Golden fries with spicy mayo',350,25,'https://images.unsplash.com/photo-1573080496219-bb080dd4f877?auto=format&fit=crop&w=900&q=85',1
WHERE NOT EXISTS (SELECT 1 FROM food_items WHERE name='Crispy Loaded Fries');

INSERT INTO food_items (category_id,name,description,price,stock_qty,image_url,is_available)
SELECT 4,'Iced Latte','Chilled espresso with creamy milk',280,30,'https://images.unsplash.com/photo-1461023058943-07fcbe16d735?auto=format&fit=crop&w=900&q=85',1
WHERE NOT EXISTS (SELECT 1 FROM food_items WHERE name='Food items WHERE name=\'Iced Latte\'');

INSERT INTO food_items (category_id,name,description,price,stock_qty,image_url,is_available)
SELECT 5,'Crispy Chicken Meal','Crispy chicken, fries and dip',690,14,'https://images.unsplash.com/photo-1626082927389-6cd097cdc6ec?auto=format&fit=crop&w=900&q=85',1
WHERE NOT EXISTS (SELECT 1 FROM food_items WHERE name='Crispy Chicken Meal');

INSERT INTO pickup_slots (slot_label,capacity)
SELECT '10:00 AM – 10:15 AM',10 WHERE NOT EXISTS (SELECT 1 FROM pickup_slots WHERE slot_label='10:00 AM – 10:15 AM');
INSERT INTO pickup_slots (slot_label,capacity)
SELECT '11:00 AM – 11:15 AM',10 WHERE NOT EXISTS (SELECT 1 FROM pickup_slots WHERE slot_label='11:00 AM – 11:15 AM');
INSERT INTO pickup_slots (slot_label,capacity)
SELECT '12:00 PM – 12:15 PM',10 WHERE NOT EXISTS (SELECT 1 FROM pickup_slots WHERE slot_label='12:00 PM – 12:15 PM');
INSERT INTO pickup_slots (slot_label,capacity)
SELECT '01:00 PM – 01:15 PM',10 WHERE NOT EXISTS (SELECT 1 FROM pickup_slots WHERE slot_label='01:00 PM – 01:15 PM');
INSERT INTO pickup_slots (slot_label,capacity)
SELECT '02:00 PM – 02:15 PM',10 WHERE NOT EXISTS (SELECT 1 FROM pickup_slots WHERE slot_label='02:00 PM – 02:15 PM');
INSERT INTO pickup_slots (slot_label,capacity)
SELECT '03:00 PM – 03:15 PM',10 WHERE NOT EXISTS (SELECT 1 FROM pickup_slots WHERE slot_label='03:00 PM – 03:15 PM');
INSERT INTO pickup_slots (slot_label,capacity)
SELECT '04:00 PM – 04:15 PM',10 WHERE NOT EXISTS (SELECT 1 FROM pickup_slots WHERE slot_label='04:00 PM – 04:15 PM');
