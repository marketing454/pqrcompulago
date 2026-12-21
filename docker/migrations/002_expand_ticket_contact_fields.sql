ALTER TABLE `tickets`
    MODIFY `client_name` VARCHAR(201) NOT NULL,
    MODIFY `client_email` VARCHAR(254) NOT NULL,
    MODIFY `client_document` VARCHAR(125) DEFAULT NULL;
