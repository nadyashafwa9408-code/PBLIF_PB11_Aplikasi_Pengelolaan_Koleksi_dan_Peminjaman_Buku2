-- Buku.in : skema database (MySQL / MariaDB)
CREATE DATABASE IF NOT EXISTS bukuin CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE bukuin;

CREATE TABLE users (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama          VARCHAR(100) NOT NULL,
  username      VARCHAR(50)  NOT NULL UNIQUE,
  email         VARCHAR(120) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role          ENUM('peminjam','pengelola') NOT NULL DEFAULT 'peminjam',
  aktif         TINYINT(1) NOT NULL DEFAULT 1,
  joined        DATE NOT NULL
) ENGINE=InnoDB;

CREATE TABLE categories (
  id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(50) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE books (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title       VARCHAR(200) NOT NULL,
  author      VARCHAR(120) NOT NULL,
  year        SMALLINT UNSIGNED NOT NULL,
  category_id INT UNSIGNED NOT NULL,
  type        ENUM('Novel','Komik') NOT NULL DEFAULT 'Novel',
  stock       INT UNSIGNED NOT NULL DEFAULT 0,
  rating      DECIMAL(2,1) NOT NULL DEFAULT 4.5,
  INDEX (title),
  CONSTRAINT fk_book_cat FOREIGN KEY (category_id) REFERENCES categories(id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE loans (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NOT NULL,
  book_id     INT UNSIGNED NULL,
  loan_date   DATE NOT NULL,
  due_date    DATE NOT NULL,
  return_date DATE NULL,
  status      ENUM('Menunggu','Dipinjam','Selesai') NOT NULL DEFAULT 'Menunggu',
  INDEX (user_id), INDEX (status),
  CONSTRAINT fk_loan_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT fk_loan_book FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE wishlist (
  user_id INT UNSIGNED NOT NULL,
  book_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (user_id, book_id),
  CONSTRAINT fk_wl_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_wl_book FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Data awal (sama dengan data bawaan app.js)
INSERT INTO categories (id,name) VALUES
 (1,'Fantasi'),(2,'Romansa'),(3,'Misteri'),(4,'Aksi'),(5,'Slice of Life'),
 (6,'Sejarah'),(7,'Pengembangan Diri'),(8,'Fiksi'),(9,'Komedi');

INSERT INTO books (title,author,year,category_id,type,stock,rating) VALUES
 ('Laskar Pelangi','Andrea Hirata',2005,5,'Novel',3,4.8),
 ('Dilan 1990','Pidi Baiq',2014,2,'Novel',2,4.6),
 ('Laut Bercerita','Leila S. Chudori',2017,8,'Novel',3,4.9),
 ('Filosofi Teras','Henry Manampiring',2018,7,'Novel',2,4.7),
 ('Atomic Habits','James Clear',2018,7,'Novel',4,4.8),
 ('One Piece Vol. 1','Eiichiro Oda',1997,4,'Komik',5,4.9),
 ('Detective Conan Vol. 1','Gosho Aoyama',1994,3,'Komik',3,4.7),
 ('Jujutsu Kaisen Vol. 5','Gege Akutami',2019,1,'Komik',2,4.8);
