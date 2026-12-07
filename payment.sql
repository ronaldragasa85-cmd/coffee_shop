
USE coffee_shop;

ALTER TABLE orders
    ADD COLUMN payment_status
        ENUM('Pending','Pending Verification','Verified','Rejected')
        NOT NULL DEFAULT 'Pending',
    ADD COLUMN payment_reference VARCHAR(150) NULL,
    ADD COLUMN payment_proof VARCHAR(255) NULL;
