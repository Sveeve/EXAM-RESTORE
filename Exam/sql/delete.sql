ALTER TABLE Passengers
    ADD deleted_at TIMESTAMP NULL,
    ADD deleted_by INT NULL,
    ADD active_email VARCHAR(100) GENERATED ALWAYS AS
        (CASE WHEN deleted_at IS NULL THEN email ELSE NULL END) STORED,
    DROP INDEX email,
    ADD UNIQUE KEY uq_passenger_active_email (active_email),
    ADD FOREIGN KEY (deleted_by) REFERENCES Users(user_id) ON DELETE RESTRICT;

ALTER TABLE Bookings
    ADD deleted_at TIMESTAMP NULL,
    ADD deleted_by INT NULL,
    ADD deleted_with_passenger BOOLEAN NOT NULL DEFAULT FALSE,
    ADD FOREIGN KEY (deleted_by) REFERENCES Users(user_id) ON DELETE RESTRICT;

ALTER TABLE AuditLog
    MODIFY action_type ENUM('CREATE', 'UPDATE', 'DELETE', 'RESTORE') NOT NULL;
