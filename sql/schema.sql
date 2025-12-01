-- Database: lostfound_db
CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(100) UNIQUE NOT NULL,
  password VARCHAR(255) NOT NULL,
  role ENUM('admin','user') NOT NULL DEFAULT 'user'
);

CREATE TABLE IF NOT EXISTS items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(255) NOT NULL,
  description TEXT,
  category VARCHAR(100),
  location_found VARCHAR(255),
  date_found DATE,
  photo VARCHAR(255),
  status ENUM('Found','Claimed') DEFAULT 'Found',
  claimed_by VARCHAR(255),
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- sample admin
INSERT INTO users (username, password, role) VALUES ('admin', 'admin123', 'admin');
