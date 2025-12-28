CREATE DATABASE IF NOT EXISTS zai_lab4 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE zai_lab4;


CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    email VARCHAR(100),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS products (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    price DECIMAL(10,2) NOT NULL,
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    product_id INT NOT NULL,
    quantity INT NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


INSERT INTO users (username, password, email) VALUES 
('admin', '$2y$10$puWB4EJtQZ7V9y1vVwezd.OKu0e96X9E9Lc24PWgjcHeHf2b/s61G', 'admin@example.com'),
('user1', '$2y$10$puWB4EJtQZ7V9y1vVwezd.OKu0e96X9E9Lc24PWgjcHeHf2b/s61G', 'user1@example.com');

INSERT INTO products (name, price, description) VALUES
('Product 1', 19.99, 'Description for product 1'),
('Product 2', 29.99, 'Description for product 2'),
('Product 3', 39.99, 'Description for product 3');


CREATE USER 'zai_user'@'localhost' IDENTIFIED BY 'zai_pass123';
GRANT ALL PRIVILEGES ON zai_lab4.* TO 'zai_user'@'localhost';
FLUSH PRIVILEGES;

