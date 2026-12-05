CREATE TABLE masilia_form_mail_settings (
    site_identifier VARCHAR(190) NOT NULL,
    tokens LONGTEXT NOT NULL,
    texts LONGTEXT NOT NULL,
    images LONGTEXT NOT NULL,
    updated_at INT NOT NULL,
    updated_by INT DEFAULT NULL,
    PRIMARY KEY(site_identifier)
) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_520_ci` ENGINE = InnoDB;
