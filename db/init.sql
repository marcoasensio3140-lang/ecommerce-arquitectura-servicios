SET NAMES utf8mb4;
USE ecommerce_mvp;

CREATE TABLE IF NOT EXISTS usuarios (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(100) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  nombre VARCHAR(100) NOT NULL,
  rol ENUM('admin','usuario') NOT NULL DEFAULT 'usuario'
);
INSERT IGNORE INTO usuarios (id, username, password, nombre, rol)
VALUES (1, 'admin', 'universidad2026', 'Administrador del Sistema', 'admin');

CREATE TABLE IF NOT EXISTS productos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(255) NOT NULL,
  precio DECIMAL(10,2) NOT NULL,
  stock INT NOT NULL,
  descripcion TEXT,
  version INT DEFAULT 1
);
INSERT IGNORE INTO productos (id, nombre, precio, stock, descripcion, version) VALUES
(1, 'Camiseta Oficial Universidad', 18000.00, 15, 'Indumentaria oficial de algodón premium', 1),
(2, 'Mochila porta Laptop Tech', 60000.00, 8, 'Mochila reforzada acolchada hasta 15.6 pulgadas', 1),
(3, 'Cuaderno de Notas Smart', 12000.00, 30, 'Cuaderno universitario tapa dura', 1),
(4, 'Buzo Oficial Universidad', 35000.00, 15, 'Buzo de algodón peinado con frisa invisible', 1);

CREATE TABLE IF NOT EXISTS pedidos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  usuario VARCHAR(100) NOT NULL,
  producto_id INT NOT NULL,
  cantidad INT NOT NULL,
  producto_nombre VARCHAR(255) NULL,
  precio_unitario DECIMAL(10,2) NULL,
  fecha TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
