-- Store all services selected for each booking while preserving the existing
-- booking columns for compatibility with earlier app versions.
CREATE TABLE IF NOT EXISTS booking_services (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    booking_id BIGINT UNSIGNED NOT NULL,
    provider_service_id BIGINT UNSIGNED NOT NULL,
    service_name VARCHAR(120) NOT NULL,
    rate DECIMAL(10,2) NOT NULL,
    rate_type ENUM('fixed','starting_from','inspection_required') NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_booking_services_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
    CONSTRAINT fk_booking_services_provider_service FOREIGN KEY (provider_service_id) REFERENCES provider_services(id) ON DELETE RESTRICT,
    UNIQUE KEY uq_booking_provider_service (booking_id, provider_service_id),
    KEY idx_booking_services_booking (booking_id)
) ENGINE=InnoDB;

INSERT IGNORE INTO booking_services (booking_id, provider_service_id, service_name, rate, rate_type)
SELECT b.id, ps.id, s.name, COALESCE(b.agreed_rate, ps.rate), ps.rate_type
FROM bookings b
JOIN provider_services ps ON ps.id = b.provider_service_id
JOIN services s ON s.id = ps.service_id;
