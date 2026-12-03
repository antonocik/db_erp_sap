ALTER TABLE pembelian
    MODIFY status ENUM('Draft', 'Partially Received', 'Completed', 'Cancelled', 'Closed') NOT NULL DEFAULT 'Draft';
