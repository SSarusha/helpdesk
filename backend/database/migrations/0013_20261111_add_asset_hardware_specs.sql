-- UP
ALTER TABLE ASSET
    ADD COLUMN warranty_expiry_date DATE NULL AFTER model,
    ADD COLUMN ram_gb SMALLINT UNSIGNED NULL AFTER warranty_expiry_date,
    ADD COLUMN processor_type ENUM('intel', 'amd_ryzen') NULL AFTER ram_gb,
    ADD COLUMN storage_type ENUM('hdd', 'ssd', 'nvme') NULL AFTER processor_type,
    ADD COLUMN printer_color_mode ENUM('color', 'black_white') NULL AFTER storage_type,
    ADD COLUMN printer_duplex BOOLEAN NULL AFTER printer_color_mode;

-- DOWN
ALTER TABLE ASSET
    DROP COLUMN printer_duplex,
    DROP COLUMN printer_color_mode,
    DROP COLUMN storage_type,
    DROP COLUMN processor_type,
    DROP COLUMN ram_gb,
    DROP COLUMN warranty_expiry_date;
