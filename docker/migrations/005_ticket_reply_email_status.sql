ALTER TABLE ticket_replies
    ADD COLUMN email_status ENUM('pending', 'accepted', 'unconfirmed') DEFAULT NULL;
