SET @ticket_reply_email_sql = IF(
    EXISTS(SELECT 1 FROM information_schema.columns
           WHERE table_schema = DATABASE() AND table_name = 'ticket_replies' AND column_name = 'email_status'),
    'DO 0',
    'ALTER TABLE ticket_replies ADD COLUMN email_status ENUM(''pending'', ''accepted'', ''unconfirmed'') DEFAULT NULL'
);
PREPARE ticket_reply_email_stmt FROM @ticket_reply_email_sql;
EXECUTE ticket_reply_email_stmt;
DEALLOCATE PREPARE ticket_reply_email_stmt;
