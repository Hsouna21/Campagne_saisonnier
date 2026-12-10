USE gestion_projet;

ALTER TABLE participations
  MODIFY date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ADD COLUMN confirmed_at DATETIME NULL AFTER date,
  MODIFY statut ENUM('En attente','Confirmée','Retirée','Annulée','En liste d''attente') NOT NULL DEFAULT 'En attente';

CREATE TABLE IF NOT EXISTS notifications (
  id INT AUTO_INCREMENT PRIMARY KEY,
  consommateur INT NOT NULL,
  participation INT NULL,
  message VARCHAR(255) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  read_at DATETIME NULL,
  CONSTRAINT fk_notifications_consommateur FOREIGN KEY (consommateur)
    REFERENCES consommateurs(id) ON DELETE CASCADE,
  CONSTRAINT fk_notifications_participation FOREIGN KEY (participation)
    REFERENCES participations(id) ON DELETE SET NULL,
  INDEX idx_notifications_unread (consommateur, read_at, created_at)
) ENGINE=InnoDB;
