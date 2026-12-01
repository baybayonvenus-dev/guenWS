-- Lagalag Mountain Resort: schema and seed data.
-- Import into an empty database (phpMyAdmin: create `lagalag`, then Import this file),
-- or run: C:\xampp\php\php.exe database\install.php

CREATE TABLE admins (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  display_name VARCHAR(100) NOT NULL,
  failed_attempts INT NOT NULL DEFAULT 0,
  locked_until DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE units (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  type ENUM('room','cottage') NOT NULL,
  rate DECIMAL(10,2) NOT NULL,
  rate_basis ENUM('night','day') NOT NULL,
  capacity INT NOT NULL,
  description TEXT NOT NULL,
  amenities TEXT NOT NULL,
  photo VARCHAR(255) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE settings (
  name VARCHAR(50) PRIMARY KEY,
  value VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Booker accounts. The 6-digit email code (otp_*) proves the email once; after that, password only.
CREATE TABLE guests (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL UNIQUE,
  phone VARCHAR(20) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  email_verified_at DATETIME NULL,
  otp_hash VARCHAR(255) NULL,
  otp_purpose ENUM('verify','reset') NULL,
  otp_expires_at DATETIME NULL,
  otp_sent_at DATETIME NULL,
  otp_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  failed_attempts INT NOT NULL DEFAULT 0,
  locked_until DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE reservations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  token CHAR(32) NOT NULL UNIQUE,
  unit_id INT UNSIGNED NOT NULL,
  guest_id INT UNSIGNED NULL,
  guest_name VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL,
  phone VARCHAR(20) NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  adults INT NOT NULL,
  kids INT NOT NULL DEFAULT 0,
  notes TEXT NULL,
  unit_total DECIMAL(10,2) NOT NULL,
  entrance_total DECIMAL(10,2) NOT NULL,
  total DECIMAL(10,2) NOT NULL,
  status ENUM('pending','confirmed','declined') NOT NULL DEFAULT 'pending',
  admin_note TEXT NULL,
  decided_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_reservations_unit FOREIGN KEY (unit_id) REFERENCES units(id),
  CONSTRAINT fk_reservations_guest FOREIGN KEY (guest_id) REFERENCES guests(id) ON DELETE SET NULL,
  INDEX idx_unit_status_dates (unit_id, status, start_date, end_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE messages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL,
  phone VARCHAR(20) NULL,
  message TEXT NOT NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE message_replies (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  message_id INT UNSIGNED NOT NULL,
  admin_id INT UNSIGNED NULL,
  admin_name VARCHAR(100) NOT NULL,
  recipient_email VARCHAR(150) NOT NULL,
  subject VARCHAR(160) NOT NULL,
  body TEXT NOT NULL,
  request_token CHAR(64) NOT NULL UNIQUE,
  status ENUM('sending','sent','failed','demo') NOT NULL DEFAULT 'sending',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  sent_at DATETIME NULL,
  CONSTRAINT fk_message_replies_message FOREIGN KEY (message_id) REFERENCES messages(id) ON DELETE CASCADE,
  CONSTRAINT fk_message_replies_admin FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE SET NULL,
  INDEX idx_message_replies_message_id (message_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notifications (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  admin_id INT UNSIGNED NULL,
  guest_id INT UNSIGNED NULL,
  event_key VARCHAR(100) NOT NULL,
  kind VARCHAR(40) NOT NULL,
  title VARCHAR(160) NOT NULL,
  body TEXT NOT NULL,
  target_path VARCHAR(255) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  read_at DATETIME NULL,
  CONSTRAINT fk_notifications_admin FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE CASCADE,
  CONSTRAINT fk_notifications_guest FOREIGN KEY (guest_id) REFERENCES guests(id) ON DELETE CASCADE,
  UNIQUE KEY uq_notifications_admin_event (admin_id, event_key),
  UNIQUE KEY uq_notifications_guest_event (guest_id, event_key),
  INDEX idx_notifications_admin_unread (admin_id, read_at, id),
  INDEX idx_notifications_guest_unread (guest_id, read_at, id),
  INDEX idx_notifications_admin_id (admin_id, id),
  INDEX idx_notifications_guest_id (guest_id, id)/*M!100201 ,
  CONSTRAINT chk_notifications_recipient CHECK ((admin_id IS NOT NULL AND guest_id IS NULL) OR (admin_id IS NULL AND guest_id IS NOT NULL)) */
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE gallery_photos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  file_path VARCHAR(255) NOT NULL,
  caption VARCHAR(120) NOT NULL,
  subtitle VARCHAR(160) NULL,
  category ENUM('nature','activities','accommodations') NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- PHP sessions (includes/session.php), so sign-ins also last on Vercel where local files do not.
CREATE TABLE sessions (
  id VARCHAR(128) PRIMARY KEY,
  data TEXT NOT NULL,
  updated_at INT UNSIGNED NOT NULL,
  INDEX idx_sessions_updated_at (updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Placeholder units: the admin edits the real list in Admin > Accommodations.
INSERT INTO units (name, type, rate, rate_basis, capacity, description, amenities, photo, sort_order) VALUES
('Wooden Room 1', 'room', 500.00, 'night', 4,
 'A cozy wooden room for overnight stays, with fresh mountain air and a peaceful view.',
 'Comfortable beds with fresh mountain linens\nPanoramic mountain views\nGood for up to 4 guests', 'images/woodencottage.webp', 1),
('Wooden Room 2', 'room', 500.00, 'night', 4,
 'A cozy wooden room for overnight stays, with fresh mountain air and a peaceful view.',
 'Comfortable beds with fresh mountain linens\nPanoramic mountain views\nGood for up to 4 guests', 'images/woodencottage.webp', 2),
('Open Cottage A', 'cottage', 200.00, 'day', 10,
 'A spacious open cottage with a pool view, perfect for day trips and family gatherings.',
 'Open-air cottage with covered roof\nRefreshing pool view\nGreen benches for relaxing and dining', 'images/cottage4.webp', 3),
('Open Cottage B', 'cottage', 200.00, 'day', 10,
 'A spacious open cottage with a pool view, perfect for day trips and family gatherings.',
 'Open-air cottage with covered roof\nRefreshing pool view\nGreen benches for relaxing and dining', 'images/cottage4.webp', 4),
('Open Cottage C', 'cottage', 200.00, 'day', 10,
 'A spacious open cottage with a pool view, perfect for day trips and family gatherings.',
 'Open-air cottage with covered roof\nRefreshing pool view\nGreen benches for relaxing and dining', 'images/cottage4.webp', 5);

INSERT INTO settings (name, value) VALUES
('entrance_adult', '50'),
('entrance_kid', '30');

-- The 12 photos that were hardcoded in html/gallery.html, in page order.
INSERT INTO gallery_photos (file_path, caption, subtitle, category, sort_order) VALUES
('images/hiking.webp', 'Mountain Peaks', 'Explore the highest ridges', 'activities', 1),
('images/gallery6.webp', 'Natural Spring Pool', 'Crystal clear mountain water', 'nature', 2),
('images/moutain.webp', 'Sunrise View', 'Golden hour from the ridge', 'nature', 3),
('images/cottage4.webp', 'Native Cottages', 'Traditional bamboo architecture', 'accommodations', 4),
('images/treking.webp', 'Trekking Trails', 'Guided mountain adventures', 'activities', 5),
('images/forest.webp', 'The Forest Ridge', 'Trees and misty paths', 'nature', 6),
('images/tables.webp', 'Meal Space', 'Dining with a view', 'accommodations', 7),
('images/pool.webp', 'Poolside Dip', 'Refresh in natural springs', 'nature', 8),
('images/gallery2.webp', 'Scenic View', 'Panoramic mountain vistas', 'nature', 9),
('images/flower.webp', 'Nature Bloom', 'Mountain flora in season', 'nature', 10),
('images/gallery3.webp', 'Garden Ride', 'Explore on two wheels', 'activities', 11),
('images/sun.webp', 'Golden Hour', 'Sunset over the valley', 'nature', 12);

-- Six mood photos generated with Codex (gpt-6.1-sol image generation). Labelled "AI illustration" on the page,
-- so guests never mistake them for photos of the resort's own facilities.
INSERT INTO gallery_photos (file_path, caption, subtitle, category, sort_order) VALUES
('images/ai-sea-of-clouds.webp', 'Sea of Clouds', 'AI illustration · dawn over the ridges', 'nature', 13),
('images/ai-forest-trail.webp', 'Forest Trail', 'AI illustration · trekking through ferns', 'activities', 14),
('images/ai-boodle-picnic.webp', 'Boodle Feast', 'AI illustration · bring-your-own-food picnic', 'activities', 15),
('images/ai-starry-ridge.webp', 'Starry Ridge', 'AI illustration · night sky above the mountains', 'nature', 16),
('images/ai-morning-dew.webp', 'Morning Dew', 'AI illustration · mist on the ferns', 'nature', 17),
('images/ai-coffee-view.webp', 'Mountain Coffee', 'AI illustration · native brew with a view', 'nature', 18);
